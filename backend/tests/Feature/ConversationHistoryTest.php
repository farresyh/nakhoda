<?php

namespace Tests\Feature;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CONV-2/3/7 (docs/prd.md §8.4, docs/adr.md ADR-023 #13 slice 5). Ownership
 * (own conversations only, not just org-scoped) exercised the same way as
 * ConversationAndMessageTest (slice 4's write path).
 */
class ConversationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_agent_only_sees_their_own_conversations(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $otherAgent->id]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $this->assertCount(1, $response->json('conversations.data'));
    }

    public function test_resolved_question_is_null_when_none_exists(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $this->assertNull($response->json('conversations.data.0.resolved_question'));
    }

    public function test_resolved_question_is_null_while_still_pending(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'conversation_id' => $conversation->id,
            'status' => 'pending_review',
        ]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $this->assertNull($response->json('conversations.data.0.resolved_question'));
    }

    public function test_resolved_question_badge_shows_once_resolved(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'conversation_id' => $conversation->id,
            'status' => 'resolved_without_knowledge',
            'resolved_at' => now(),
        ]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $response->assertJsonPath('conversations.data.0.resolved_question.id', $question->id);
        $response->assertJsonPath('conversations.data.0.resolved_question.status', 'resolved_without_knowledge');
    }

    public function test_most_recently_resolved_question_wins_when_several_exist(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'conversation_id' => $conversation->id,
            'status' => 'resolved_without_knowledge',
            'resolved_at' => now()->subHour(),
        ]);
        $newer = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'conversation_id' => $conversation->id,
            'status' => 'published_as_knowledge',
            'resolved_at' => now(),
        ]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $response->assertJsonPath('conversations.data.0.resolved_question.id', $newer->id);
    }

    public function test_search_filters_conversations_by_title(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'title' => 'Claims process question']);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'title' => 'Premium calculation']);

        $response = $this->actingAs($agent)->getJson('/api/conversations?search=claims')->assertOk();

        $this->assertCount(1, $response->json('conversations.data'));
        $this->assertSame('Claims process question', $response->json('conversations.data.0.title'));
    }

    public function test_agent_can_open_their_own_conversation_with_messages_in_order(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => 'first']);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'assistant', 'content' => 'second']);

        $response = $this->actingAs($agent)->getJson("/api/conversations/{$conversation->id}")->assertOk();

        $this->assertSame('first', $response->json('conversation.messages.0.content'));
        $this->assertSame('second', $response->json('conversation.messages.1.content'));
    }

    public function test_agent_cannot_open_another_agents_conversation(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);

        $this->actingAs($otherAgent)->getJson("/api/conversations/{$conversation->id}")->assertForbidden();
    }

    public function test_agent_can_rename_their_own_conversation(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'title' => 'Old title']);

        $response = $this->actingAs($agent)->putJson("/api/conversations/{$conversation->id}", ['title' => 'New title'])->assertOk();

        $this->assertSame('New title', $response->json('conversation.title'));
    }

    public function test_agent_cannot_rename_another_agents_conversation(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);

        $this->actingAs($otherAgent)->putJson("/api/conversations/{$conversation->id}", ['title' => 'Hijacked'])->assertForbidden();
    }

    public function test_agent_can_delete_their_own_conversation(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $this->actingAs($agent)->deleteJson("/api/conversations/{$conversation->id}")->assertNoContent();

        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
    }

    public function test_agent_cannot_delete_another_agents_conversation(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);

        $this->actingAs($otherAgent)->deleteJson("/api/conversations/{$conversation->id}")->assertForbidden();
    }

    public function test_a_conversation_with_no_feedback_has_a_null_review_state(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $this->assertNull($response->json('conversations.data.0.review_state'));
    }

    public function test_a_conversation_with_a_pending_incorrect_report_shows_pending_review_state(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);
        AnswerFeedback::factory()->create([
            'organization_id' => $organization->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $this->assertSame('pending', $response->json('conversations.data.0.review_state'));
    }

    public function test_a_conversation_with_only_reviewed_feedback_shows_reviewed_state(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id]);
        AnswerFeedback::factory()->create([
            'organization_id' => $organization->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'reviewed',
        ]);

        $response = $this->actingAs($agent)->getJson('/api/conversations')->assertOk();

        $this->assertSame('reviewed', $response->json('conversations.data.0.review_state'));
    }
}
