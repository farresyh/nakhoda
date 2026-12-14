<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ADR-093 decision 1 — the single writer of `messages` / `message_sources`
 * after creation. Every adapter (MessageController, the ADR-092 completion
 * service, the stuck-message sweep) calls in here instead of touching a row.
 *
 * Every mutation:
 *  1. runs inside one transaction,
 *  2. re-reads the row with `lockForUpdate()` under `OrganizationScope`,
 *  3. asserts ownership (conversation owner + organisation), then
 *  4. asserts the transition through the pure MessageTransitions table.
 *
 * No provider I/O ever happens inside these transactions (ADR-092).
 */
class MessageWriter
{
    /**
     * ADR-093 decision 4 — one indistinguishable message for an invalid
     * source shape, a nonexistent version id and a foreign-tenant version id.
     * Publishing "id exists but is not yours" would make the endpoint an
     * id-existence oracle, so the three failures must be byte-identical.
     */
    public const SOURCES_VALIDATION_MESSAGE = 'The sources field is invalid or not accessible.';

    /**
     * The shared `sources` array rule for both branches (versioned completion
     * and POST /messages/{id}/sources). The org-blind
     * `exists:knowledge_versions,id` rule is deliberately gone: existence is
     * only ever answered inside the writer's transaction, against visibility.
     */
    public static function sourceShapeRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_array($value)) {
                $fail(self::SOURCES_VALIDATION_MESSAGE);

                return;
            }

            foreach ($value as $source) {
                if (! self::isValidSourceShape($source)) {
                    $fail(self::SOURCES_VALIDATION_MESSAGE);

                    return;
                }
            }
        };
    }

    private static function isValidSourceShape(mixed $source): bool
    {
        if (! is_array($source)) {
            return false;
        }

        foreach (['knowledge_version_id', 'chunk_source_field', 'chunk_index', 'similarity_score'] as $field) {
            if (! array_key_exists($field, $source)) {
                return false;
            }
        }

        if (filter_var($source['knowledge_version_id'], FILTER_VALIDATE_INT) === false
            || (int) $source['knowledge_version_id'] < 1) {
            return false;
        }

        if (! in_array($source['chunk_source_field'], ['approved_content', 'question_variations', 'customer_response_example'], true)) {
            return false;
        }

        if (filter_var($source['chunk_index'], FILTER_VALIDATE_INT) === false
            || (int) $source['chunk_index'] < 0) {
            return false;
        }

        if (! is_numeric($source['similarity_score'])) {
            return false;
        }

        $score = (float) $source['similarity_score'];

        return $score >= 0.0 && $score <= 1.0;
    }

    /**
     * ADR-093 decision 3 — an assistant row may only be born as the
     * write-ahead in_progress row (null content, no sources), and an agent
     * row may not carry a lifecycle status. The policy itself lives in
     * MessageTransitions; this method is the only creation path.
     */
    public function create(Conversation $conversation, ?User $actor, array $data): Message
    {
        abort_if($actor === null || $conversation->agent_id !== $actor->id, 403, 'Not your conversation.');

        $role = $data['role'];
        $status = $data['response_status'] ?? null;
        $content = $data['content'] ?? null;

        // ADR-097 — the conversation's mode is part of the creation policy: a
        // builder answer has no retrieval and therefore no sources, so it is
        // born terminal instead of going through complete().
        if (($field = MessageTransitions::creationViolation($role, $status, $content, $conversation->mode)) !== null) {
            throw ValidationException::withMessages([
                $field => $field === 'content'
                    ? 'An assistant message must be created without content, unless it is a builder answer with non-blank content.'
                    : 'This role cannot be created with that response status.',
            ]);
        }

        $bornWithContent = $role === 'agent'
            || ($status === MessageTransitions::ANSWERED && MessageTransitions::isBuilderMode($conversation->mode));

        return $conversation->messages()->create([
            'role' => $role,
            // Chat sources never arrive on the creation path: the write-ahead
            // row is born empty and is completed through complete(). A builder
            // answer carries its own text because it has no sources to attach.
            'content' => $bornWithContent ? $content : null,
            'response_status' => MessageTransitions::normaliseCreationStatus($role, $status, $conversation->mode),
        ]);
    }

    /**
     * ADR-092 #4 / ADR-093 decision 2 — the versioned (protocol 1) answer or
     * failure completion, with its sources, written atomically.
     */
    public function complete(Message $message, ?User $actor, array $data): Message
    {
        return DB::transaction(function () use ($message, $actor, $data) {
            $locked = $this->lock($message, $actor);
            abort_if($locked->role !== 'assistant', 422, 'Only an assistant message can be completed.');

            $status = $data['response_status'];
            $sources = $data['sources'] ?? [];
            $outcome = MessageTransitions::versionedEdge($locked->response_status, $status);

            // Sourced answers (streamed or instant FAQ) allow only exact replay.
            if ($outcome === MessageTransitions::REPLAY
                && ($locked->content !== $data['content']
                    || $this->canonicalSources($locked->sources()->get()->toArray()) !== $this->canonicalSources($sources))) {
                $outcome = MessageTransitions::CONFLICT;
            }

            switch ($outcome) {
                case MessageTransitions::PRESERVE:
                    // Late failure callback: acknowledge the saved answer and
                    // never downgrade it (ADR-092 #4).
                    return $locked;
                case MessageTransitions::REPLAY:
                    // Same visibility requirement as the original write, so a
                    // sibling that lost sharing cannot replay its way in.
                    $this->assertVisibleSources($locked->organization_id, $sources);

                    return $locked;
                case MessageTransitions::CONFLICT:
                    abort(409, 'Message completion conflicts with the saved answer.');
                case MessageTransitions::APPLY:
                    break;
                default:
                    abort(409, 'Message is no longer in progress.');
            }

            $this->assertContentRules($status, $data['content'] ?? null);
            if ($status === MessageTransitions::ANSWERED && count($sources) === 0) {
                throw ValidationException::withMessages(['sources' => 'An answered message requires at least one source.']);
            }
            if ($status === MessageTransitions::GATEKEEPER_MATCH) {
                $source = reset($sources);
                if (count($sources) !== 1 || ! self::isValidSourceShape($source)
                    || $source['chunk_source_field'] !== 'customer_response_example'
                    || (int) $source['chunk_index'] !== 0 || (float) $source['similarity_score'] !== 1.0) {
                    throw ValidationException::withMessages(['sources' => self::SOURCES_VALIDATION_MESSAGE]);
                }
            }
            if ($status === MessageTransitions::SYNC_FAILED && count($sources) !== 0) {
                throw ValidationException::withMessages(['sources' => 'A failed message cannot retain sources.']);
            }

            if ($status === MessageTransitions::SYNC_FAILED) {
                $locked->sources()->delete();
                $locked->update([
                    'content' => null,
                    'response_status' => MessageTransitions::SYNC_FAILED,
                ]);

                return $locked->fresh();
            }

            $this->assertVisibleSources($locked->organization_id, $sources);
            $this->replaceSourceRows($locked, $sources);
            $locked->update([
                'content' => $data['content'],
                'response_status' => $status,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * ADR-093 decision 6 — the legacy (unversioned) PUT is an adapter too, so
     * it shares the row lock and the transition table with the versioned
     * completion. Phase 2 has landed: an `answered` write through this path is
     * rejected with one stable 409 code, because the deployed frontend writes
     * every answer through the versioned contract. Everything the phase-1
     * compatibility window still carries — instant statuses, the failure
     * marker, and their exact-retry acknowledgements — is unchanged.
     */
    public function update(Message $message, ?User $actor, array $data): Message
    {
        return DB::transaction(function () use ($message, $actor, $data) {
            $locked = $this->lock($message, $actor);
            abort_if($locked->role !== 'assistant', 422, 'Only an assistant message can be updated.');

            $status = $data['response_status'];
            $outcome = MessageTransitions::legacyEdge($locked->response_status, $status);

            if ($outcome === MessageTransitions::VERSION_REQUIRED) {
                // One stable code, not a prose sentence: an old client (or a log
                // reader) can tell this apart from the other 409s on this route,
                // and the row is left untouched so nothing half-written survives.
                abort(409, 'completion_version_required: a sourced reply must be written through the versioned completion contract (completion_version=1).');
            }

            if ($outcome !== MessageTransitions::APPLY) {
                abort(409, 'This message has already reached a final state.');
            }

            // A repeat onto a finished instant reply is an acknowledgement,
            // never a write: some instant statuses (web_search_answered) feed
            // conversation memory, so a retry may neither rewrite the text nor
            // bump updated_at. A differing payload is a conflict.
            if ($locked->response_status === $status) {
                if (! $this->sameInstantPayload($locked, $data)) {
                    abort(409, 'This message has already reached a final state.');
                }

                return $locked;
            }

            $this->assertContentRules($status, $data['content'] ?? null);

            $attributes = array_intersect_key($data, array_flip([
                'content', 'response_status', 'disambiguation_options', 'web_search_sources',
            ]));
            if (MessageTransitions::requiresNullContent($status)) {
                // The failure marker never carries partial provider text or
                // partial source links (ADR-092 #4), legacy caller or not.
                $attributes['content'] = null;
                $locked->sources()->delete();
            }
            $locked->update($attributes);

            return $locked->fresh();
        });
    }

    /**
     * ADR-093 decision 5 — POST /messages/{id}/sources is a replace-set write
     * for non-terminal rows (so a retried legacy fill-in cannot duplicate
     * citations) and is rejected once the row is terminal.
     *
     * @return array<int, MessageSource>
     */
    public function replaceSources(Message $message, ?User $actor, array $sources): array
    {
        return DB::transaction(function () use ($message, $actor, $sources) {
            $locked = $this->lock($message, $actor);

            if (! MessageTransitions::canWriteSources($locked->response_status)) {
                abort(409, 'Sources cannot be changed after the message reached a final state.');
            }

            $this->assertVisibleSources($locked->organization_id, $sources);
            // ADR-118: only the old Next deployment needs to attach its first
            // source to an already finished FAQ. Neither legacy nor atomic
            // FAQ rows with saved evidence may have it replaced.
            if ($locked->response_status === MessageTransitions::GATEKEEPER_MATCH) {
                $existing = $locked->sources()->get();
                if ($existing->isNotEmpty()) {
                    abort_if($this->canonicalSources($existing->toArray()) !== $this->canonicalSources($sources),
                        409, 'Sources cannot be changed after the message reached a final state.');

                    return $existing->all();
                }
            }
            $this->replaceSourceRows($locked, $sources);

            return $locked->sources()->get()->all();
        });
    }

    /**
     * ADR-093 decision 1/2 — the stuck-message sweep is an adapter too. It
     * runs with no authenticated user (scheduled command) and is deliberately
     * cross-organisation, so it re-reads under its own row lock instead of the
     * actor-scoped lock(); the transition assertion is identical: only an
     * assistant row that is still in_progress and genuinely stale may become
     * sync_failed, and the failure marker carries no partial text or sources.
     */
    public function failStuck(Message $message, int $stuckAfterMinutes): bool
    {
        return DB::transaction(function () use ($message, $stuckAfterMinutes) {
            // ADR-098 — a candidate can be hard-deleted with its conversation
            // between the sweep's SELECT and this lock; that must skip the row,
            // not abort the whole convergence run.
            $locked = Message::query()
                ->withoutGlobalScope(OrganizationScope::class)
                ->lockForUpdate()
                ->find($message->id);

            if ($locked === null) {
                return false;
            }

            // ADR-098 — one clock. `created_at` is the only timestamp nothing
            // legitimately moves, and it is the same basis the outcome report
            // counts leftovers on, so the two can no longer disagree.
            $staleBefore = now()->subMinutes($stuckAfterMinutes);
            if ($locked->role !== 'assistant'
                || $locked->response_status !== MessageTransitions::IN_PROGRESS
                || $locked->created_at === null
                || ! $locked->created_at->lt($staleBefore)) {
                return false;
            }

            $locked->sources()->delete();
            $locked->update([
                'content' => null,
                'response_status' => MessageTransitions::SYNC_FAILED,
            ]);

            return true;
        });
    }

    /**
     * Re-read the row inside the transaction, under the caller's organisation
     * scope, and take the row lock that serialises a legacy write against a
     * versioned completion (ADR-093 decision 1/2).
     */
    protected function lock(Message $message, ?User $actor): Message
    {
        $locked = Message::query()
            ->lockForUpdate()
            ->findOrFail($message->id);

        $this->assertOwnership($locked, $actor);

        return $locked;
    }

    protected function assertOwnership(Message $message, ?User $actor): void
    {
        abort_if($actor === null, 403, 'Not your conversation.');
        // Defence in depth: OrganizationScope already filtered the re-read,
        // this makes the tenant boundary explicit where the write happens.
        abort_unless((int) $message->organization_id === (int) $actor->organization_id, 404);
        // Query the relation instead of lazy/eager loading it: the locked model
        // is returned to the client, and a loaded relation would change the
        // acknowledgement shape only on replay/preserve paths.
        $ownerId = $message->conversation()->value('agent_id');
        abort_if((int) $ownerId !== (int) $actor->id, 403, 'Not your conversation.');
    }

    /**
     * ADR-093 decision 4 — visibility is checked inside the transaction against
     * the message owner's organisation plus its authorised sharing-group
     * siblings. Nonexistent and foreign ids deliberately produce the same
     * `sources` validation key, so the response is not an id-existence oracle.
     */
    protected function assertVisibleSources(int $organizationId, array $sources): void
    {
        $versionIds = collect($sources)->pluck('knowledge_version_id')->unique()->all();
        if ($versionIds === []) {
            return;
        }

        // ADR-094 — the predicate now mirrors retrieval instead of accepting any
        // sibling version:
        //  - own organisation: any version, any status. A retrieved version can be
        //    archived or unpublished between retrieval and completion, and failing
        //    that completion would lose a legitimate answer.
        //  - sharing-group sibling: only content that has been public at least once
        //    (`published_at`), and only while the item is not soft-deleted. A draft
        //    the sibling never published was never retrievable, so citing it is a
        //    visibility breach rather than an in-flight race.
        $ownCount = KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $organizationId)
            ->whereIn('id', $versionIds)
            ->count();

        $siblingIds = Organization::sharingGroupSiblingIds($organizationId);
        $sharedCount = $siblingIds === [] ? 0 : KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->whereIn('knowledge_versions.organization_id', $siblingIds)
            ->whereIn('knowledge_versions.id', $versionIds)
            ->whereNotNull('knowledge_items.published_at')
            ->whereNull('knowledge_items.deleted_at')
            ->count();

        if ($ownCount + $sharedCount !== count($versionIds)) {
            throw ValidationException::withMessages(['sources' => self::SOURCES_VALIDATION_MESSAGE]);
        }
    }

    /**
     * ADR-093 decision 2 guard — answered needs real text, failure stores none.
     * Whitespace/invisible-only content is blank (ADR-092 clarification).
     */
    protected function assertContentRules(string $status, ?string $content): void
    {
        if (MessageTransitions::requiresNonBlankContent($status)
            && ($content === null || Str::trim($content) === '')) {
            throw ValidationException::withMessages(['content' => 'The content field must not be blank.']);
        }

        if (MessageTransitions::requiresNullContent($status) && $content !== null) {
            throw ValidationException::withMessages(['content' => 'The content field must be null when the message fails.']);
        }
    }

    protected function replaceSourceRows(Message $message, array $sources): void
    {
        $message->sources()->delete();
        foreach ($sources as $source) {
            $message->sources()->create([
                'organization_id' => $message->organization_id,
                'knowledge_version_id' => (int) $source['knowledge_version_id'],
                'chunk_source_field' => $source['chunk_source_field'],
                'chunk_index' => (int) $source['chunk_index'],
                'similarity_score' => (float) $source['similarity_score'],
            ]);
        }
    }

    /**
     * A repeat write onto an instant row is only a retry if nothing it could
     * change would differ. Content is what memory reads; the two auxiliary
     * payloads are included so a "retry" cannot swap citations or options.
     */
    protected function sameInstantPayload(Message $locked, array $data): bool
    {
        $canonical = static fn (mixed $value): string => json_encode($value ?? []) ?: '';

        return $locked->content === ($data['content'] ?? null)
            && $canonical($locked->disambiguation_options) === $canonical($data['disambiguation_options'] ?? null)
            && $canonical($locked->web_search_sources) === $canonical($data['web_search_sources'] ?? null);
    }

    protected function canonicalSources(array $sources): array
    {
        return collect($sources)->map(fn (array $source) => [
            'knowledge_version_id' => (int) $source['knowledge_version_id'],
            'chunk_source_field' => $source['chunk_source_field'],
            'chunk_index' => (int) $source['chunk_index'],
            // Laravel binds floats as PDO::PARAM_STR, using PHP's configured
            // precision. Compare that same representation on both sides of a
            // replay (ADR-092 clarification: no epsilon tolerance).
            'similarity_score' => (float) (string) (float) $source['similarity_score'],
        ])->sortBy(fn (array $source) => json_encode($source))->values()->all();
    }
}
