<?php

namespace App\Services;

use App\Models\RoleplayMessage;
use App\Models\RoleplaySession;
use App\Models\RoleplayTurn;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/** The only owner of roleplay turn admission, draft and paired publication. */
final class RoleplayTurnService
{
    public const ON_THE_SPOT_MAX_AGENT_TURNS = 15;

    // Longer than the entire Next route budget. Takeover is explicit on retry.
    private const LEASE_SECONDS = 150;

    public function withLockedSession(RoleplaySession $session, User $agent, Closure $work, bool $forUpdate = true): mixed
    {
        return DB::transaction(function () use ($session, $agent, $work, $forUpdate) {
            $query = RoleplaySession::query();
            // Readers need a coherent transcript and pending send, but do not
            // need to serialize with other readers of the same session.
            $locked = ($forUpdate ? $query->lockForUpdate() : $query->sharedLock())->findOrFail($session->id);
            abort_if($locked->agent_id !== $agent->id, 403, 'Not your session.');

            return $work($locked);
        });
    }

    public function claim(RoleplaySession $session, User $agent, string $id, string $message): array
    {
        return $this->withLockedSession($session, $agent, function (RoleplaySession $locked) use ($agent, $id, $message) {
            $turn = $this->find($locked, $id);
            $hash = hash('sha256', $message);
            if ($turn) {
                abort_unless(hash_equals($turn->message_hash, $hash), 409, 'This send ID belongs to a different message.');
                if ($turn->state === RoleplayTurn::COMPLETED) {
                    return $this->completed($turn);
                }
            }

            $this->ensureActive($locked);
            $cursor = $this->historyCursor($locked);
            if ($turn?->state === RoleplayTurn::READY && $turn->history_message_id === $cursor) {
                return ['state' => 'ready'];
            }
            abort_if($turn?->state === RoleplayTurn::DISCARDED || $turn?->state === RoleplayTurn::READY, 409,
                'The conversation has changed. Reload it before sending again.');

            $pending = $turn ?? $this->pending($locked);
            abort_if($this->blocksAnotherSend($pending, $cursor), 409, $turn
                ? 'Still waiting for this reply. Try the same message again shortly.'
                : 'Another reply is pending. Reload this session and retry that message first.');
            $this->admitAgentAttempt($locked, $agent);
            if (! $turn && $pending) {
                $this->discard($pending);
            }

            $lease = [
                'state' => RoleplayTurn::PENDING,
                'lease_token' => (string) Str::uuid(),
                'lease_expires_at' => now()->addSeconds(self::LEASE_SECONDS),
                'history_message_id' => $cursor,
            ];
            if ($turn) {
                $turn->update($lease);
            } else {
                $turn = $locked->turns()->create([
                    ...$lease,
                    'organization_id' => $locked->organization_id,
                    'client_turn_id' => $id,
                    'message_hash' => $hash,
                    'agent_text' => $message,
                ]);
            }

            return [
                'state' => 'generate',
                'lease_token' => $turn->lease_token,
                'roleplay_session' => $locked->load('messages'),
            ];
        });
    }

    /** Keep a finished generation independently of publishing the transcript. */
    public function complete(RoleplaySession $session, User $agent, string $id, ?string $token, ?string $reply): array
    {
        if ($reply !== null) {
            $this->withLockedSession($session, $agent, function (RoleplaySession $locked) use ($id, $token, $reply) {
                $turn = $this->requireTurn($locked, $id);
                if ($turn->state === RoleplayTurn::COMPLETED) {
                    return;
                }
                $this->ensurePublishableHistory($locked, $turn);
                abort_unless($turn->lease_token === $token, 409, 'This reply attempt is no longer current.');
                if ($turn->state === RoleplayTurn::READY) {
                    abort_unless($reply === $turn->staged_reply, 409, 'A different reply is already saved for this send.');

                    return;
                }
                abort_unless($turn->state === RoleplayTurn::PENDING && $turn->lease_expires_at?->isFuture(),
                    409, 'This reply attempt expired. Try the same message again.');
                $turn->update(['state' => RoleplayTurn::READY, 'staged_reply' => $reply]);
            });
        }

        return $this->withLockedSession($session, $agent, function (RoleplaySession $locked) use ($id) {
            $turn = $this->requireTurn($locked, $id);
            if ($turn->state === RoleplayTurn::COMPLETED) {
                return $this->completed($turn);
            }
            $this->ensurePublishableHistory($locked, $turn);
            abort_unless($turn->state === RoleplayTurn::READY, 409, 'No complete reply is ready. Try the same message again.');

            $agentMessage = $locked->messages()->create([
                'role' => 'agent', 'content' => $turn->agent_text,
            ]);
            $replyMessage = $locked->messages()->create([
                'role' => $locked->mode === 'on_the_spot' ? 'coach' : 'simulated_customer',
                'content' => $turn->staged_reply,
            ]);
            $turn->update([
                ...$this->clearDraft(),
                'state' => RoleplayTurn::COMPLETED,
                'agent_message_id' => $agentMessage->id,
                'reply_message_id' => $replyMessage->id,
            ]);

            return ['state' => 'completed', 'agent_message' => $agentMessage, 'customer_message' => $replyMessage];
        });
    }

