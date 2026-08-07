<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 3 (docs/adr.md ADR-029 #11, ADR-032 #5) — agent_limit is a hard
 * block (422), counted against active agents only (deactivating one frees
 * its slot).
 */
class AgentCountCapTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_creating_an_agent_is_blocked_once_the_active_agent_limit_is_reached(): void
    {
        $organization = Organization::factory()->create(['agent_limit' => 1]);
        $leader = $this->leader($organization);
        User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($leader)->postJson('/api/leader/agents', [
            'name' => 'One Too Many',
            'email' => 'one-too-many@example.com',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('users', ['email' => 'one-too-many@example.com']);
    }

    public function test_creating_an_agent_succeeds_below_the_limit(): void
    {
        $organization = Organization::factory()->create(['agent_limit' => 2]);
        $leader = $this->leader($organization);
        User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $response = $this->actingAs($leader)->postJson('/api/leader/agents', [
            'name' => 'Room To Grow',
            'email' => 'room-to-grow@example.com',
        ]);

        $response->assertCreated();
    }

    public function test_deactivating_an_agent_frees_a_slot_for_a_new_one(): void
    {
        $organization = Organization::factory()->create(['agent_limit' => 1]);
        $leader = $this->leader($organization);
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);

        $this->actingAs($leader)->postJson("/api/leader/agents/{$agent->id}/deactivate")->assertOk();

        $response = $this->actingAs($leader)->postJson('/api/leader/agents', [
            'name' => 'Replacement Agent',
            'email' => 'replacement-agent@example.com',
        ]);

        $response->assertCreated();
    }

    public function test_inactive_agents_do_not_count_toward_the_limit(): void
    {
        $organization = Organization::factory()->create(['agent_limit' => 1]);
        $leader = $this->leader($organization);
        User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'inactive']);

        $response = $this->actingAs($leader)->postJson('/api/leader/agents', [
            'name' => 'Still Room',
            'email' => 'still-room@example.com',
        ]);

        $response->assertCreated();
    }
}
