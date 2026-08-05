<?php

namespace Tests\Feature;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/unanswered-questions/{id} (docs/prd.md §8.10 UQ-12, docs/adr.md
 * ADR-024 #8) — the agent-facing counterpart to the leader's
 * /leader/unanswered-questions/{id}. Strict per-agent ownership, same bar
 * ConversationController already sets — not org-wide.
 */
class UnansweredQuestionAgentViewTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_an_agent_can_view_their_own_question(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $this->actingAs($agent)
            ->getJson("/api/unanswered-questions/{$question->id}")
            ->assertOk()
            ->assertJsonPath('unanswered_question.id', $question->id);
    }

    public function test_an_agent_cannot_view_another_agents_question(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $otherAgent = $this->agent($organization);
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $otherAgent->id]);

        $this->actingAs($agent)
            ->getJson("/api/unanswered-questions/{$question->id}")
            ->assertStatus(403);
    }

    public function test_a_resolved_via_publish_question_includes_the_knowledge_items_content(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $item = KnowledgeItem::factory()->create(['organization_id' => $organization->id, 'status' => 'published']);
        $version = KnowledgeVersion::factory()->create([
            'organization_id' => $organization->id,
            'knowledge_item_id' => $item->id,
            'approved_content' => 'Claims are settled within 14 working days.',
        ]);
        $item->update(['current_version_id' => $version->id]);
        $question = UnansweredQuestion::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'published_as_knowledge',
            'knowledge_item_id' => $item->id,
        ]);

        $response = $this->actingAs($agent)
            ->getJson("/api/unanswered-questions/{$question->id}")
            ->assertOk();

        $response->assertJsonPath(
            'unanswered_question.knowledge_item.current_version.approved_content',
            'Claims are settled within 14 working days.'
        );
    }

    public function test_a_leader_cannot_use_the_agent_facing_endpoint(): void
    {
        $organization = Organization::factory()->create();
        $leader = User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
        $question = UnansweredQuestion::factory()->create(['organization_id' => $organization->id, 'agent_id' => $this->agent($organization)->id]);

        $this->actingAs($leader)
            ->getJson("/api/unanswered-questions/{$question->id}")
            ->assertStatus(403);
    }
}
