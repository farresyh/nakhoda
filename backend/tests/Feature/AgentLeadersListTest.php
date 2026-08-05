<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/leader/leaders (docs/prd.md §8.10 UQ-5) — the assign dropdown's
 * data source, added alongside Phase 5's review UI.
 */
class AgentLeadersListTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_leader_role_users_in_the_same_organization_are_returned(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leader = User::factory()->create(['organization_id' => $orgA->id, 'role' => 'leader', 'status' => 'active']);
        User::factory()->create(['organization_id' => $orgA->id, 'role' => 'agent', 'status' => 'active']);
        User::factory()->create(['organization_id' => $orgB->id, 'role' => 'leader', 'status' => 'active']);

        $response = $this->actingAs($leader)
            ->getJson('/api/leader/leaders')
            ->assertOk();

        $names = collect($response->json('leaders'))->pluck('id');
        $this->assertSame([$leader->id], $names->all());
    }

    public function test_an_agent_cannot_list_leaders(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $this->actingAs($agent)
            ->getJson('/api/leader/leaders')
            ->assertStatus(403);
    }
}
