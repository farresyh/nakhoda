<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplayTrainingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 1 (docs/adr.md ADR-017, ADR-026 #7) — ownership-hybrid CRUD: a
 * leader's store() creates a shared scenario, an agent's store() creates a
 * private one; edit/activate/deactivate are gated by created_by, not role
 * alone.
 */
class RoleplayScenarioManagementTest extends TestCase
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

    private function payload(RoleplayTrainingType $trainingType): array
    {
        return [
            'training_type_id' => $trainingType->id,
            'product_id' => null,
            'title' => 'Skeptical renewal customer',
            'customer_personality' => 'skeptical',
            'difficulty' => 'medium',
            'situation_brief' => 'Customer is comparing renewal price against a competitor.',
        ];
    }

    public function test_leader_store_creates_a_shared_scenario(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $trainingType = RoleplayTrainingType::factory()->create(['organization_id' => $organization->id]);

        $response = $this->actingAs($leader)->postJson('/api/roleplay-scenarios', $this->payload($trainingType));

        $response->assertCreated();
        $this->assertNull($response->json('roleplay_scenario.created_by'));
    }

    public function test_agent_store_creates_a_private_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $trainingType = RoleplayTrainingType::factory()->create(['organization_id' => $organization->id]);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-scenarios', $this->payload($trainingType));

        $response->assertCreated();
        $this->assertSame($agent->id, $response->json('roleplay_scenario.created_by'));
    }

    public function test_agent_index_sees_shared_and_own_but_not_another_agents_private(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);

        $shared = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'title' => 'Shared']);
        $ownA = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentA->id, 'title' => 'Own A']);
        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentB->id, 'title' => 'Own B']);

        $response = $this->actingAs($agentA)->getJson('/api/roleplay-scenarios');

        $titles = collect($response->json('roleplay_scenarios'))->pluck('title')->all();
        $this->assertContains('Shared', $titles);
        $this->assertContains('Own A', $titles);
        $this->assertNotContains('Own B', $titles);
    }

    public function test_leader_index_sees_every_scenario_including_private_ones(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $agent = $this->agent($organization);

        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null]);
        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agent->id]);

        $response = $this->actingAs($leader)->getJson('/api/roleplay-scenarios');

        $this->assertCount(2, $response->json('roleplay_scenarios'));
    }

    public function test_agent_cannot_edit_a_shared_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $shared = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null]);

        $this->actingAs($agent)->putJson("/api/roleplay-scenarios/{$shared->id}", ['title' => 'Hacked'])
            ->assertForbidden();
    }

    public function test_agent_cannot_edit_another_agents_private_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $ownB = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentB->id]);

        $this->actingAs($agentA)->putJson("/api/roleplay-scenarios/{$ownB->id}", ['title' => 'Hacked'])
            ->assertForbidden();
    }

    public function test_leader_cannot_edit_an_agents_private_scenario(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $agent = $this->agent($organization);
        $own = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agent->id]);

        $this->actingAs($leader)->putJson("/api/roleplay-scenarios/{$own->id}", ['title' => 'Hacked'])
            ->assertForbidden();
    }

    public function test_agent_can_edit_and_deactivate_their_own_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $own = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agent->id]);

        $this->actingAs($agent)->putJson("/api/roleplay-scenarios/{$own->id}", ['title' => 'Updated'])
            ->assertOk()->assertJsonPath('roleplay_scenario.title', 'Updated');

        $this->actingAs($agent)->postJson("/api/roleplay-scenarios/{$own->id}/deactivate")
            ->assertOk()->assertJsonPath('roleplay_scenario.status', 'inactive');
    }

    public function test_leader_can_edit_and_deactivate_a_shared_scenario(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $shared = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null]);

        $this->actingAs($leader)->putJson("/api/roleplay-scenarios/{$shared->id}", ['title' => 'Updated'])
            ->assertOk();

        $this->actingAs($leader)->postJson("/api/roleplay-scenarios/{$shared->id}/deactivate")
            ->assertOk()->assertJsonPath('roleplay_scenario.status', 'inactive');
    }

    public function test_scenario_from_another_organization_404s(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();
        $agentA = $this->agent($orgA);
        $scenarioB = RoleplayScenario::factory()->create(['organization_id' => $orgB->id]);

        $this->actingAs($agentA)->putJson("/api/roleplay-scenarios/{$scenarioB->id}", ['title' => 'Nope'])
            ->assertNotFound();
    }

    public function test_leader_can_create_a_scenario_without_a_training_type(): void
    {
        // ADR-039 #7 — training type is optional; blank = uncategorized.
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->postJson('/api/roleplay-scenarios', [
            'training_type_id' => null,
            'product_id' => null,
            'title' => 'Uncategorized cold approach',
            'customer_personality' => 'hesitant',
            'difficulty' => 'medium',
            'situation_brief' => 'A teacher hesitating to discuss finances.',
        ]);

        $response->assertCreated();
        $this->assertNull($response->json('roleplay_scenario.training_type_id'));
    }
}
