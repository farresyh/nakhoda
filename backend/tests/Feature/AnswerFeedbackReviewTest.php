<?php

namespace Tests\Feature;

use App\Models\AnswerFeedback;
use App\Models\Conversation;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DASH-5/CONV-6 (docs/prd.md §8.1/§8.4, docs/adr.md ADR-028 #4..9).
 */
class AnswerFeedbackReviewTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_an_agent_cannot_list_answer_feedback(): void
    {
        $org = Organization::factory()->create();
        $agent = $this->agent($org);

        $this->actingAs($agent)->getJson('/api/leader/answer-feedback')->assertForbidden();
    }

    public function test_index_only_returns_incorrect_feedback_scoped_to_the_leaders_organization(): void
    {
        $org = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);
        $otherOrgAgent = $this->agent($otherOrg);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $org->id, 'conversation_id' => $conversation->id]);

        AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);
        AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'helpful',
        ]);

        $otherConversation = Conversation::factory()->create(['organization_id' => $otherOrg->id, 'agent_id' => $otherOrgAgent->id]);
        $otherMessage = Message::factory()->create(['organization_id' => $otherOrg->id, 'conversation_id' => $otherConversation->id]);
        AnswerFeedback::factory()->create([
            'organization_id' => $otherOrg->id,
            'message_id' => $otherMessage->id,
            'agent_id' => $otherOrgAgent->id,
            'feedback_type' => 'incorrect',
        ]);

        $response = $this->actingAs($leader)->getJson('/api/leader/answer-feedback');

        $response->assertOk();
        $response->assertJsonCount(1, 'answer_feedback.data');
        $response->assertJson(['counts' => ['total' => 1, 'pending' => 1, 'reviewed' => 0]]);
    }

    public function test_show_returns_the_full_conversation_thread_and_cited_knowledge(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $firstMessage = Message::factory()->create([
            'organization_id' => $org->id,
            'conversation_id' => $conversation->id,
            'role' => 'agent',
            'content' => 'What is the waiting period?',
        ]);
        $answerMessage = Message::factory()->create([
            'organization_id' => $org->id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => 'The waiting period is 90 days.',
        ]);

        $knowledgeItem = KnowledgeItem::factory()->create(['organization_id' => $org->id, 'title' => 'Waiting Period Policy']);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $org->id,
            'knowledge_item_id' => $knowledgeItem->id,
        ]);
        MessageSource::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $answerMessage->id,
            'knowledge_version_id' => $version->id,
        ]);

        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $answerMessage->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'reason' => 'The waiting period is actually 60 days.',
        ]);

        $response = $this->actingAs($leader)->getJson("/api/leader/answer-feedback/{$feedback->id}");

        $response->assertOk();
        $response->assertJsonCount(2, 'answer_feedback.message.conversation.messages');
        $response->assertJsonPath('answer_feedback.message.conversation.messages.0.content', 'What is the waiting period?');
        $response->assertJsonPath(
            'answer_feedback.message.sources.0.knowledge_version.knowledge_item.title',
            'Waiting Period Policy'
        );
    }

    public function test_show_gracefully_handles_a_message_with_no_sources(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $org->id, 'conversation_id' => $conversation->id]);
        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
        ]);

        $response = $this->actingAs($leader)->getJson("/api/leader/answer-feedback/{$feedback->id}");

        $response->assertOk();
        $response->assertJsonCount(0, 'answer_feedback.message.sources');
    }

    public function test_a_leader_cannot_view_another_organizations_feedback_report(): void
    {
        $org = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($otherOrg);

        $conversation = Conversation::factory()->create(['organization_id' => $otherOrg->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $otherOrg->id, 'conversation_id' => $conversation->id]);
        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $otherOrg->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
        ]);

        $this->actingAs($leader)->getJson("/api/leader/answer-feedback/{$feedback->id}")->assertNotFound();
    }

    public function test_a_helpful_or_not_helpful_report_is_not_reachable_as_a_review_item(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $org->id, 'conversation_id' => $conversation->id]);
        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'helpful',
        ]);

        $this->actingAs($leader)->getJson("/api/leader/answer-feedback/{$feedback->id}")->assertNotFound();
    }

    public function test_mark_reviewed_stamps_reviewer_and_timestamp(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $org->id, 'conversation_id' => $conversation->id]);
        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);

        $response = $this->actingAs($leader)->putJson("/api/leader/answer-feedback/{$feedback->id}");

        $response->assertOk();
        $response->assertJsonPath('answer_feedback.review_status', 'reviewed');
        $response->assertJsonPath('answer_feedback.reviewed_by.id', $leader->id);
        $this->assertNotNull($feedback->fresh()->reviewed_at);
    }

    public function test_mark_reviewed_accepts_an_optional_internal_note(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $org->id, 'conversation_id' => $conversation->id]);
        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);

        $response = $this->actingAs($leader)->putJson("/api/leader/answer-feedback/{$feedback->id}", [
            'internal_note' => 'Knowledge item #42 needs updating — confirmed with product team.',
        ]);

        $response->assertOk();
        $response->assertJsonPath('answer_feedback.review_status', 'reviewed');
        $this->assertSame(
            'Knowledge item #42 needs updating — confirmed with product team.',
            $feedback->fresh()->internal_note
        );
    }

    public function test_mark_reviewed_without_a_note_leaves_it_null(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $agent = $this->agent($org);

        $conversation = Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $message = Message::factory()->create(['organization_id' => $org->id, 'conversation_id' => $conversation->id]);
        $feedback = AnswerFeedback::factory()->create([
            'organization_id' => $org->id,
            'message_id' => $message->id,
            'agent_id' => $agent->id,
            'feedback_type' => 'incorrect',
            'review_status' => 'pending',
        ]);

        $this->actingAs($leader)->putJson("/api/leader/answer-feedback/{$feedback->id}")->assertOk();

        $this->assertNull($feedback->fresh()->internal_note);
    }
}
