<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\Organization;
use App\Models\UnansweredQuestion;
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
        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);

        // ADR-093 decision 6, phase 2 — the write-ahead row is still completed after
        // streaming finishes, but only through the versioned contract, so the answer
        // carries the source that justified it. The unversioned fill-in is rejected.
        $this->actingAs($agent)->putJson("/api/messages/{$message->id}", [
            'content' => 'Claims are processed within 14 working days.',
            'response_status' => 'answered',
        ])->assertStatus(409);

        $response = $this->actingAs($agent)->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1,
            'content' => 'Claims are processed within 14 working days.',
            'response_status' => 'answered',
            'sources' => [[
                'knowledge_version_id' => $version->id,
                'chunk_source_field' => 'approved_content',
                'chunk_index' => 0,
                'similarity_score' => 0.81,
            ]],
        ])->assertOk();

        $this->assertSame('Claims are processed within 14 working days.', $response->json('message.content'));
        $this->assertSame('answered', $response->json('message.response_status'));
        $this->assertSame(1, $message->fresh()->sources()->count());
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

        $version = KnowledgeVersion::factory()->create(['organization_id' => $organization->id]);
        $response = $this->actingAs($agent)->putJson("/api/messages/{$message->id}", [
            'completion_version' => 1,
            'sources' => [[
                'knowledge_version_id' => $version->id, 'chunk_source_field' => 'customer_response_example', 'chunk_index' => 0, 'similarity_score' => 1,
            ]],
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

    // docs/adr.md ADR-080 #2 — disambiguation is a real response_status,
    // distinct from insufficient/answered, and carries the candidate
    // chunk options for the frontend to render as buttons.
    public function test_agent_can_fill_in_a_disambiguation_message_with_options(): void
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

        $options = [
            ['id' => 501, 'knowledge_version_id' => 10, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'label' => 'Minimum entry age for this product'],
            ['id' => 502, 'knowledge_version_id' => 11, 'chunk_source_field' => 'approved_content', 'chunk_index' => 0, 'label' => 'Medical underwriting requirements'],
        ];

        $response = $this->actingAs($agent)->putJson("/api/messages/{$message->id}", [
            'content' => "I couldn't find an exact match. Here's what's closest — which one did you mean?",
            'response_status' => 'disambiguation',
            'disambiguation_options' => $options,
        ])->assertOk();

        $this->assertSame('disambiguation', $response->json('message.response_status'));
        $this->assertCount(2, $response->json('message.disambiguation_options'));
        $this->assertSame('Minimum entry age for this product', $response->json('message.disambiguation_options.0.label'));
    }

    // docs/adr.md ADR-080 #3/#4 — the agent's pick.
    public function test_agent_can_record_which_disambiguation_option_they_selected(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $disambiguationMessage = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'response_status' => 'disambiguation',
        ]);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'message_id' => $disambiguationMessage->id,
            'agent_id' => $agent->id,
        ]);

        $this->actingAs($agent)
            ->postJson("/api/messages/{$disambiguationMessage->id}/agent-selected-chunk", [
                'chunk_label' => 'Minimum entry age for this product',
            ])
            ->assertOk()
            ->assertJson(['updated' => true]);

        $question->refresh();
        $this->assertSame('Minimum entry age for this product', $question->agent_selected_chunk_label);
        $this->assertNotNull($question->agent_selected_at);
    }

    public function test_recording_agent_selection_is_a_no_op_when_no_matching_unanswered_question_exists(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($agent)
            ->postJson("/api/messages/{$message->id}/agent-selected-chunk", ['chunk_label' => 'Something'])
            ->assertOk()
            ->assertJson(['updated' => false]);
    }

    // docs/adr.md ADR-082 #1/#3 — conversation-memory history: only
    // response_status='answered' pairs come back, oldest-first, windowed.
    public function test_history_returns_only_answered_pairs_oldest_first_within_the_window(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        // Turn 1 — answered.
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => 'Q1']);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'A1', 'response_status' => 'answered']);

        // Turn 2 — insufficient, must be excluded even though it's role=assistant.
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => 'Q2']);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => null, 'response_status' => 'insufficient']);

        // Turn 3 — answered.
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => 'Q3']);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'A3', 'response_status' => 'answered']);

        $response = $this->actingAs($agent)->getJson("/api/conversations/{$conversation->id}/messages/history?limit=3")->assertOk();

        $pairs = $response->json('pairs');
        $this->assertCount(2, $pairs);
        $this->assertSame(['question' => 'Q1', 'answer' => 'A1'], $pairs[0]);
        $this->assertSame(['question' => 'Q3', 'answer' => 'A3'], $pairs[1]);
    }

    public function test_history_respects_the_limit_and_keeps_only_the_most_recent_pairs(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        foreach (['Q1' => 'A1', 'Q2' => 'A2', 'Q3' => 'A3'] as $question => $answer) {
            Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => $question]);
            Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => $answer, 'response_status' => 'answered']);
        }

        $response = $this->actingAs($agent)->getJson("/api/conversations/{$conversation->id}/messages/history?limit=1")->assertOk();

        $pairs = $response->json('pairs');
        $this->assertCount(1, $pairs);
        $this->assertSame(['question' => 'Q3', 'answer' => 'A3'], $pairs[0]);
    }

    public function test_agent_cannot_read_history_of_another_agents_conversation(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);

        $this->actingAs($otherAgent)->getJson("/api/conversations/{$conversation->id}/messages/history")->assertForbidden();
    }

    public function test_agent_cannot_record_a_selection_on_another_agents_message(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);

        $this->actingAs($otherAgent)
            ->postJson("/api/messages/{$message->id}/agent-selected-chunk", ['chunk_label' => 'Something'])
            ->assertForbidden();
    }
}
