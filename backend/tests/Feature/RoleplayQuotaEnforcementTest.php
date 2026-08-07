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
 * Slice 2 (docs/adr.md ADR-032) — the roleplay pool is gated at
 * session-create time on both entry points that create a
 * roleplay_sessions row: store() and restart() (the second one found
 * missing from the original build-order note and fixed as part of this
 * slice — restart() would otherwise have been an unmetered way around the
 * pool).
 */
class RoleplayQuotaEnforcementTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    private function scenario(Organization $organization): RoleplayScenario
    {
        $trainingType = RoleplayTrainingType::where('organization_id', $organization->id)
            ->where('name', 'Objection Handling')
            ->firstOrFail();

        return RoleplayScenario::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => null,
            'training_type_id' => $trainingType->id,
            'status' => 'active',
        ]);
    }

    public function test_session_start_is_blocked_once_the_roleplay_pool_is_exhausted(): void
    {
        $organization = Organization::factory()->create(['monthly_roleplay_quota' => 1]);
        $agent = $this->agent($organization);
        $scenario = $this->scenario($organization);
        RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertStatus(422);
        $this->assertSame(1, RoleplaySession::where('organization_id', $organization->id)->count());
    }

    public function test_session_start_succeeds_below_the_roleplay_pool_limit(): void
    {
        $organization = Organization::factory()->create(['monthly_roleplay_quota' => 5]);
        $agent = $this->agent($organization);
        $scenario = $this->scenario($organization);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated();
    }

    public function test_restart_is_also_blocked_once_the_roleplay_pool_is_exhausted(): void
    {
        $organization = Organization::factory()->create(['monthly_roleplay_quota' => 1]);
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/restart");

        $response->assertStatus(422);
        // The original session must stay 'active' — a rejected restart must
        // not still abandon it.
        $this->assertSame('active', $session->fresh()->status);
    }
}
