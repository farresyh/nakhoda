<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Backs /llm/chat (Next.js) — docs/adr.md ADR-023 #2/#6/#7. Ownership
 * (conversation belongs to exactly the agent who started it, CONV-2) is a
 * stricter check than plain org-scoping, exercised explicitly here.
 */
class ConversationAndMessageTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_agent_can_start_a_conversation(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)->postJson('/api/conversations')->assertCreated();

        $this->assertSame($agent->id, $response->json('conversation.agent_id'));
        $this->assertSame($organization->id, $response->json('conversation.organization_id'));
    }

    public function test_agent_can_post_a_message_to_their_own_conversation(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $response = $this->actingAs($agent)->postJson("/api/conversations/{$conversation->id}/messages", [
            'role' => 'agent',
            'content' => 'How long does a claim take?',
        ])->assertCreated();

        $this->assertSame('agent', $response->json('message.role'));
        $this->assertSame($conversation->id, $response->json('message.conversation_id'));
    }

    public function test_agent_cannot_post_a_message_to_another_agents_conversation(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);

        $this->actingAs($otherAgent)->postJson("/api/conversations/{$conversation->id}/messages", [
            'role' => 'agent',
            'content' => 'Trying to read someone elses chat',
        ])->assertForbidden();
    }

    public function test_a_write_ahead_assistant_message_can_be_created_with_null_content(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $response = $this->actingAs($agent)->postJson("/api/conversations/{$conversation->id}/messages", [
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ])->assertCreated();

        $this->assertNull($response->json('message.content'));
        $this->assertSame('in_progress', $response->json('message.response_status'));
    }

    public function test_agent_can_fill_in_a_write_ahead_message_after_streaming_finishes(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);

        $response = $this->actingAs($agent)->putJson("/api/messages/{$message->id}", [
            'content' => 'Claims are processed within 14 working days.',
            'response_status' => 'answered',
        ])->assertOk();

        $this->assertSame('Claims are processed within 14 working days.', $response->json('message.content'));
        $this->assertSame('answered', $response->json('message.response_status'));
    }

    public function test_gatekeeper_match_is_a_distinct_response_status_from_answered(): void
    {
        // docs/adr.md ADR-032 — the zero-cost gatekeeper layer 3 exact-match
        // short-circuit must not be stored as 'answered' (which ADR-029 #7's
        // chat-quota counting treats as a real, billable LLM turn).
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => null,
            'response_status' => 'in_progress',
        ]);

        $response = $this->actingAs($agent)->putJson("/api/messages/{$message->id}", [
            'content' => 'Claims are processed within 14 working days.',
            'response_status' => 'gatekeeper_match',
        ])->assertOk();

        $this->assertSame('gatekeeper_match', $response->json('message.response_status'));
        $this->assertNotSame('answered', $response->json('message.response_status'));
    }

    public function test_agent_cannot_update_a_message_in_another_agents_conversation(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($otherAgent)->putJson("/api/messages/{$message->id}", [
            'content' => 'tampering',
            'response_status' => 'answered',
        ])->assertForbidden();
    }

    public function test_agent_can_attach_sources_to_their_own_message(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);

        $response = $this->actingAs($agent)->postJson("/api/messages/{$message->id}/sources", [
            'sources' => [
                ['knowledge_version_id' => $version->id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.83],
            ],
        ])->assertCreated();

        $this->assertCount(1, $response->json('sources'));
        $this->assertSame($organization->id, $message->sources()->first()->organization_id);
    }

    public function test_agent_cannot_attach_sources_to_another_agents_message(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);

        $this->actingAs($otherAgent)->postJson("/api/messages/{$message->id}/sources", [
            'sources' => [
                ['knowledge_version_id' => $version->id, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'similarity_score' => 0.5],
            ],
        ])->assertForbidden();
    }
}
