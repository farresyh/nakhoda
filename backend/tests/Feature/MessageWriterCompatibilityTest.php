<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ADR-093 review follow-ups (attempt 1):
 *  1. the versioned acknowledgement must not change shape between the first
 *     write and an idempotent replay / late-preserve response;
 *  2. a legacy instant terminal write stays idempotent so a transport retry
 *     does not surface a spurious 409.
 */
class MessageWriterCompatibilityTest extends TestCase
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

    private function pending(): Message
    {
        return Message::factory()->create([
            'organization_id' => $this->organization->id,
            'conversation_id' => $this->conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);
    }

    private function source(): array
    {
        $version = KnowledgeVersion::factory()->create(['organization_id' => $this->organization->id]);

        return [
            'knowledge_version_id' => $version->id,
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'similarity_score' => 0.83,
        ];
    }

    private function complete(Message $message, array $payload): TestResponse
    {
        return $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1,
            'content' => 'Synthetic answer.',
            'response_status' => 'answered',
            'sources' => [$this->source()],
            ...$payload,
        ]);
    }

    public function test_versioned_ack_shape_is_identical_for_first_write_and_replay(): void
    {
        $message = $this->pending();
        $sources = [$this->source()];

        $first = $this->complete($message, ['sources' => $sources]);
        $first->assertOk();
        $second = $this->complete($message, ['sources' => $sources]);
        $second->assertOk();

        $firstKeys = array_keys($first->json('message'));
        $replayKeys = array_keys($second->json('message'));

        $this->assertSame($firstKeys, $replayKeys, 'a replay must not add response fields');
        $this->assertSame($first->json('message'), $second->json('message'), 'a replay must return the identical message payload');
        $this->assertNotContains('conversation', $replayKeys, 'the acknowledgement must not expose the loaded relation');
    }

    public function test_late_failure_preserve_ack_shape_matches_the_saved_answer(): void
    {
        $message = $this->pending();
        $saved = $this->complete($message, ['sources' => [$this->source()]]);
        $saved->assertOk();

        $late = $this->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1,
            'content' => null,
            'response_status' => 'sync_failed',
            'sources' => [],
        ]);
        $late->assertOk();

        $this->assertSame(
            array_keys($saved->json('message')),
            array_keys($late->json('message')),
            'preserving an answered row must not change the ack shape'
        );
        $this->assertSame('answered', $late->json('message.response_status'));
    }

    public function test_repeating_a_legacy_instant_write_is_idempotent(): void
    {
        $message = $this->pending();
        $payload = [
            'content' => 'Synthetic insufficient reply.',
            'response_status' => 'insufficient',
        ];

        $this->putJson("/api/messages/{$message->id}", $payload)->assertOk();
        $stored = Message::query()->findOrFail($message->id);
        $second = $this->putJson("/api/messages/{$message->id}", $payload);

        $second->assertOk();
        $this->assertSame('insufficient', $second->json('message.response_status'));
        $this->assertSame('Synthetic insufficient reply.', $second->json('message.content'));
        // A repeat acknowledges the stored reply instead of rewriting it, so
        // the audit timestamp must not move either.
        $this->assertSame($stored->content, Message::query()->findOrFail($message->id)->content);
        $this->assertSame($stored->updated_at?->toIso8601String(), Message::query()->findOrFail($message->id)->updated_at?->toIso8601String());
    }

    public function test_legacy_instant_write_still_cannot_become_answered(): void
    {
        $message = $this->pending();
        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Synthetic insufficient reply.',
            'response_status' => 'insufficient',
        ])->assertOk();

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Synthetic answer.',
            'response_status' => 'answered',
        ])->assertStatus(409);
    }

    public function test_legacy_instant_retry_cannot_rewrite_a_finished_reply(): void
    {
        $message = $this->pending();
        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Synthetic web answer.',
            'response_status' => 'web_search_answered',
        ])->assertOk();

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Rewritten answer.',
            'response_status' => 'web_search_answered',
        ])->assertStatus(409);

        $this->assertSame('Synthetic web answer.', Message::query()->findOrFail($message->id)->content);
    }
}
