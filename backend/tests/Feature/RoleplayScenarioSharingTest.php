<?php

namespace Tests\Feature;

use App\Models\KnowledgeSharingGroup;
use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-044 #14 — build order #4 (last), extending ADR-030's
 * cross-org sharing pattern to roleplay_scenarios. Bundled under the same
 * knowledge_sharing_group_id (ADR-044 #5), not a separate toggle.
 *
 * The gap flagged since build order #1: VisibleAcrossSharingGroup's default
 * status-only check would leak an agent's PRIVATE scenario (created_by set)
 * to a sibling org if status happened to be active — this suite exists
 * specifically to prove that never happens, alongside the normal
 * shared/active-only cross-org visibility.
 */
class RoleplayScenarioSharingTest extends TestCase
{
    use RefreshDatabase;

    private function groupedOrgs(): array
    {
        $group = KnowledgeSharingGroup::factory()->create();
        $orgA = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        $orgB = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);

        return [$orgA, $orgB];
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_leader_sees_sibling_orgs_shared_active_scenario(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $leaderA = $this->leader($orgA);

        $shared = RoleplayScenario::factory()->create([
            'organization_id' => $orgB->id, 'created_by' => null, 'status' => 'active', 'title' => 'Shared From B',
        ]);

        $response = $this->actingAs($leaderA)->getJson('/api/roleplay-scenarios');

        $response->assertOk();
        $this->assertContains($shared->id, $response->json('roleplay_scenarios.*.id'));
    }

    public function test_sibling_orgs_private_agent_scenario_never_leaks_even_if_active(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $leaderA = $this->leader($orgA);
        $agentB = $this->agent($orgB);

        $private = RoleplayScenario::factory()->create([
            'organization_id' => $orgB->id, 'created_by' => $agentB->id, 'status' => 'active', 'title' => "B Agent's Private",
        ]);

        $response = $this->actingAs($leaderA)->getJson('/api/roleplay-scenarios');

        $response->assertOk();
        $this->assertNotContains($private->id, $response->json('roleplay_scenarios.*.id'));
    }

    public function test_sibling_orgs_inactive_scenario_is_not_shared(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $leaderA = $this->leader($orgA);

        $inactive = RoleplayScenario::factory()->create([
            'organization_id' => $orgB->id, 'created_by' => null, 'status' => 'inactive', 'title' => 'Inactive In B',
        ]);

        $response = $this->actingAs($leaderA)->getJson('/api/roleplay-scenarios');

        $this->assertNotContains($inactive->id, $response->json('roleplay_scenarios.*.id'));
    }

    public function test_agent_in_sibling_org_also_sees_shared_scenario_alongside_own_private(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $agentA = $this->agent($orgA);

        $shared = RoleplayScenario::factory()->create([
            'organization_id' => $orgB->id, 'created_by' => null, 'status' => 'active', 'title' => 'Shared From B',
        ]);
        $ownPrivate = RoleplayScenario::factory()->create([
            'organization_id' => $orgA->id, 'created_by' => $agentA->id, 'status' => 'active', 'title' => "A's Own Private",
        ]);

        $response = $this->actingAs($agentA)->getJson('/api/roleplay-scenarios');

        $ids = $response->json('roleplay_scenarios.*.id');
        $this->assertContains($shared->id, $ids);
        $this->assertContains($ownPrivate->id, $ids);
    }

    public function test_ungrouped_organization_sees_no_cross_org_scenarios(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);

        RoleplayScenario::factory()->create([
            'organization_id' => $orgB->id, 'created_by' => null, 'status' => 'active',
        ]);

        $response = $this->actingAs($leaderA)->getJson('/api/roleplay-scenarios');

        $this->assertCount(0, $response->json('roleplay_scenarios'));
    }

    public function test_non_owning_org_cannot_edit_a_shared_scenario(): void
    {
        [$orgA, $orgB] = $this->groupedOrgs();
        $leaderA = $this->leader($orgA);

        $shared = RoleplayScenario::factory()->create([
            'organization_id' => $orgB->id, 'created_by' => null, 'status' => 'active',
        ]);

        // Route-model binding still resolves through the default
        // OrganizationScope (own-org only) — visibleToOrganization() is
        // only ever applied explicitly in index(), never globally
        // (ADR-030 #9's same untouched-global-scope guarantee).
        $response = $this->actingAs($leaderA)->putJson("/api/roleplay-scenarios/{$shared->id}", [
            'title' => 'Hijacked Title',
        ]);

        $response->assertNotFound();
    }
}
