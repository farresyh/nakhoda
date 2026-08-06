<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 1 (docs/adr.md ADR-026 #6) — leader-only CRUD, agent read-only
 * access to the same list (for the scenario-create dropdown).
 */
class RoleplayTrainingTypeManagementTest extends TestCase
{
    use RefreshDatabase;

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_organization_creation_seeds_defaults_agent_can_list_them(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)->getJson('/api/roleplay-training-types');

        $response->assertOk();
        $this->assertCount(6, $response->json('roleplay_training_types'));
    }

    public function test_leader_can_create_update_and_toggle_a_training_type(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $create = $this->actingAs($leader)->postJson('/api/leader/roleplay-training-types', [
            'name' => 'Cross-selling',
        ]);
        $create->assertCreated()->assertJsonPath('roleplay_training_type.status', 'active');
        $id = $create->json('roleplay_training_type.id');

        $this->actingAs($leader)->putJson("/api/leader/roleplay-training-types/{$id}", ['name' => 'Cross-selling (Renamed)'])
            ->assertOk()->assertJsonPath('roleplay_training_type.name', 'Cross-selling (Renamed)');

        $this->actingAs($leader)->postJson("/api/leader/roleplay-training-types/{$id}/deactivate")
            ->assertOk()->assertJsonPath('roleplay_training_type.status', 'inactive');

        $this->actingAs($leader)->postJson("/api/leader/roleplay-training-types/{$id}/activate")
            ->assertOk()->assertJsonPath('roleplay_training_type.status', 'active');
    }

    public function test_agent_cannot_create_a_training_type(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $this->actingAs($agent)->postJson('/api/leader/roleplay-training-types', ['name' => 'Nope'])
            ->assertForbidden();
    }

    public function test_organization_scope_filters_training_types_across_orgs(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $leaderA = $this->leader($orgA);

        $response = $this->actingAs($leaderA)->getJson('/api/roleplay-training-types');

        $orgIds = collect($response->json('roleplay_training_types'))->pluck('organization_id')->unique()->all();
        $this->assertSame([$orgA->id], $orgIds);
        $this->assertNotContains($orgB->id, $orgIds);
    }
}
