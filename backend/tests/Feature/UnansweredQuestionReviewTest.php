<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Organization;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Leader-facing review endpoints (docs/prd.md §8.10 UQ-5/6/13, docs/adr.md
 * ADR-024 #6). resolve() (UQ-7..10) is a later slice, not this one.
 */
class UnansweredQuestionReviewTest extends TestCase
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

    public function test_an_agent_cannot_list_unanswered_questions(): void
    {
        $organization = Organization::factory()->create();
        $this->actingAs($this->agent($organization))
            ->getJson('/api/leader/unanswered-questions')
            ->assertStatus(403);
    }

    public function test_a_leader_can_list_unanswered_questions_for_their_organization(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        UnansweredQuestion::factory()->create(['organization_id' => $orgA->id, 'agent_id' => $this->agent($orgA)->id]);
        UnansweredQuestion::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $this->agent($orgB)->id]);

        $response = $this->actingAs($this->leader($orgA))
            ->getJson('/api/leader/unanswered-questions')
            ->assertOk();

        $this->assertCount(1, $response->json('unanswered_questions.data'));
    }

    public function test_merged_questions_are_excluded_from_the_default_list(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $target = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'merged_into_id' => $target->id,
        ]);

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/unanswered-questions')
            ->assertOk();

        $this->assertCount(1, $response->json('unanswered_questions.data'));
    }

    public function test_search_filters_by_question_text(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'question_text' => 'How long does a claim take?']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'question_text' => 'What is the minimum entry age?']);

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/unanswered-questions?search=claim')
            ->assertOk();

        $this->assertCount(1, $response->json('unanswered_questions.data'));
    }

    public function test_status_filters_the_list(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'pending_review']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'rejected']);

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/unanswered-questions?status=rejected')
            ->assertOk();

        $this->assertCount(1, $response->json('unanswered_questions.data'));
        $this->assertSame('rejected', $response->json('unanswered_questions.data.0.status'));
    }

    public function test_group_pending_filters_to_pending_review_and_in_review(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'pending_review']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'in_review']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'rejected']);

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/unanswered-questions?group=pending')
            ->assertOk();

        $this->assertCount(2, $response->json('unanswered_questions.data'));
    }

    public function test_counts_reflect_organization_totals_independent_of_the_current_filter(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'pending_review']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'in_review']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'resolved_without_knowledge']);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'rejected']);

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/unanswered-questions?search=nothing-matches')
            ->assertOk();

        $response->assertJsonPath('counts.total', 4);
        $response->assertJsonPath('counts.pending', 2);
        $response->assertJsonPath('counts.resolved', 1);
        $this->assertCount(0, $response->json('unanswered_questions.data'));
    }

    public function test_default_sort_surfaces_the_most_frequently_asked_first(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'question_text' => 'rare', 'similar_question_count' => 0]);
        UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'question_text' => 'popular', 'similar_question_count' => 5]);

        $response = $this->actingAs($this->leader($organization))
            ->getJson('/api/leader/unanswered-questions')
            ->assertOk();

        $this->assertSame('popular', $response->json('unanswered_questions.data.0.question_text'));
    }

    public function test_show_includes_the_related_conversation_transcript(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $conversation = Conversation::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        Message::factory()->create(['organization_id' => $organization->id, 'conversation_id' => $conversation->id, 'role' => 'agent', 'content' => 'How long does a claim take?']);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'conversation_id' => $conversation->id,
        ]);

        $response = $this->actingAs($this->leader($organization))
            ->getJson("/api/leader/unanswered-questions/{$question->id}")
            ->assertOk();

        $this->assertCount(1, $response->json('unanswered_question.conversation.messages'));
        $response->assertJsonPath('unanswered_question.conversation.messages.0.content', 'How long does a claim take?');
    }

    public function test_assigning_a_pending_question_flips_it_to_in_review(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $leaderA = $this->leader($organization);
        $leaderB = $this->leader($organization);
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'pending_review']);

        $this->actingAs($leaderA)
            ->putJson("/api/leader/unanswered-questions/{$question->id}/assign", ['assigned_to' => $leaderB->id])
            ->assertOk()
            ->assertJsonPath('unanswered_question.status', 'in_review')
            // The eager-loaded assignedTo() relation serializes under the
            // same 'assigned_to' key as the raw column (same collision
            // KnowledgeItemController::show()'s createdBy()/created_by
            // already has in this codebase) — it's the User object here,
            // not the bare FK int.
            ->assertJsonPath('unanswered_question.assigned_to.id', $leaderB->id);

        $this->assertDatabaseHas('knowledge_audit_logs', [
            'action' => 'assigned',
            'auditable_type' => (new UnansweredQuestion)->getMorphClass(),
            'auditable_id' => $question->id,
        ]);
    }

    public function test_assigned_to_must_be_a_leader_in_the_same_organization(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $orgA->id, 'agent_id' => $this->agent($orgA)->id]);
        $foreignLeader = $this->leader($orgB);

        $this->actingAs($this->leader($orgA))
            ->putJson("/api/leader/unanswered-questions/{$question->id}/assign", ['assigned_to' => $foreignLeader->id])
            ->assertStatus(422);
    }

    public function test_unassigning_does_not_change_status(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $leader = $this->leader($organization);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'in_review',
            'assigned_to' => $leader->id,
        ]);

        $this->actingAs($leader)
            ->putJson("/api/leader/unanswered-questions/{$question->id}/assign", ['assigned_to' => null])
            ->assertOk()
            ->assertJsonPath('unanswered_question.status', 'in_review')
            ->assertJsonPath('unanswered_question.assigned_to', null);
    }

    public function test_merging_a_pending_question_into_a_target_sets_merged_into_id(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $target = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $source = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'pending_review']);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$source->id}/merge-into/{$target->id}")
            ->assertOk();

        $this->assertSame($target->id, $source->fresh()->merged_into_id);
        // status is left as-is — merge is a marker, not a 7th status value.
        $this->assertSame('pending_review', $source->fresh()->status);
    }

    public function test_cannot_merge_a_question_into_itself(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/merge-into/{$question->id}")
            ->assertStatus(422);
    }

    public function test_cannot_merge_an_already_resolved_question(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $target = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $source = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'rejected']);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$source->id}/merge-into/{$target->id}")
            ->assertStatus(422);
    }

    public function test_cannot_merge_into_a_target_that_has_itself_been_merged(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $grandparent = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);
        $target = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'merged_into_id' => $grandparent->id]);
        $source = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'pending_review']);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$source->id}/merge-into/{$target->id}")
            ->assertStatus(422);
    }

    public function test_rejecting_a_pending_question_marks_it_rejected(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $this->agent($organization)->id,
            'status' => 'pending_review',
        ]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/reject")
            ->assertOk()
            ->assertJsonPath('unanswered_question.status', 'rejected');
    }

    public function test_cannot_reject_an_already_resolved_question(): void
    {
        $organization = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $this->agent($organization)->id,
            'status' => 'resolved_without_knowledge',
        ]);

        $this->actingAs($this->leader($organization))
            ->postJson("/api/leader/unanswered-questions/{$question->id}/reject")
            ->assertStatus(422);
    }

    public function test_a_leader_cannot_act_on_another_organizations_question(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $question = UnansweredQuestion::factory()->create(['organization_id' => $orgB->id, 'agent_id' => $this->agent($orgB)->id]);

        $this->actingAs($this->leader($orgA))
            ->getJson("/api/leader/unanswered-questions/{$question->id}")
            ->assertStatus(404);
    }
}
