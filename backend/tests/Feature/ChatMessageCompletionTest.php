<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeSharingGroup;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use App\Services\MessageWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ChatMessageCompletionTest extends TestCase
{
    use RefreshDatabase;

    private User $agent;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Storage::fake('local');
        Storage::fake('r2');
        $organization = Organization::factory()->create();
        $this->agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
        $this->conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent->id]);
        $this->actingAs($this->agent);
    }

    private function pending(array $attributes = []): Message
    {
        return Message::factory()->create(array_merge([
            'organization_id' => $this->agent->organization_id,
            'conversation_id' => $this->conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ], $attributes));
    }

    private function source(?Organization $organization = null): array
    {
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization?->id ?? $this->agent->organization_id]);

        return ['knowledge_version_id' => $version->id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.83];
    }

    private function answer(array $sources): array
    {
        return ['completion_version' => 1, 'response_status' => 'answered', 'content' => 'Approved synthetic answer.', 'sources' => $sources];
    }

    private function faq(array $source): array
    {
        return [
            'completion_version' => 1,
            'response_status' => 'gatekeeper_match',
            'content' => 'Jawapan FAQ rekaan yang diluluskan.',
            'sources' => [[...$source, 'chunk_source_field' => 'customer_response_example', 'similarity_score' => 1]],
        ];
    }

    public function test_faq_save_is_atomic_exact_replay_and_immune_to_late_failure(): void
    {
        $message = $this->pending();
        $payload = $this->faq($this->source());
        $url = "/api/messages/{$message->id}";
        $this->putJson($url, $payload)->assertOk()
            ->assertJsonPath('message.response_status', 'gatekeeper_match')->assertJsonPath('chat_completion_version', 1);
        $stored = $message->fresh()->getAttributes();
        $sources = $message->sources()->get()->toArray();
        $this->assertCount(1, $sources);
        $this->assertSame($payload['sources'][0]['knowledge_version_id'], $sources[0]['knowledge_version_id']);

        $this->travel(1)->minutes();
        $this->putJson($url, $payload)->assertOk();
        $this->putJson($url, $this->faq($this->source()))->assertConflict();
        $this->putJson($url, [...$payload, 'content' => 'Changed answer'])->assertConflict();
        $this->postJson($url.'/sources', ['sources' => $payload['sources']])->assertCreated();
        $this->postJson($url.'/sources', ['sources' => $this->faq($this->source())['sources']])->assertConflict();
        $this->putJson($url, [
            ...$payload, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
        ])->assertOk()->assertJsonPath('message.response_status', 'gatekeeper_match');
        $this->assertSame($stored, $message->fresh()->getAttributes());
        $this->assertSame($sources, $message->sources()->get()->toArray());
    }

    public function test_faq_rejects_empty_blank_wrong_field_and_inaccessible_source_without_saving(): void
    {
        $message = $this->pending();
        $payload = $this->faq($this->source());
        $url = "/api/messages/{$message->id}";
        $this->putJson($url, [...$payload, 'sources' => []])->assertUnprocessable()->assertJsonValidationErrors('sources');
        $this->putJson($url, [...$payload, 'content' => "\u{FEFF}"])->assertUnprocessable()->assertJsonValidationErrors('content');
        $this->putJson($url, [...$payload, 'sources' => [$this->source()]])->assertUnprocessable()->assertJsonValidationErrors('sources');
        $this->putJson($url, $this->faq($this->source(Organization::factory()->create())))
            ->assertUnprocessable()->assertJsonValidationErrors('sources');
        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertNull($message->fresh()->content);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_faq_failure_after_source_insert_rolls_back_both_and_retry_succeeds(): void
    {
        $message = $this->pending();
        $payload = $this->faq($this->source());
        $url = "/api/messages/{$message->id}";
        $failOnce = true;
        Message::updating(function (Message $row) use ($message, &$failOnce) {
            if ($failOnce && $row->id === $message->id && $row->response_status === 'gatekeeper_match') {
                $failOnce = false;
                $this->assertSame(1, $row->sources()->count());
                throw new RuntimeException('Synthetic interrupted database write.');
            }
        });
        $this->putJson($url, $payload)->assertServerError();

        $this->assertFalse($failOnce);
        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertNull($message->fresh()->content);
        $this->assertSame(0, $message->sources()->count());

        $this->putJson($url, $payload)->assertOk()->assertJsonPath('message.content', $payload['content']);
        $this->assertSame(1, $message->sources()->count());
    }

    public function test_version_one_completion_preserves_exact_content_through_acknowledgement_and_replay(): void
    {
        $message = $this->pending();
        $payload = [...$this->answer([$this->source()]), 'content' => '  Approved synthetic answer.  '];

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk()
            ->assertJsonPath('message.content', $payload['content']);
        $this->assertSame($payload['content'], $message->fresh()->content);
        $before = $message->fresh()->getAttributes();
        $sourcesBefore = $message->sources()->get()->toArray();

        $this->travel(1)->minutes();
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk()
            ->assertJsonPath('message.content', $payload['content']);
        $this->assertSame($before, $message->fresh()->getAttributes());
        $this->assertSame($sourcesBefore, $message->sources()->get()->toArray());
        $this->putJson("/api/messages/{$message->id}", [...$payload, 'content' => trim($payload['content'])])
            ->assertConflict();
        $this->assertSame($before, $message->fresh()->getAttributes());
        $this->assertSame($sourcesBefore, $message->sources()->get()->toArray());
    }

    public function test_high_precision_source_score_replay_uses_the_persisted_numeric_representation(): void
    {
        $precision = ini_set('precision', '14');
        try {
            $message = $this->pending();
            $source = [...$this->source(), 'similarity_score' => 0.12345678901234567];
            $payload = $this->answer([$source]);
            $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
            $before = $message->fresh()->getAttributes();
            $sourcesBefore = $message->sources()->get()->toArray();
            $this->assertSame(0.12345678901235, (float) $sourcesBefore[0]['similarity_score']);
            $this->assertNotSame($source['similarity_score'], (float) $sourcesBefore[0]['similarity_score']);

            $this->travel(1)->minutes();
            $this->putJson("/api/messages/{$message->id}", $payload)->assertOk()
                ->assertJsonPath('message.content', $payload['content']);
            $this->assertSame($before, $message->fresh()->getAttributes());
            $this->assertSame($sourcesBefore, $message->sources()->get()->toArray());

            // Distinguish scores even at the last persisted significant digit;
            // this is not float32 rounding or a broad numerical tolerance.
            $changed = [...$source, 'similarity_score' => 0.12345678901234];
            $this->putJson("/api/messages/{$message->id}", $this->answer([$changed]))->assertConflict();
            $this->assertSame($before, $message->fresh()->getAttributes());
            $this->assertSame($sourcesBefore, $message->sources()->get()->toArray());
        } finally {
            ini_set('precision', $precision);
        }
    }

    public function test_version_one_completion_rejects_whitespace_only_content_without_mutation(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        foreach ([" \n\t ", "\u{00A0}", "\u{FEFF}"] as $content) {
            $this->putJson("/api/messages/{$message->id}", [...$payload, 'content' => $content])
                ->assertUnprocessable()->assertJsonValidationErrors('content');
            $this->assertSame('in_progress', $message->fresh()->response_status);
            $this->assertNull($message->fresh()->content);
            $this->assertSame(0, $message->sources()->count());
        }
    }

    public function test_non_completion_requests_keep_trimming_strings(): void
    {
        $message = $this->pending();
        // ADR-093 decision 6 phase 2 rejects an unversioned `answered` write, so the
        // legacy trimming assertion uses an instant status: the point being proved is
        // that the trim skip is scoped to the versioned completion path, not that
        // every legacy write was exempt from trimming.
        $this->putJson("/api/messages/{$message->id}", [
            'response_status' => 'insufficient', 'content' => '  Legacy synthetic reply.  ',
        ])->assertOk()->assertJsonPath('message.content', 'Legacy synthetic reply.');
        $this->assertSame('Legacy synthetic reply.', $message->fresh()->content);

        $this->postJson("/api/conversations/{$this->conversation->id}/messages", [
            'completion_version' => 1, 'role' => 'agent', 'content' => '  Synthetic question.  ',
        ])->assertCreated()->assertJsonPath('message.content', 'Synthetic question.');

        $source = [...$this->source(), 'chunk_source_field' => '  approved_content  '];
        // ADR-093 decision 6 rejects source writes on terminal rows, so the
        // trimming assertion runs on a still-open row instead of the answered
        // one above (the trimming behaviour itself is unchanged).
        $this->postJson("/api/messages/{$this->pending()->id}/sources", [
            'completion_version' => 1, 'sources' => [$source],
        ])->assertCreated()->assertJsonPath('sources.0.chunk_source_field', 'approved_content');
    }

    public function test_changed_completion_conflicts_without_touching_answer_or_sources(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $before = $message->fresh()->getAttributes();
        $sourcesBefore = $message->sources()->get()->toArray();
        $changes = [
            ['content' => 'Different synthetic answer.'],
            ['sources' => [[...$payload['sources'][0], 'chunk_index' => 1]]],
            ['sources' => [[...$payload['sources'][0], 'similarity_score' => 0.2]]],
            ['sources' => [$this->source()]],
            ['sources' => [[...$payload['sources'][0], 'chunk_source_field' => 'question_variations']]],
        ];
        foreach ($changes as $change) {
            $this->putJson("/api/messages/{$message->id}", array_replace($payload, $change))->assertConflict();
            $this->assertSame($before, $message->fresh()->getAttributes());
            $this->assertSame($sourcesBefore, $message->sources()->get()->toArray());
        }
    }

    public function test_late_failure_returns_the_actual_answer_ack_without_downgrading_it(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $before = $message->fresh()->getAttributes();
        $sourceIds = $message->sources()->pluck('id')->all();

        $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
        ])->assertOk()->assertJsonPath('chat_completion_version', 1)
            ->assertJsonPath('message.response_status', 'answered')
            ->assertJsonPath('message.content', $payload['content']);
        $this->assertSame($before, $message->fresh()->getAttributes());
        $this->assertSame($sourceIds, $message->sources()->pluck('id')->all());
    }

    public function test_failure_clears_any_partial_state_and_is_idempotent_and_excluded_from_memory(): void
    {
        $this->pending(['role' => 'agent', 'content' => 'Synthetic question', 'response_status' => null]);
        $message = $this->pending(['content' => 'Partial synthetic text']);
        $message->sources()->create([...$this->source(), 'organization_id' => $this->agent->organization_id]);
        $payload = ['completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => []];

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk()
            ->assertJsonPath('chat_completion_version', 1)
            ->assertJsonPath('message.content', null)
            ->assertJsonPath('message.response_status', 'sync_failed');
        $this->assertSame(0, $message->sources()->count());
        $before = $message->fresh()->getAttributes();
        $this->travel(1)->minutes();
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $this->assertSame($before, $message->fresh()->getAttributes());
        $this->getJson("/api/conversations/{$this->conversation->id}/messages/history")->assertOk()->assertJsonPath('pairs', []);
    }

    public function test_only_in_progress_assistant_messages_can_become_answered(): void
    {
        $payload = $this->answer([$this->source()]);
        foreach (['sync_failed', 'canned', 'blocked', 'insufficient', 'disambiguation', 'web_search_answered'] as $status) {
            $message = $this->pending(['response_status' => $status]);
            $this->putJson("/api/messages/{$message->id}", $payload)->assertConflict();
            $this->assertSame($status, $message->fresh()->response_status);
            $this->assertSame(0, $message->sources()->count());
        }
        $message = $this->pending(['role' => 'agent']);
        $this->putJson("/api/messages/{$message->id}", $payload)->assertUnprocessable();
        $this->assertSame('in_progress', $message->fresh()->response_status);
    }

    public function test_inaccessible_source_rejects_the_whole_completion_without_partial_writes(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source(), $this->source(Organization::factory()->create())]);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertUnprocessable()->assertJsonValidationErrors('sources');
        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertNull($message->fresh()->content);
        $this->assertSame(0, $message->sources()->count());
        $this->getJson("/api/conversations/{$this->conversation->id}/messages/history")->assertOk()->assertJsonPath('pairs', []);
    }

    public function test_invalid_completion_versions_fail_closed_before_mutation(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        foreach ([0, 2, null, 'legacy', true, 1.5] as $version) {
            $this->putJson("/api/messages/{$message->id}", [...$payload, 'completion_version' => $version])
                ->assertUnprocessable()->assertJsonValidationErrors('completion_version');
            $this->assertSame('in_progress', $message->fresh()->response_status);
            $this->assertSame(0, $message->sources()->count());
        }
    }

    public function test_answer_requires_nonblank_content_and_nonempty_valid_sources(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        $invalid = [
            [...$payload, 'content' => null],
            [...$payload, 'content' => " \n\t "],
            [...$payload, 'sources' => []],
            [...$payload, 'sources' => null],
            [...$payload, 'sources' => [[...$payload['sources'][0], 'knowledge_version_id' => 999999]]],
            [...$payload, 'sources' => [[...$payload['sources'][0], 'chunk_source_field' => 'unknown']]],
            [...$payload, 'sources' => [[...$payload['sources'][0], 'chunk_index' => -1]]],
            [...$payload, 'sources' => [[...$payload['sources'][0], 'chunk_index' => 0.5]]],
            [...$payload, 'sources' => [[...$payload['sources'][0], 'similarity_score' => 1.1]]],
            [...$payload, 'sources' => [[...$payload['sources'][0], 'similarity_score' => -0.1]]],
            [...$payload, 'sources' => [[]]],
            [...$payload, 'response_status' => 'canned'],
        ];
        $missing = $payload;
        unset($missing['content']);
        $invalid[] = $missing;
        $missing = $payload;
        unset($missing['sources']);
        $invalid[] = $missing;
        foreach ($invalid as $data) {
            $this->putJson("/api/messages/{$message->id}", $data)->assertUnprocessable();
            $this->assertSame('in_progress', $message->fresh()->response_status);
            $this->assertNull($message->fresh()->content);
            $this->assertSame(0, $message->sources()->count());
        }
    }

    public function test_failure_payload_cannot_retain_text_or_sources(): void
    {
        $message = $this->pending();
        $payload = ['completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => []];
        foreach ([['content' => 'Partial synthetic text'], ['sources' => [$this->source()]]] as $change) {
            $this->putJson("/api/messages/{$message->id}", array_replace($payload, $change))->assertUnprocessable();
            $this->assertSame('in_progress', $message->fresh()->response_status);
            $this->assertNull($message->fresh()->content);
            $this->assertSame(0, $message->sources()->count());
        }
    }

    public function test_failure_cannot_overwrite_unrelated_terminal_statuses(): void
    {
        foreach (['canned', 'blocked', 'insufficient', 'disambiguation', 'web_search_answered'] as $status) {
            $message = $this->pending(['content' => 'Existing synthetic reply', 'response_status' => $status]);
            $this->putJson("/api/messages/{$message->id}", [
                'completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
            ])->assertConflict();
            $this->assertSame($status, $message->fresh()->response_status);
            $this->assertSame('Existing synthetic reply', $message->fresh()->content);
        }
    }

    public function test_completion_replaces_legacy_partial_source_links_atomically(): void
    {
        $message = $this->pending();
        $source = $this->source();
        $message->sources()->create([...$source, 'organization_id' => $this->agent->organization_id]);
        $payload = $this->answer([$source]);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $this->assertSame(1, $message->sources()->count());
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $this->assertSame(1, $message->sources()->count());
    }

    public function test_sharing_group_sibling_sources_are_valid_even_after_archival(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $this->agent->organization->update(['knowledge_sharing_group_id' => $group->id]);
        $sibling = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $source = $this->source($sibling);
        // ADR-094: archived is only acceptable because the item was published at
        // some point — that is what makes it retrievable content, not a draft the
        // sibling never shared.
        KnowledgeVersion::withoutGlobalScopes()->findOrFail($source['knowledge_version_id'])->knowledgeItem()->withoutGlobalScopes()->firstOrFail()->update(['status' => 'archived', 'current_version_id' => null, 'published_at' => now()->subDay()]);
        $message = $this->pending();

        $this->putJson("/api/messages/{$message->id}", $this->answer([$source]))->assertOk()
            ->assertJsonPath('message.response_status', 'answered');
        $this->assertDatabaseHas('message_sources', [...$source, 'message_id' => $message->id, 'organization_id' => $this->agent->organization_id]);
    }

    public function test_sharing_group_sibling_never_published_draft_source_is_rejected(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $this->agent->organization->update(['knowledge_sharing_group_id' => $group->id]);
        $sibling = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        // The factory item is a draft that was never published: retrieval could
        // never have returned this version, so it must not be citable (ADR-094).
        $source = $this->source($sibling);
        $message = $this->pending();

        $this->putJson("/api/messages/{$message->id}", $this->answer([$source]))
            ->assertStatus(422)
            ->assertJsonPath('errors.sources.0', MessageWriter::SOURCES_VALIDATION_MESSAGE);

        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_sharing_group_sibling_soft_deleted_item_source_is_rejected(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $this->agent->organization->update(['knowledge_sharing_group_id' => $group->id]);
        $sibling = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $source = $this->source($sibling);
        $item = KnowledgeVersion::withoutGlobalScopes()->findOrFail($source['knowledge_version_id'])->knowledgeItem()->withoutGlobalScopes()->firstOrFail();
        $item->update(['status' => 'published', 'published_at' => now()->subDay()]);
        $item->delete();
        $message = $this->pending();

        $this->putJson("/api/messages/{$message->id}", $this->answer([$source]))->assertStatus(422);

        $this->assertSame(0, $message->sources()->count());
    }

    public function test_own_organization_never_published_draft_source_is_still_accepted(): void
    {
        $source = $this->source();
        $message = $this->pending();

        $this->putJson("/api/messages/{$message->id}", $this->answer([$source]))->assertOk()
            ->assertJsonPath('message.response_status', 'answered');

        $this->assertDatabaseHas('message_sources', [...$source, 'message_id' => $message->id]);
    }

    public function test_same_organization_different_owner_cannot_finalize_or_fail_a_message(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        $otherAgent = User::factory()->create(['organization_id' => $this->agent->organization_id, 'role' => 'agent', 'status' => 'active']);
        $this->actingAs($otherAgent);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertForbidden();
        $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
        ])->assertForbidden();
        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_other_tenant_message_is_not_bindable_even_for_a_sharing_sibling(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source()]);
        $group = KnowledgeSharingGroup::factory()->create();
        $this->agent->organization->update(['knowledge_sharing_group_id' => $group->id]);
        $otherOrg = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $otherAgent = User::factory()->create(['organization_id' => $otherOrg->id, 'role' => 'agent', 'status' => 'active']);
        $this->actingAs($otherAgent);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertNotFound();
        $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
        ])->assertNotFound();
        $this->actingAs($this->agent);
        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_database_insertion_failure_rolls_back_sources_and_message_together(): void
    {
        $message = $this->pending(['content' => 'Preexisting synthetic partial']);
        $source = $this->source();
        $old = $message->sources()->create([...$source, 'organization_id' => $this->agent->organization_id]);
        $before = $message->fresh()->getAttributes();
        $payload = $this->answer([$source, [...$source, 'chunk_index' => 1]]);
        // Real DB failure on the second insert, after the first insert and
        // partial-link deletion. This is an in-memory SQLite trigger only.
        DB::unprepared("CREATE TRIGGER reject_second_completion_source BEFORE INSERT ON message_sources WHEN NEW.chunk_index = 1 BEGIN SELECT RAISE(ABORT, 'synthetic source failure'); END");
        try {
            $this->putJson("/api/messages/{$message->id}", $payload)->assertStatus(500);
            $this->assertSame($before, $message->fresh()->getAttributes());
            $this->assertSame([$old->id], $message->sources()->pluck('id')->all());
        } finally {
            DB::unprepared('DROP TRIGGER reject_second_completion_source');
        }
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $this->assertSame(2, $message->sources()->count());
    }

    public function test_legacy_write_without_the_capability_flag_is_rejected_and_leaves_the_row_open(): void
    {
        $message = $this->pending();
        // ADR-093 decision 6, phase 2 — the unversioned answered write is closed. The
        // rejection is a 409 that does not advertise the versioned contract, and the
        // row stays open so the sweep (not this request) owns its fate.
        $this->putJson("/api/messages/{$message->id}", ['response_status' => 'answered', 'content' => 'Legacy synthetic answer'])
            ->assertConflict()->assertJsonMissingPath('chat_completion_version');

        $this->assertSame('in_progress', $message->fresh()->response_status);
        $this->assertNull($message->fresh()->content);
        $this->assertSame(0, $message->sources()->count());
    }

    public function test_only_completed_answers_enter_conversation_memory(): void
    {
        $this->pending(['role' => 'agent', 'content' => 'Synthetic approved question', 'response_status' => null]);
        $answer = $this->pending();
        $payload = $this->answer([$this->source()]);
        $this->putJson("/api/messages/{$answer->id}", $payload)->assertOk();
        $this->pending(['role' => 'agent', 'content' => 'Synthetic failed question', 'response_status' => null]);
        $failed = $this->pending();
        $this->putJson("/api/messages/{$failed->id}", [
            'completion_version' => 1, 'response_status' => 'sync_failed', 'content' => null, 'sources' => [],
        ])->assertOk();
        $this->getJson("/api/conversations/{$this->conversation->id}/messages/history")->assertOk()->assertJsonPath('pairs', [
            ['question' => 'Synthetic approved question', 'answer' => $payload['content']],
        ]);
    }

    public function test_completed_payload_replay_still_requires_source_visibility(): void
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $this->agent->organization->update(['knowledge_sharing_group_id' => $group->id]);
        $sibling = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $message = $this->pending();
        $source = $this->source($sibling);
        // ADR-094: a sibling's version is citable only when the item has been
        // published at least once — a never-published draft is not retrievable.
        KnowledgeVersion::withoutGlobalScopes()->findOrFail($source['knowledge_version_id'])->knowledgeItem()->withoutGlobalScopes()->firstOrFail()->update(['status' => 'published', 'published_at' => now()->subDay()]);
        $payload = $this->answer([$source]);
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $before = $message->fresh()->getAttributes();
        $sibling->update(['knowledge_sharing_group_id' => null]);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertUnprocessable()->assertJsonValidationErrors('sources');
        $this->assertSame($before, $message->fresh()->getAttributes());
        $this->assertSame(1, $message->sources()->count());
    }

    public function test_assistant_creation_advertises_protocol_without_changing_message_shape(): void
    {
        $this->postJson("/api/conversations/{$this->conversation->id}/messages", [
            'role' => 'assistant', 'content' => null, 'response_status' => 'in_progress',
        ])->assertCreated()
            ->assertJsonPath('chat_completion_version', 1)
            ->assertJsonPath('message.content', null)
            ->assertJsonPath('message.response_status', 'in_progress')
            ->assertJsonMissingPath('message.chat_completion_version');
    }

    public function test_answer_persists_sources_and_content_in_one_completion_acknowledgement(): void
    {
        $message = $this->pending();
        $source = $this->source();
        $payload = $this->answer([$source]);

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk()
            ->assertJsonPath('chat_completion_version', 1)
            ->assertJsonPath('message.response_status', 'answered')
            ->assertJsonPath('message.content', $payload['content']);
        $this->assertDatabaseHas('message_sources', [...$source, 'message_id' => $message->id, 'organization_id' => $this->agent->organization_id]);
        $this->assertSame('answered', $message->fresh()->response_status);
        $this->assertSame($payload['content'], $message->fresh()->content);
    }

    public function test_exact_completion_replay_does_not_duplicate_source_rows(): void
    {
        $message = $this->pending();
        $payload = $this->answer([$this->source(), $this->source()]);
        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $before = $message->fresh()->getAttributes();
        $sourceIds = $message->sources()->pluck('id')->all();

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk()
            ->assertJsonPath('chat_completion_version', 1);
        $this->assertSame($before, $message->fresh()->getAttributes());
        $this->assertSame($sourceIds, $message->sources()->pluck('id')->all());
    }
}
