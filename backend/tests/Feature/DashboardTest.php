<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeCategory;
use App\Models\KnowledgeItem;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\RoleplaySession;
use App\Models\UnansweredQuestion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7 (docs/prd.md DASH-1..4/HOME-3..6, docs/adr.md ADR-028).
 */
class DashboardTest extends TestCase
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

    public function test_an_agent_cannot_view_the_leader_dashboard(): void
    {
        $org = Organization::factory()->create();
        $agent = $this->agent($org);

        $this->actingAs($agent)->getJson('/api/leader/dashboard')->assertForbidden();
    }

    public function test_leader_dashboard_counts_are_scoped_to_the_leaders_own_organization(): void
    {
        $org = Organization::factory()->create();
        $otherOrg = Organization::factory()->create();
        $leader = $this->leader($org);

        $activeAgent = User::factory()->create(['organization_id' => $org->id, 'role' => 'agent', 'status' => 'active']);
        User::factory()->create(['organization_id' => $org->id, 'role' => 'agent', 'status' => 'inactive']);
        $otherOrgAgent = User::factory()->create(['organization_id' => $otherOrg->id, 'role' => 'agent', 'status' => 'active']);

        KnowledgeItem::factory()->create(['organization_id' => $org->id, 'status' => 'published']);
        KnowledgeItem::factory()->create(['organization_id' => $org->id, 'status' => 'draft']);
        KnowledgeItem::factory()->create(['organization_id' => $otherOrg->id, 'status' => 'published']);

        UnansweredQuestion::factory()->create(['organization_id' => $org->id, 'status' => 'pending_review']);
        UnansweredQuestion::factory()->create(['organization_id' => $org->id, 'status' => 'resolved_without_knowledge']);
        UnansweredQuestion::factory()->create(['organization_id' => $otherOrg->id, 'status' => 'pending_review']);

        Conversation::factory()->create(['organization_id' => $org->id]);
        Conversation::factory()->create(['organization_id' => $otherOrg->id]);

        // Explicit agent_id, reusing the agents already created above —
        // RoleplaySessionFactory's default closure otherwise creates a
        // brand-new active agent per call (see its own docblock), which
        // would silently inflate active_agents above.
        RoleplaySession::factory()->create(['organization_id' => $org->id, 'agent_id' => $activeAgent->id, 'status' => 'ended']);
        RoleplaySession::factory()->create(['organization_id' => $org->id, 'agent_id' => $activeAgent->id, 'status' => 'active']);
        RoleplaySession::factory()->create(['organization_id' => $otherOrg->id, 'agent_id' => $otherOrgAgent->id, 'status' => 'ended']);

        $response = $this->actingAs($leader)->getJson('/api/leader/dashboard');

        $response->assertOk();
        $response->assertJson([
            'counts' => [
                'active_agents' => 1,
                'published_knowledge' => 1,
                'draft_knowledge' => 1,
                'pending_unanswered_questions' => 1,
                'total_conversations' => 1,
                'completed_roleplay_sessions' => 1,
            ],
        ]);
    }

    public function test_leader_dashboard_recent_items_and_category_breakdown(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->leader($org);
        $category = KnowledgeCategory::factory()->create(['organization_id' => $org->id, 'name' => 'Claims']);

        UnansweredQuestion::factory()->count(2)->create([
            'organization_id' => $org->id,
            'status' => 'pending_review',
            'category_id' => $category->id,
        ]);
        KnowledgeItem::factory()->create(['organization_id' => $org->id, 'status' => 'published']);

        $response = $this->actingAs($leader)->getJson('/api/leader/dashboard');

        $response->assertOk();
        $response->assertJsonCount(2, 'recent_unanswered_questions');
        $response->assertJsonCount(1, 'recent_knowledge_items');
        $response->assertJsonCount(14, 'conversations_per_day');
        $response->assertJson([
            'category_breakdown' => [
                ['category_id' => $category->id, 'category_name' => 'Claims', 'count' => 2],
            ],
        ]);
    }

    public function test_agent_dashboard_is_scoped_to_the_calling_agent_only(): void
    {
        $org = Organization::factory()->create();
        $agent = $this->agent($org);
        $otherAgent = $this->agent($org);

        Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        Conversation::factory()->create(['organization_id' => $org->id, 'agent_id' => $otherAgent->id]);

        UnansweredQuestion::factory()->create([
            'organization_id' => $org->id,
            'agent_id' => $agent->id,
            'status' => 'pending_review',
        ]);
        UnansweredQuestion::factory()->create([
            'organization_id' => $org->id,
            'agent_id' => $otherAgent->id,
            'status' => 'pending_review',
        ]);

        Notification::factory()->create(['organization_id' => $org->id, 'user_id' => $agent->id, 'read_at' => null]);
        Notification::factory()->create(['organization_id' => $org->id, 'user_id' => $agent->id, 'read_at' => now()]);
        Notification::factory()->create(['organization_id' => $org->id, 'user_id' => $otherAgent->id, 'read_at' => null]);

        $response = $this->actingAs($agent)->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJsonCount(1, 'recent_conversations');
        $response->assertJson([
            'pending_questions_count' => 1,
            'unread_notifications_count' => 1,
        ]);
    }

    public function test_agent_dashboard_quick_start_prompts_default_to_null_when_not_customized(): void
    {
        $org = Organization::factory()->create();
        $agent = $this->agent($org);

        $response = $this->actingAs($agent)->getJson('/api/dashboard');

        $response->assertOk();
        $response->assertJson(['quick_start_prompts' => null]);
    }
}
