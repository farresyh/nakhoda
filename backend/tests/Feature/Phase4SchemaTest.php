<?php

namespace Tests\Feature;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-023 #13) — org-isolation, auto-fill, and the
 * cascade/hard-delete lifecycle decisions locked in ADR-023 #5/#6 for the
 * six models new in Phase 4. Chunking/retrieval/chat behavior itself is
 * later slices, not this one.
 */
class Phase4SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_organization_scope_filters_conversations(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        Conversation::factory()->create(['organization_id' => $orgA->id, 'agent_id' => $this->agent($orgA)->id]);
        Conversation::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $this->agent($orgB)->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, Conversation::all());
    }

    public function test_creating_a_conversation_auto_fills_organization_id(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $this->actingAs($agent);

        $conversation = Conversation::create(['agent_id' => $agent->id]);

        $this->assertSame($organization->id, $conversation->organization_id);
    }

    public function test_deleting_a_conversation_cascades_to_its_messages(): void
    {
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $conversation->delete();

        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
    }

    public function test_organization_scope_filters_messages(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $convoA = Conversation::factory()->create(['organization_id' => $orgA->id, 'agent_id' => $this->agent($orgA)->id]);
        $convoB = Conversation::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $this->agent($orgB)->id]);

        Message::factory()->create(['organization_id' => $orgA->id, 'conversation_id' => $convoA->id]);
        Message::factory()->create(['organization_id' => $orgB->id, 'conversation_id' => $convoB->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, Message::all());
    }

    public function test_a_write_ahead_message_starts_in_progress_with_no_content(): void
    {
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $message = Message::create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);

        $this->assertNull($message->content);
        $this->assertSame('in_progress', $message->response_status);
    }

    public function test_deleting_a_message_cascades_to_its_sources(): void
    {
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);
        $source = MessageSource::factory()->create([
            'organization_id' => $organization->id,
            'message_id' => $message->id,
            'knowledge_version_id' => $version->id,
        ]);

        $message->delete();

        $this->assertDatabaseMissing('message_sources', ['id' => $source->id]);
    }

    public function test_message_source_survives_its_knowledge_chunk_being_deleted(): void
    {
        // ADR-023 #6 — message_sources references knowledge_version_id, not
        // knowledge_chunk_id, precisely so the audit trail outlives the
        // chunk's own hard-delete-on-republish lifecycle (ADR-023 #5).
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);
        $chunk = KnowledgeChunk::factory()->create(['organization_id' => $organization->id, 'knowledge_version_id' => $version->id]);
        $source = MessageSource::factory()->create([
            'organization_id' => $organization->id,
            'message_id' => $message->id,
            'knowledge_version_id' => $version->id,
            'chunk_source_field' => $chunk->chunk_source_field,
            'chunk_index' => $chunk->chunk_index,
        ]);

        $chunk->delete();

        $this->assertDatabaseHas('message_sources', ['id' => $source->id, 'knowledge_version_id' => $version->id]);
    }

    public function test_deleting_a_knowledge_version_cascades_to_its_chunks(): void
    {
        // The DB-level guarantee behind ADR-023 #5's chunk lifecycle — the
        // controller-level "delete chunks on unpublish/republish/archive"
        // logic is a later slice, this is just the FK itself.
        $organization = Organization::factory()->create();
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);
        $chunk = KnowledgeChunk::factory()->create(['organization_id' => $organization->id, 'knowledge_version_id' => $version->id]);

        $version->delete();

        $this->assertDatabaseMissing('knowledge_chunks', ['id' => $chunk->id]);
    }

    public function test_organization_scope_filters_knowledge_chunks(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $versionA = KnowledgeVersion::factory()->create(['organization_id' => $orgA->id]);
        $versionB = KnowledgeVersion::factory()->create(['organization_id' => $orgB->id]);

        KnowledgeChunk::factory()->create(['organization_id' => $orgA->id, 'knowledge_version_id' => $versionA->id]);
        KnowledgeChunk::factory()->create(['organization_id' => $orgB->id, 'knowledge_version_id' => $versionB->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, KnowledgeChunk::all());
    }

    public function test_knowledge_chunk_embedding_round_trips_through_the_vector_cast(): void
    {
        $organization = Organization::factory()->create();
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);
        $vector = array_fill(0, 1536, 0.5);

        $chunk = KnowledgeChunk::create([
            'organization_id' => $organization->id,
            'knowledge_version_id' => $version->id,
            'is_official_fact' => false,
            'chunk_source_field' => 'approved_content',
            'chunk_index' => 0,
            'content' => 'test chunk',
            'embedding' => $vector,
        ]);

        $this->assertSame($vector, $chunk->fresh()->embedding->toArray());
    }

    public function test_organization_scope_filters_answer_feedback(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $convoA = Conversation::factory()->create(['organization_id' => $orgA->id, 'agent_id' => $this->agent($orgA)->id]);
        $convoB = Conversation::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $this->agent($orgB)->id]);
        $messageA = Message::factory()->create(['organization_id' => $orgA->id, 'conversation_id' => $convoA->id]);
        $messageB = Message::factory()->create(['organization_id' => $orgB->id, 'conversation_id' => $convoB->id]);

        AnswerFeedback::factory()->create(['organization_id' => $orgA->id, 'message_id' => $messageA->id, 'agent_id' => $this->agent($orgA)->id]);
        AnswerFeedback::factory()->create(['organization_id' => $orgB->id, 'message_id' => $messageB->id, 'agent_id' => $this->agent($orgB)->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, AnswerFeedback::all());
    }

    public function test_an_incorrect_report_defaults_to_pending_review(): void
    {
        // CONV-6/DASH-5 — the row itself IS the leader review item, no
        // separate table.
        $organization = Organization::factory()->create();
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $feedback = AnswerFeedback::create([
            'organization_id' => $organization->id,
            'message_id' => $message->id,
            'agent_id' => $this->agent($organization)->id,
            'feedback_type' => 'incorrect',
            'reason' => 'This premium figure looks wrong.',
        ]);

        // DB-level default (migration) — not reflected back onto the
        // in-memory model without a re-fetch, same as every other defaulted
        // enum in this codebase (e.g. knowledge_items.status); application
        // code always sets it explicitly rather than relying on this.
        $this->assertSame('pending', $feedback->fresh()->review_status);
    }

    public function test_organization_scope_filters_system_settings(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        SystemSetting::factory()->create(['organization_id' => $orgA->id]);
        SystemSetting::factory()->create(['organization_id' => $orgB->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, SystemSetting::all());
    }

    public function test_compliance_reminder_text_defaults_to_null_meaning_not_customized(): void
    {
        $organization = Organization::factory()->create();

        $settings = SystemSetting::create(['organization_id' => $organization->id]);

        $this->assertNull($settings->compliance_reminder_text);
    }
}
