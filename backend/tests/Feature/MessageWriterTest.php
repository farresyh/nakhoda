<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Organization;
use App\Models\User;
use App\Services\MessageWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ADR-093 — App\Services\MessageWriter is the only writer of messages and
 * message_sources after creation. Each test below is a real HTTP call that
 * proves the adapter routes through the writer, and the writer enforces the
 * transition table + tenant-safe source visibility.
 */
class MessageWriterTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $agent;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('r2');

        $this->organization = Organization::factory()->create();
        $this->agent = User::factory()->create([
            'organization_id' => $this->organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
        $this->conversation = Conversation::factory()->create([
            'organization_id' => $this->organization->id,
            'agent_id' => $this->agent->id,
        ]);
        $this->actingAs($this->agent);
    }

    private function pending(array $attributes = []): Message
    {
        return Message::factory()->create(array_merge([
            'organization_id' => $this->organization->id,
            'conversation_id' => $this->conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ], $attributes));
    }

    private function source(?Organization $organization = null): array
    {
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization?->id ?? $this->organization->id,
        ]);

        return [
            'knowledge_version_id' => $version->id,
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'similarity_score' => 0.83,
        ];
    }

    private function answer(array $sources, string $content = 'Approved synthetic answer.'): array
    {
        return [
            'completion_version' => 1,
            'response_status' => 'answered',
            'content' => $content,
            'sources' => $sources,
        ];
    }

    private function postAssistant(array $payload): TestResponse
    {
        return $this->postJson("/api/conversations/{$this->conversation->id}/messages", $payload);
    }

    /**
     * ADR-093 decision 1 — the controller is an adapter. Binding a recording
     * subclass proves the request path actually entered MessageWriter instead
     * of writing the row itself.
     */
    private function spyOnWriter(): MessageWriter
    {
        $spy = new class extends MessageWriter
        {
            /** @var array<string, int> */
            public array $calls = [];

            public function create(Conversation $conversation, ?User $actor, array $data): Message
            {
                $this->calls['create'] = ($this->calls['create'] ?? 0) + 1;

                return parent::create($conversation, $actor, $data);
            }

            public function complete(Message $message, ?User $actor, array $data): Message
            {
                $this->calls['complete'] = ($this->calls['complete'] ?? 0) + 1;

                return parent::complete($message, $actor, $data);
            }

            public function update(Message $message, ?User $actor, array $data): Message
            {
                $this->calls['update'] = ($this->calls['update'] ?? 0) + 1;

                return parent::update($message, $actor, $data);
            }

            public function replaceSources(Message $message, ?User $actor, array $sources): array
            {
                $this->calls['replaceSources'] = ($this->calls['replaceSources'] ?? 0) + 1;

                return parent::replaceSources($message, $actor, $sources);
            }

            public function failStuck(Message $message, int $stuckAfterMinutes): bool
            {
                $this->calls['failStuck'] = ($this->calls['failStuck'] ?? 0) + 1;

                return parent::failStuck($message, $stuckAfterMinutes);
            }
        };

        $this->app->instance(MessageWriter::class, $spy);

        return $spy;
    }

    // ── Slice 1 — the versioned completion runs through the writer ──────

    public function test_versioned_completion_is_written_through_the_message_writer(): void
    {
        $spy = $this->spyOnWriter();
        $message = $this->pending();
        $source = $this->source();

        $this->putJson("/api/messages/{$message->id}", $this->answer([$source]))->assertOk()
            ->assertJsonPath('message.response_status', 'answered')
            ->assertJsonPath('chat_completion_version', 1);

        $this->assertSame(['complete' => 1], $spy->calls);
        $this->assertSame('answered', $message->fresh()->response_status);
        $this->assertSame(1, MessageSource::where('message_id', $message->id)->count());
    }

    public function test_versioned_replay_conflict_and_late_failure_keep_their_exact_contract_through_the_writer(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $before = $message->fresh()->getAttributes();
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $this->assertSame($before, $message->fresh()->getAttributes());

        $this->putJson("/api/messages/{$message->id}", [...$payload, 'content' => 'Changed synthetic answer.'])
            ->assertConflict();
        $this->assertSame($before, $message->fresh()->getAttributes());

        $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
        ])->assertOk()->assertJsonPath('message.response_status', 'answered');
        $this->assertSame($before, $message->fresh()->getAttributes());
    }

    // ── Slice 2 — store() may only create a write-ahead assistant row ───

    public function test_assistant_creation_is_routed_through_the_message_writer(): void
    {
        $spy = $this->spyOnWriter();
        $this->postAssistant(['role' => 'assistant', 'content' => null, 'response_status' => 'in_progress'])
            ->assertCreated();

        $this->assertSame(['create' => 1], $spy->calls);
    }

    public function test_assistant_cannot_be_born_answered_or_in_any_other_state(): void
    {
        foreach (['answered', 'sync_failed', 'canned', 'blocked', 'gatekeeper_match', 'insufficient', 'disambiguation', 'web_search_answered', 'quota_exceeded'] as $status) {
            $this->postAssistant(['role' => 'assistant', 'content' => 'Born answered synthetic answer.', 'response_status' => $status])
                ->assertUnprocessable()->assertJsonValidationErrors('response_status');
            $this->assertSame(0, Message::query()->count(), $status);
        }
    }

    public function test_assistant_cannot_be_born_with_content(): void
    {
        $this->postAssistant(['role' => 'assistant', 'content' => 'Synthetic partial text.', 'response_status' => 'in_progress'])
            ->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->assertSame(0, Message::query()->count());

        // TrimStrings still runs on creation, so a whitespace-only body is
        // normalised to null — it is not content, and it is not a rejection.
        $this->postAssistant(['role' => 'assistant', 'content' => '   ', 'response_status' => 'in_progress'])
            ->assertCreated()->assertJsonPath('message.content', null);
        $this->assertSame(1, Message::query()->count());
    }

    public function test_assistant_creation_normalises_to_in_progress_and_advertises_capability_one(): void
    {
        $this->postAssistant(['role' => 'assistant', 'content' => null, 'response_status' => 'in_progress'])
            ->assertCreated()
            ->assertJsonPath('chat_completion_version', 1)
            ->assertJsonPath('message.role', 'assistant')
            ->assertJsonPath('message.content', null)
            ->assertJsonPath('message.response_status', 'in_progress')
            ->assertJsonMissingPath('message.chat_completion_version');

        // Absent status is normalised, never left null on an assistant row.
        $this->postAssistant(['role' => 'assistant', 'content' => null])
            ->assertCreated()
            ->assertJsonPath('chat_completion_version', 1)
            ->assertJsonPath('message.response_status', 'in_progress');
    }

    public function test_assistant_creation_never_persists_sources(): void
    {
        $this->postAssistant([
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
            'sources' => [$this->source()],
        ])->assertCreated()->assertJsonPath('message.response_status', 'in_progress');

        $message = Message::query()->sole();
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_agent_rows_cannot_set_a_response_status(): void
    {
        $this->postAssistant(['role' => 'agent', 'content' => 'Synthetic question.', 'response_status' => 'canned'])
            ->assertUnprocessable()->assertJsonValidationErrors('response_status');
        $this->assertSame(0, Message::query()->count());

        $this->postAssistant(['role' => 'agent', 'content' => 'Synthetic question.'])
            ->assertCreated()
            ->assertJsonPath('message.role', 'agent')
            ->assertJsonPath('message.content', 'Synthetic question.')
            ->assertJsonPath('message.response_status', null)
            ->assertJsonMissingPath('chat_completion_version');
    }

    // ── Slice 3 — the legacy PUT is a writer adapter under the table ────

    public function test_legacy_update_is_written_through_the_message_writer(): void
    {
        $spy = $this->spyOnWriter();
        $message = $this->pending();

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Canned synthetic reply.', 'response_status' => 'canned',
        ])->assertOk()->assertJsonPath('message.response_status', 'canned');

        $this->assertSame(['update' => 1], $spy->calls);
    }

    public function test_legacy_answered_row_cannot_be_downgraded_to_sync_failed(): void
    {
        $message = $this->pending(['content' => 'Saved synthetic answer.', 'response_status' => 'answered']);
        $message->sources()->create([...$this->source(), 'organization_id' => $this->organization->id]);

        $this->putJson("/api/messages/{$message->id}", [
            'content' => null, 'response_status' => 'sync_failed',
        ])->assertConflict();

        $this->assertSame('answered', $message->fresh()->response_status);
        $this->assertSame('Saved synthetic answer.', $message->fresh()->content);
        $this->assertSame(1, $message->sources()->count());
    }

    public function test_legacy_answered_row_cannot_be_rewritten(): void
    {
        $message = $this->pending(['content' => 'Saved synthetic answer.', 'response_status' => 'answered']);

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Overwritten synthetic answer.', 'response_status' => 'answered',
        ])->assertConflict();
        $this->assertSame('Saved synthetic answer.', $message->fresh()->content);

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Overwritten synthetic answer.', 'response_status' => 'blocked',
        ])->assertConflict();
        $this->assertSame('answered', $message->fresh()->response_status);
    }

    // The blank/null content rule for an answered row is now only reachable through the
    // versioned completion path (ADR-093 decision 6 phase 2 rejects the unversioned one
    // before content is inspected), and it is covered there by
    // ChatMessageCompletionTest::test_version_one_completion_rejects_whitespace_only_content_without_mutation.

    public function test_legacy_failure_never_stores_partial_text(): void
    {
        $message = $this->pending(['content' => 'Partial synthetic text']);
        $message->sources()->create([...$this->source(), 'organization_id' => $this->organization->id]);

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Partial synthetic text', 'response_status' => 'sync_failed',
        ])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->assertSame('in_progress', $message->fresh()->response_status);

        $this->putJson("/api/messages/{$message->id}", [
            'content' => null, 'response_status' => 'sync_failed',
        ])->assertOk()->assertJsonPath('message.content', null);
        $this->assertSame('sync_failed', $message->fresh()->response_status);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_legacy_in_progress_to_every_instant_status_still_works(): void
    {
        foreach (['canned', 'blocked', 'gatekeeper_match', 'insufficient', 'disambiguation', 'web_search_answered', 'quota_exceeded'] as $status) {
            $message = $this->pending();
            $this->putJson("/api/messages/{$message->id}", [
                'content' => 'Instant synthetic reply.', 'response_status' => $status,
            ])->assertOk()->assertJsonPath('message.response_status', $status);
            $this->assertSame($status, $message->fresh()->response_status);
        }

        // ADR-092 #1's gatekeeper short-circuit may legitimately have no
        // customer_response_example; an instant status is not the answered
        // content rule, so this stays accepted (no new rejection).
        $message = $this->pending();
        $this->putJson("/api/messages/{$message->id}", [
            'content' => '', 'response_status' => 'gatekeeper_match',
        ])->assertOk()->assertJsonPath('message.response_status', 'gatekeeper_match');
        $this->assertNull($message->fresh()->content);
    }

    public function test_legacy_answered_write_is_rejected_with_one_stable_code(): void
    {
        // ADR-093 decision 6, phase 2 — the deployed frontend writes every answer
        // through the versioned contract, so the compatibility edge is closed. The
        // rejection is its own code, not the generic "final state" 409, and it
        // leaves the row exactly as it was: no content, no sources, still open.
        $message = $this->pending();

        $response = $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Legacy synthetic answer.', 'response_status' => 'answered',
        ]);

        $response->assertStatus(409)->assertJsonMissingPath('chat_completion_version');
        $this->assertStringContainsString('completion_version_required', (string) $response->json('message'));

        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertNull($message->fresh()->content);
        $this->assertSame(0, $message->fresh()->sources()->count());
    }

    public function test_legacy_write_and_versioned_completion_cannot_both_win(): void
    {
        // SQLite cannot prove PostgreSQL lock contention (ADR-093 trade-off);
        // this proves the outcome ordering the lock exists to guarantee: once
        // the versioned answer is committed, the racing legacy write loses.
        $message = $this->pending();
        $this->putJson("/api/messages/{$message->id}", $this->answer([$this->source()]))->assertOk();

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Racing legacy reply.', 'response_status' => 'canned',
        ])->assertConflict();
        $this->putJson("/api/messages/{$message->id}", [
            'content' => null, 'response_status' => 'sync_failed',
        ])->assertConflict();

        $this->assertSame('answered', $message->fresh()->response_status);
        $this->assertSame('Approved synthetic answer.', $message->fresh()->content);
        $this->assertSame(1, $message->sources()->count());
    }

    public function test_ownership_is_checked_before_validation_and_transition(): void
    {
        // ADR-093 keeps the existing ordering: a non-owner gets 403 before the
        // payload is even validated, so ownership is never probed through 422
        // or 409 responses.
        $message = $this->pending(['content' => 'Saved synthetic answer.', 'response_status' => 'answered']);
        $other = User::factory()->create([
            'organization_id' => $this->organization->id, 'role' => 'agent', 'status' => 'active',
        ]);
        $this->actingAs($other);

        $this->putJson("/api/messages/{$message->id}", ['response_status' => 'not-a-status'])->assertForbidden();
        $this->putJson("/api/messages/{$message->id}", [
            'content' => null, 'response_status' => 'sync_failed',
        ])->assertForbidden();
        $this->storeSources($message->id, [$this->source()])->assertForbidden();

        $this->assertSame('answered', $message->fresh()->response_status);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_every_legacy_mutation_re_reads_the_row_inside_a_transaction(): void
    {
        $message = $this->pending();
        // RefreshDatabase already holds a test transaction; the writer's own
        // transaction is therefore observed one level deeper. The route-model
        // binding select happens at the baseline level, the writer's re-read
        // and the UPDATE must happen deeper.
        $baseline = DB::transactionLevel();
        $selects = [];
        $updates = [];
        DB::listen(function ($query) use (&$selects, &$updates) {
            $sql = strtolower(ltrim($query->sql));
            if (! str_contains($sql, '"messages"') && ! str_contains($sql, '`messages`')) {
                return;
            }
            if (str_starts_with($sql, 'select')) {
                $selects[] = DB::transactionLevel();
            } elseif (str_starts_with($sql, 'update')) {
                $updates[] = DB::transactionLevel();
            }
        });

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Canned synthetic reply.', 'response_status' => 'canned',
        ])->assertOk();

        $this->assertNotEmpty($selects);
        $this->assertNotEmpty(array_filter($selects, fn (int $level) => $level > $baseline),
            'The writer must re-read the row inside its own transaction.');
        $this->assertNotEmpty($updates);
        foreach ($updates as $level) {
            $this->assertGreaterThan($baseline, $level);
        }
    }

    // ── Slice 4 — tenant-safe source writes ─────────────────────────────

    private function storeSources(int $messageId, array $sources): TestResponse
    {
        return $this->postJson("/api/messages/{$messageId}/sources", ['sources' => $sources]);
    }

    public function test_source_write_is_routed_through_the_message_writer(): void
    {
        $spy = $this->spyOnWriter();
        $message = $this->pending();

        $this->storeSources($message->id, [$this->source()])->assertCreated();

        $this->assertSame(['replaceSources' => 1], $spy->calls);
    }

    public function test_foreign_nonexistent_and_malformed_sources_share_one_validation_response(): void
    {
        $foreign = $this->source(Organization::factory()->create());
        $valid = $this->source();
        $invisible = [
            [...$valid, 'knowledge_version_id' => 999999],
            $foreign,
        ];
        $malformed = [
            [...$valid, 'knowledge_version_id' => 'not-an-id'],
            [...$valid, 'chunk_source_field' => 'unknown_field'],
            [...$valid, 'chunk_index' => -1],
            [...$valid, 'chunk_index' => 0.5],
            [...$valid, 'similarity_score' => 1.5],
            array_diff_key($valid, ['knowledge_version_id' => true]),
            [[]],
        ];

        $messages = [];
        foreach ([...$invisible, ...$malformed] as $source) {
            $message = $this->pending();
            $response = $this->storeSources($message->id, [$source])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('sources');
            $this->assertArrayNotHasKey('sources.0.knowledge_version_id', $response->json('errors'));
            $this->assertSame(0, $message->sources()->count());

            $messages[] = [$response->json('errors.sources'), $message->fresh()->response_status, $message->fresh()->content];
        }

        // One indistinguishable response: no id-existence oracle.
        $this->assertCount(1, array_unique(array_map(fn (array $m) => json_encode($m), $messages), SORT_REGULAR));
    }

    public function test_versioned_completion_rejects_foreign_and_nonexistent_ids_identically(): void
    {
        $foreign = $this->source(Organization::factory()->create());
        $nonexistent = [...$this->source(), 'knowledge_version_id' => 999999];
        $responses = [];

        foreach ([$foreign, $nonexistent] as $source) {
            $message = $this->pending();
            $response = $this->putJson("/api/messages/{$message->id}", $this->answer([$source]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('sources');
            $this->assertSame('in_progress', $message->fresh()->response_status);
            $this->assertSame(0, $message->sources()->count());

            $responses[] = json_encode($response->json('errors.sources'));
        }

        $this->assertSame($responses[0], $responses[1]);
    }

    public function test_sharing_group_sibling_sources_are_accepted_by_the_source_route(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $this->organization->update(['knowledge_sharing_group_id' => $group->id]);
        $sibling = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $source = $this->source($sibling);
        // ADR-094: sibling visibility requires the item to have been published.
        KnowledgeVersion::withoutGlobalScopes()->findOrFail($source['knowledge_version_id'])->knowledgeItem()->withoutGlobalScopes()->firstOrFail()->update(['status' => 'published', 'published_at' => now()->subDay()]);
        $message = $this->pending(['content' => 'Instant synthetic reply.', 'response_status' => 'gatekeeper_match']);

        $this->storeSources($message->id, [$source])->assertCreated()
            ->assertJsonPath('sources.0.chunk_source_field', 'approved_content');

        $this->assertDatabaseHas('message_sources', [
            'message_id' => $message->id,
            'knowledge_version_id' => $source['knowledge_version_id'],
            'organization_id' => $this->organization->id,
        ]);
    }

    public function test_source_write_is_a_replace_set_on_instant_rows(): void
    {
        $message = $this->pending(['content' => 'Instant synthetic reply.', 'response_status' => 'gatekeeper_match']);
        $first = $this->source();

        $this->storeSources($message->id, [$first])->assertCreated();
        $this->assertSame(1, $message->sources()->count());

        // A retried legacy call is idempotent, not a duplicate insert.
        $this->storeSources($message->id, [$first])->assertCreated();
        $this->assertSame(1, $message->sources()->count());

        $replacement = [...$this->source(), 'chunk_index' => 2];
        $this->storeSources($message->id, [$replacement])->assertCreated();
        $this->assertSame(1, $message->sources()->count());
        $this->assertSame(2, (int) $message->sources()->sole()->chunk_index);
    }

    public function test_source_write_is_rejected_on_terminal_rows(): void
    {
        foreach (['answered', 'sync_failed'] as $status) {
            $message = $this->pending(['content' => 'Terminal synthetic reply.', 'response_status' => $status]);
            $message->sources()->create([...$this->source(), 'organization_id' => $this->organization->id]);

            $this->storeSources($message->id, [$this->source()])->assertConflict();
            $this->assertSame(1, $message->sources()->count(), $status);
            $this->assertSame($status, $message->fresh()->response_status);
        }
    }

    public function test_agent_rows_without_a_lifecycle_status_still_accept_sources(): void
    {
        // Not a terminal row: the legacy answer-attach path must keep working
        // for rows that never entered the assistant lifecycle.
        $message = $this->pending(['role' => 'agent', 'content' => 'Synthetic question.', 'response_status' => null]);

        $this->storeSources($message->id, [$this->source(), $this->source()])->assertCreated();
        $this->assertSame(2, $message->sources()->count());
    }

    // ── Slice 5 — history() and the stuck-message sweep ─────────────────

    public function test_history_excludes_answered_rows_without_content(): void
    {
        Message::factory()->create([
            'organization_id' => $this->organization->id, 'conversation_id' => $this->conversation->id,
            'role' => 'agent', 'content' => 'Synthetic question one.',
        ]);
        $this->pending(['content' => null, 'response_status' => 'answered']);

        Message::factory()->create([
            'organization_id' => $this->organization->id, 'conversation_id' => $this->conversation->id,
            'role' => 'agent', 'content' => 'Synthetic question two.',
        ]);
        $this->pending(['content' => "  \u{00A0} ", 'response_status' => 'web_search_answered']);

        Message::factory()->create([
            'organization_id' => $this->organization->id, 'conversation_id' => $this->conversation->id,
            'role' => 'agent', 'content' => 'Synthetic question three.',
        ]);
        $this->pending(['content' => 'Real synthetic answer.', 'response_status' => 'answered']);

        $this->getJson("/api/conversations/{$this->conversation->id}/messages/history?limit=5")
            ->assertOk()
            ->assertJsonCount(1, 'pairs')
            ->assertJsonPath('pairs.0.question', 'Synthetic question three.')
            ->assertJsonPath('pairs.0.answer', 'Real synthetic answer.');
    }

    public function test_sweep_is_written_through_the_message_writer_and_only_moves_stuck_in_progress_rows(): void
    {
        $spy = $this->spyOnWriter();
        $stuck = $this->stale($this->pending());
        $fresh = $this->pending();
        $answered = $this->stale($this->pending(['content' => 'Already answered.', 'response_status' => 'answered']));
        $canned = $this->stale($this->pending(['content' => 'Instant reply.', 'response_status' => 'canned']));

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertSame(['failStuck' => 1], $spy->calls);
        $this->assertSame('sync_failed', $stuck->fresh()->response_status);
        $this->assertSame('in_progress', $fresh->fresh()->response_status);
        $this->assertSame('answered', $answered->fresh()->response_status);
        $this->assertSame('canned', $canned->fresh()->response_status);
    }

    public function test_sweep_failure_marker_carries_no_partial_text_or_sources(): void
    {
        $stuck = $this->stale($this->pending(['content' => 'Partial synthetic text']));
        $stuck->sources()->create([...$this->source(), 'organization_id' => $this->organization->id]);

        $this->artisan('messages:sweep-stuck')->assertSuccessful();

        $this->assertSame('sync_failed', $stuck->fresh()->response_status);
        $this->assertNull($stuck->fresh()->content);
        $this->assertSame(0, $stuck->sources()->count());
    }

    public function test_writer_refuses_to_fail_a_terminal_row_even_when_called_directly(): void
    {
        $canned = $this->stale($this->pending(['content' => 'Instant reply.', 'response_status' => 'canned']));
        $answered = $this->stale($this->pending(['content' => 'Already answered.', 'response_status' => 'answered']));

        $writer = app(MessageWriter::class);

        $this->assertFalse($writer->failStuck($canned, 5));
        $this->assertFalse($writer->failStuck($answered, 5));
        $this->assertSame('canned', $canned->fresh()->response_status);
        $this->assertSame('answered', $answered->fresh()->response_status);
    }

    public function test_writer_refuses_to_fail_a_row_that_is_not_stale_yet(): void
    {
        $fresh = $this->pending();

        $this->assertFalse(app(MessageWriter::class)->failStuck($fresh, 5));
        $this->assertSame('in_progress', $fresh->fresh()->response_status);
    }

    private function stale(Message $message): Message
    {
        $message->timestamps = false;
        // ADR-098 — staleness is measured from created_at, so "stale" means the
        // row was created past the window, not merely touched since.
        $message->created_at = now()->subMinutes(10);
        $message->updated_at = now()->subMinutes(10);
        $message->save();

        return $message;
    }
}
