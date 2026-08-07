<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\RoleplayTrainingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-034, build order) — the three new
 * evaluation_method columns and the resolution order store()/restart() must
 * follow: scenario's own override wins, else the training type's default,
 * else null (no methodology instruction injected at all).
 */
class RoleplayEvaluationMethodTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_all_three_columns_default_null(): void
    {
        $organization = Organization::factory()->create();
        $trainingType = RoleplayTrainingType::where('organization_id', $organization->id)->first();
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null]);
        $session = RoleplaySession::factory()->create(['organization_id' => $organization->id]);

        $this->assertNull($trainingType->fresh()->evaluation_method);
        $this->assertNull($scenario->fresh()->evaluation_method);
        $this->assertNull($session->fresh()->evaluation_method);
    }

    public function test_all_three_columns_are_mass_assignable(): void
    {
        $organization = Organization::factory()->create();
        $trainingType = RoleplayTrainingType::where('organization_id', $organization->id)->first();
        $trainingType->update(['evaluation_method' => 'Default method text.']);
        $this->assertSame('Default method text.', $trainingType->fresh()->evaluation_method);

        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'evaluation_method' => 'Override method text.']);
        $this->assertSame('Override method text.', $scenario->fresh()->evaluation_method);

        $session = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'evaluation_method' => 'Snapshot method text.']);
        $this->assertSame('Snapshot method text.', $session->fresh()->evaluation_method);
    }

    public function test_store_resolves_scenario_override_over_training_type_default(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $trainingType = RoleplayTrainingType::where('organization_id', $organization->id)->first();
        $trainingType->update(['evaluation_method' => 'Training type default method.']);
        $scenario = RoleplayScenario::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => null,
            'training_type_id' => $trainingType->id,
            'status' => 'active',
            'evaluation_method' => 'Scenario-specific override method.',
        ]);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated()->assertJsonPath('roleplay_session.evaluation_method', 'Scenario-specific override method.');
    }

    public function test_store_falls_back_to_training_type_default_when_scenario_has_no_override(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $trainingType = RoleplayTrainingType::where('organization_id', $organization->id)->first();
        $trainingType->update(['evaluation_method' => 'Training type default method.']);
        $scenario = RoleplayScenario::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => null,
            'training_type_id' => $trainingType->id,
            'status' => 'active',
            'evaluation_method' => null,
        ]);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated()->assertJsonPath('roleplay_session.evaluation_method', 'Training type default method.');
    }

    public function test_store_resolves_null_when_neither_scenario_nor_training_type_has_one(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'active']);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated()->assertJsonPath('roleplay_session.evaluation_method', null);
    }

    public function test_restart_carries_over_the_original_sessions_resolved_value_not_a_fresh_resolution(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'active',
            'evaluation_method' => 'Whatever this session snapshotted originally.',
        ]);

        $response = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/restart");

        $response->assertCreated()->assertJsonPath('roleplay_session.evaluation_method', 'Whatever this session snapshotted originally.');
    }
}
