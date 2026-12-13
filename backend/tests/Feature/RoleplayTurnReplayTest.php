<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayMessage;
use App\Models\RoleplaySession;
use App\Models\RoleplayTurn;
use App\Models\User;
use App\Services\UsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class RoleplayTurnReplayTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private RoleplaySession $session;

    public function createApplication()
    {
        // The dedicated PostgreSQL lane is opt-in and reuses the guarded
        // disposable chat database. Refuse any other target before migrating.
        $pg = getenv('DB_CONNECTION') === 'pgsql';
        if ($pg) {
            require_once __DIR__.'/../Support/chat-guard.php';
            chatAssertEnvironment(getenv());
            chatAssertDisposableCheckout(dirname(__DIR__, 2));
        }

        $app = parent::createApplication();
        if ($app['config']->get('database.default') === 'pgsql') {
            if (! $pg) {
                throw new \RuntimeException('Explicit disposable PostgreSQL settings are required.');
            }
            chatAssertRuntimeDatabase($app['db']->connection()->getPdo());
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config(['internal.api_secret' => 'local-fixture-only']);
        $org = Organization::factory()->create(['monthly_roleplay_quota' => 20]);
        $this->agent = User::factory()->create(['organization_id' => $org->id, 'role' => 'agent', 'status' => 'active']);
        $this->session = RoleplaySession::factory()->create([
            'organization_id' => $org->id, 'agent_id' => $this->agent->id, 'status' => 'active', 'mode' => 'on_the_spot',
        ]);
        $this->actingAs($this->agent)->withHeader('X-Internal-Api-Secret', 'local-fixture-only');
    }

    private function turnPath(string $id): string
    {
        return $this->sessionPath().'/turns/'.$id;
    }

    private function sessionPath(): string
    {
        return '/api/roleplay-sessions/'.$this->session->id;
    }

    private function claim(string $id, string $message = 'I have a question for the synthetic customer.'): string
    {
        return $this->postJson($this->turnPath($id).'/claim', ['message' => $message])
            ->assertOk()->assertJsonPath('state', 'generate')->json('lease_token');
    }

    public function test_failed_second_insert_keeps_the_staged_reply_and_neither_visible_message(): void
    {
        $fail = true;
        RoleplayMessage::creating(function (RoleplayMessage $message) use (&$fail) {
            if ($message->role === 'coach' && $fail) {
                $fail = false;
                throw new \RuntimeException('One synthetic reply write failed.');
            }
        });
        $id = (string) Str::uuid();
        $path = $this->turnPath($id);
        $before = app(UsageService::class)->orgUsageThisMonth($this->agent->organization, 'roleplay');
        $lease = $this->claim($id);

        $this->putJson($path, ['lease_token' => $lease, 'reply' => 'Original generated reply.'])->assertServerError();
        $this->assertSame(0, $this->session->messages()->count());
        $this->getJson($this->sessionPath())->assertOk()
            ->assertJsonPath('roleplay_session.pending_turn.id', $id)
            ->assertJsonMissingPath('roleplay_session.pending_turn.staged_reply');
        $this->postJson($path.'/claim', ['message' => 'I have a question for the synthetic customer.'])
            ->assertOk()->assertExactJson(['state' => 'ready']);

        $pair = $this->putJson($path)->assertOk()->assertJsonPath('state', 'completed')
            ->assertJsonPath('customer_message.content', 'Original generated reply.')->json();
        $this->putJson($path)->assertOk()->assertExactJson($pair);
        $this->postJson($path.'/claim', ['message' => 'I have a question for the synthetic customer.'])
            ->assertOk()->assertExactJson($pair);
        $this->getJson($this->sessionPath())->assertOk()
            ->assertJsonPath('roleplay_session.pending_turn', null)
            ->assertJsonCount(2, 'roleplay_session.messages');
        $this->assertDatabaseHas('roleplay_turns', ['client_turn_id' => $id,
            'agent_text' => null, 'staged_reply' => null, 'lease_token' => null, 'state' => RoleplayTurn::COMPLETED]);
        $this->assertSame($before, app(UsageService::class)->orgUsageThisMonth($this->agent->organization, 'roleplay'));
        $this->assertSame(1, RateLimiter::attempts('roleplay-turn:'.$this->agent->id));
    }

    public function test_lost_first_ack_replays_the_pair_but_same_words_with_a_new_identity_are_new(): void
    {
        $this->session->update(['mode' => 'full_scenario']);
        $message = 'Synthetic follow-up.';
        $id = (string) Str::uuid();
        $path = $this->turnPath($id);
        $lease = $this->claim($id, $message);
        $pair = $this->putJson($path, ['lease_token' => $lease, 'reply' => 'First reply.'])
            ->assertOk()->assertJsonPath('customer_message.role', 'simulated_customer')->json();
        $this->putJson($path, ['lease_token' => $lease, 'reply' => 'First reply.'])
            ->assertOk()->assertExactJson($pair);
        $this->postJson($path.'/claim', ['message' => $message])->assertOk()->assertExactJson($pair);
        $this->postJson($path.'/claim', ['message' => 'I changed this same send.'])->assertConflict();
        $this->assertSame(2, $this->session->messages()->count());

        $nextId = (string) Str::uuid();
        $nextLease = $this->claim($nextId, $message);
        $this->putJson($this->turnPath($nextId), ['lease_token' => $nextLease, 'reply' => 'Second reply.'])->assertOk();
        $this->assertSame(4, $this->session->messages()->count());
    }

    public function test_lease_fences_same_and_other_turns_then_only_the_fresh_attempt_can_publish(): void
    {
        $id = (string) Str::uuid();
        $text = 'An ordinary question.';
        $path = $this->turnPath($id);
        $original = $this->claim($id, $text);
        $this->postJson($path.'/claim', ['message' => $text])->assertConflict();
        $this->postJson($this->turnPath((string) Str::uuid()).'/claim', ['message' => 'Different send.'])->assertConflict();
        $this->getJson($this->sessionPath())->assertOk()
            ->assertJsonPath('roleplay_session.pending_turn.message', $text)
            ->assertJsonMissingPath('roleplay_session.pending_turn.lease_token');
        $this->travel(151)->seconds();
        $fresh = $this->claim($id, $text);
        $this->assertNotSame($original, $fresh);

        $this->postJson($path.'/release', ['lease_token' => $original])->assertNoContent();
        $this->putJson($path, ['lease_token' => $original, 'reply' => 'Stale answer.'])->assertConflict();
        $this->postJson($path.'/claim', ['message' => $text])->assertConflict();
        $this->putJson($path, ['lease_token' => $fresh, 'reply' => 'Fresh answer.'])->assertOk()
            ->assertJsonPath('customer_message.content', 'Fresh answer.');
    }

    public function test_cancelled_attempt_can_retry_or_be_replaced_by_a_deliberate_edit(): void
    {
        $id = (string) Str::uuid();
        $original = $this->claim($id, 'Original message.');
        $path = $this->turnPath($id);
        $this->postJson($path.'/release', ['lease_token' => $original])->assertNoContent();
        $second = $this->claim($id, 'Original message.');
        $this->assertNotSame($original, $second);
        $this->postJson($path.'/release', ['lease_token' => $second])->assertNoContent();
        $updated = (string) Str::uuid();
        $lease = $this->claim($updated, 'Edited message.');
        $this->postJson($path.'/claim', ['message' => 'Original message.'])->assertConflict();
        $this->putJson($this->turnPath($updated), ['lease_token' => $lease, 'reply' => 'An answer.'])->assertOk()
            ->assertJsonPath('agent_message.content', 'Edited message.');
        $this->assertDatabaseHas('roleplay_turns', [
            'client_turn_id' => $id, 'state' => RoleplayTurn::DISCARDED, 'agent_text' => null,
        ]);
        $this->assertSame(2, $this->session->messages()->count());
    }

    public function test_end_preserves_completed_turns_and_fences_late_work(): void
    {
        $first = (string) Str::uuid();
        $lease = $this->claim($first);
        $pair = $this->putJson($this->turnPath($first), ['lease_token' => $lease, 'reply' => 'Complete.'])
            ->assertOk()->json();
        $later = (string) Str::uuid();
        $laterLease = $this->claim($later);
        $this->postJson($this->sessionPath().'/end')->assertOk()->assertJsonCount(2, 'roleplay_session.messages');
        $this->putJson($this->turnPath($later), ['lease_token' => $laterLease, 'reply' => 'Too late.'])->assertUnprocessable();
        $this->postJson($this->turnPath($first).'/claim', ['message' => 'I have a question for the synthetic customer.'])
            ->assertOk()->assertExactJson($pair);
        $this->assertDatabaseHas('roleplay_turns', [
            'client_turn_id' => $later, 'state' => RoleplayTurn::DISCARDED, 'agent_text' => null, 'lease_token' => null,
        ]);
    }

    public function test_restart_fences_a_pending_turn_without_splitting_the_old_transcript(): void
    {
        $id = (string) Str::uuid();
        $lease = $this->claim($id);
        $this->postJson($this->sessionPath().'/restart')->assertCreated();
        $this->assertSame('abandoned', $this->session->fresh()->status);
        $this->putJson($this->turnPath($id), ['lease_token' => $lease, 'reply' => 'Late answer.'])->assertUnprocessable();
        $this->assertSame(0, $this->session->messages()->count());
        $this->assertDatabaseHas('roleplay_turns', ['client_turn_id' => $id, 'state' => RoleplayTurn::DISCARDED]);
    }

    public function test_old_api_still_accepts_an_opening_and_preserves_the_transcript_shape(): void
    {
        $this->postJson($this->sessionPath().'/messages', ['role' => 'coach', 'content' => 'Welcome.'])->assertCreated();
        $this->postJson($this->sessionPath().'/messages', ['role' => 'agent', 'content' => 'I have a question.'])->assertCreated();
        $this->postJson($this->sessionPath().'/messages', ['role' => 'coach', 'content' => 'Go ahead.'])->assertCreated();
        $this->getJson($this->sessionPath())->assertOk()
            ->assertJsonCount(3, 'roleplay_session.messages')->assertJsonPath('roleplay_session.pending_turn', null);
    }

    public function test_existing_turn_limit_is_checked_before_reserving_generation(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->session->messages()->create(['role' => 'agent', 'content' => 'Synthetic past turn.']);
        }
        $id = (string) Str::uuid();
        $this->postJson($this->turnPath($id).'/claim', ['message' => 'One more.'])->assertUnprocessable();
        $this->assertDatabaseMissing('roleplay_turns', ['client_turn_id' => $id]);
    }

    public function test_additive_migration_leaves_the_legacy_transcript_untouched_and_only_rolls_back_empty(): void
    {
        $this->postJson($this->sessionPath().'/messages', ['role' => 'coach', 'content' => 'A legacy opening.'])->assertCreated();
        $originalSession = $this->session->fresh()->getAttributes();
        $originalMessages = $this->session->messages()->get()->map(fn ($message) => $message->getAttributes())->all();
        $migration = require database_path('migrations/2026_12_13_000001_create_roleplay_turns_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('roleplay_turns'));
        $migration->up();
        $this->assertTrue(Schema::hasTable('roleplay_turns'));
        $this->assertSame($originalSession, $this->session->fresh()->getAttributes());
        $this->assertSame($originalMessages, $this->session->messages()->get()->map(fn ($message) => $message->getAttributes())->all());

        $id = (string) Str::uuid();
        $this->claim($id);
        try {
            $migration->down();
            $this->fail('Rollback must not remove an admitted send.');
        } catch (\RuntimeException $failure) {
            $this->assertSame('Retain the nonempty roleplay turn ledger; roll back code only.', $failure->getMessage());
        }
        $this->assertDatabaseHas('roleplay_turns', ['client_turn_id' => $id]);
    }

    public function test_a_staged_reply_is_not_published_over_history_changed_by_a_legacy_rollback(): void
    {
        $id = (string) Str::uuid();
        $lease = $this->claim($id, 'Original staged send.');
        $fail = true;
        RoleplayMessage::creating(function (RoleplayMessage $message) use (&$fail) {
            if ($fail && $message->role === 'coach') {
                $fail = false;
                throw new \RuntimeException('A synthetic transient publication failure.');
            }
        });
        $path = $this->turnPath($id);
        $this->putJson($path, ['lease_token' => $lease, 'reply' => 'Original staged reply.'])->assertServerError();

        // A compatible backend refuses to write an old-format message over a
        // recoverable pair. Model the prior backend separately, as it neither
        // reads nor writes the ledger during a full code rollback.
        $this->postJson($this->sessionPath().'/messages', ['role' => 'agent', 'content' => 'Old client while staged.'])
            ->assertConflict();
        $this->session->messages()->create(['role' => 'agent', 'content' => 'A later send on the old backend.']);
        $this->getJson($this->sessionPath())->assertOk()->assertJsonPath('roleplay_session.pending_turn', null);
        $this->putJson($path)->assertConflict();
        $this->postJson($path.'/claim', ['message' => 'Original staged send.'])->assertConflict();

        $next = (string) Str::uuid();
        $replacement = $this->claim($next, 'New active send.');
        $this->putJson($this->turnPath($next), ['lease_token' => $replacement, 'reply' => 'New active reply.'])->assertOk();
        $this->assertSame(['A later send on the old backend.', 'New active send.', 'New active reply.'],
            $this->session->messages()->pluck('content')->all());
        $this->assertDatabaseHas('roleplay_turns', ['client_turn_id' => $id, 'state' => RoleplayTurn::DISCARDED,
            'agent_text' => null, 'staged_reply' => null]);
    }
}