    public function release(RoleplaySession $session, User $agent, string $id, string $token): void
    {
        $this->withLockedSession($session, $agent, function (RoleplaySession $locked) use ($id, $token) {
            $turn = $this->find($locked, $id);
            if ($turn?->state === RoleplayTurn::PENDING && $turn->lease_token === $token) {
                $turn->update(['lease_token' => null, 'lease_expires_at' => null]);
            }
        });
    }

    public function sessionView(RoleplaySession $session, User $agent): array
    {
        return $this->withLockedSession($session, $agent, function (RoleplaySession $locked) {
            $messages = $locked->load('messages')->messages;
            $pending = $locked->status === 'active' ? $this->pending($locked) : null;
            if ($pending?->history_message_id !== $messages->last()?->id) {
                $pending = null;
            }

            return [
                ...$locked->toArray(),
                'pending_turn' => $pending ? ['id' => $pending->client_turn_id, 'message' => $pending->agent_text] : null,
            ];
        }, forUpdate: false);
    }

    /** The older frontend and the opening line still use this compatibility action. */
    public function storeLegacyMessage(RoleplaySession $locked, User $agent, array $data): RoleplayMessage
    {
        $this->ensureActive($locked);
        $pending = $this->pending($locked);
        abort_if($this->blocksAnotherSend($pending, $this->historyCursor($locked)), 409, 'A reply is still pending. Retry that message first.');
        if ($data['role'] === 'agent') {
            $this->admitAgentAttempt($locked, $agent);
        }
        if ($pending) {
            $this->discard($pending);
        }

        return $locked->messages()->create($data);
    }

    public function discardPending(RoleplaySession $locked): void
    {
        if ($pending = $this->pending($locked)) {
            $this->discard($pending);
        }
    }

    private function admitAgentAttempt(RoleplaySession $session, User $agent): void
    {
        if ($session->mode === 'on_the_spot') {
            abort_if($session->messages()->where('role', 'agent')->count() >= self::ON_THE_SPOT_MAX_AGENT_TURNS,
                422, 'This On-the-Spot session has reached its turn limit.');
        }

        $key = 'roleplay-turn:'.$agent->id;
        abort_if(RateLimiter::tooManyAttempts($key, 10),
            429, 'Too many turns. Please wait a moment and try again.');
        RateLimiter::hit($key, 60);
    }

    private function ensureActive(RoleplaySession $session): void
    {
        abort_unless($session->status === 'active', 422, 'This role-play session is no longer active.');
    }

    private function ensurePublishableHistory(RoleplaySession $session, RoleplayTurn $turn): void
    {
        $this->ensureActive($session);
        abort_unless($turn->history_message_id === $this->historyCursor($session), 409,
            'The conversation has changed. Reload it before sending again.');
    }

    private function historyCursor(RoleplaySession $session): ?int
    {
        return $session->messages()->reorder('id', 'desc')->value('id');
    }

    private function pending(RoleplaySession $session): ?RoleplayTurn
    {
        return $session->turns()->whereIn('state', [RoleplayTurn::PENDING, RoleplayTurn::READY])->first();
    }

    private function blocksAnotherSend(?RoleplayTurn $turn, ?int $cursor): bool
    {
        return $turn !== null && $turn->history_message_id === $cursor
            && ($turn->state === RoleplayTurn::READY || $turn->lease_expires_at?->isFuture());
    }

    private function find(RoleplaySession $session, string $id): ?RoleplayTurn
    {
        return $session->turns()->where('client_turn_id', $id)->first();
    }

    private function requireTurn(RoleplaySession $session, string $id): RoleplayTurn
    {
        return $session->turns()->where('client_turn_id', $id)->firstOrFail();
    }

    private function completed(RoleplayTurn $turn): array
    {
        return ['state' => 'completed', 'agent_message' => $turn->agentMessage, 'customer_message' => $turn->replyMessage];
    }

    private function clearDraft(): array
    {
        return ['agent_text' => null, 'staged_reply' => null, 'lease_token' => null, 'lease_expires_at' => null];
    }

    private function discard(RoleplayTurn $turn): void
    {
        $turn->update([...$this->clearDraft(), 'state' => RoleplayTurn::DISCARDED]);
    }
}
