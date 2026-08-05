<?php

namespace Tests\Feature;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CONV-4/5/6 (docs/prd.md §8.4, docs/adr.md ADR-023 #9) — one feedback row
 * per message (upsert), the 'incorrect' row IS the leader review item.
 */
class MessageFeedbackTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function assistantMessage(Organization $organization, Conversation $conversation): Message
    {
        return Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'Claims take 14 working days.',
            'response_status' => 'answered',
        ]);
    }

    public function test_agent_can_mark_an_answer_helpful(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = $this->assistantMessage($organization, $conversation);

        $response = $this->actingAs($agent)->postJson("/api/messages/{$message->id}/feedback", [
            'feedback_type' => 'helpful',
        ])->assertCreated();

        $this->assertSame('helpful', $response->json('feedback.feedback_type'));
    }

    public function test_agent_can_report_an_answer_incorrect_with_a_reason(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = $this->assistantMessage($organization, $conversation);

        $response = $this->actingAs($agent)->postJson("/api/messages/{$message->id}/feedback", [
            'feedback_type' => 'incorrect',
            'reason' => 'The turnaround time is actually 7 days, not 14.',
        ])->assertCreated();

        $this->assertSame('incorrect', $response->json('feedback.feedback_type'));
        $this->assertSame('The turnaround time is actually 7 days, not 14.', $response->json('feedback.reason'));
    }

    public function test_an_incorrect_report_defaults_to_pending_review_and_is_the_leader_review_item(): void
    {
        // CONV-6/DASH-5 — no separate table, this row IS the review item.
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = $this->assistantMessage($organization, $conversation);

        $this->actingAs($agent)->postJson("/api/messages/{$message->id}/feedback", [
            'feedback_type' => 'incorrect',
        ])->assertCreated();

        $this->assertDatabaseHas('answer_feedback', [
            'message_id' => $message->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);
    }

    public function test_submitting_feedback_twice_updates_the_same_row_instead_of_creating_a_second(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = $this->assistantMessage($organization, $conversation);

        $this->actingAs($agent)->postJson("/api/messages/{$message->id}/feedback", ['feedback_type' => 'helpful'])->assertCreated();
        $this->actingAs($agent)->postJson("/api/messages/{$message->id}/feedback", ['feedback_type' => 'not_helpful'])->assertCreated();

        $this->assertCount(1, AnswerFeedback::where('message_id', $message->id)->get());
        $this->assertSame('not_helpful', AnswerFeedback::where('message_id', $message->id)->first()->feedback_type);
    }

    public function test_cannot_give_feedback_on_an_agents_own_question(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create([
            'organization_id' => $organization->id,
            'conversation_id' => $conversation->id,
            'role' => 'agent',
            'content' => 'How long does a claim take?',
        ]);

        $this->actingAs($agent)->postJson("/api/messages/{$message->id}/feedback", ['feedback_type' => 'helpful'])
            ->assertStatus(422);
    }

    public function test_agent_cannot_give_feedback_on_another_agents_message(): void
    {
        $organization = Organization::factory()->create();
        $ownerAgent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $ownerAgent->id]);
        $message = $this->assistantMessage($organization, $conversation);

        $this->actingAs($otherAgent)->postJson("/api/messages/{$message->id}/feedback", ['feedback_type' => 'helpful'])
            ->assertForbidden();
    }
}
