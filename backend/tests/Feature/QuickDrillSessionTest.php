<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 1 (docs/adr.md ADR-033, build order) — mode-aware store() (random
 * scenario pick for quick_drill, #1) and the 5-round turn cap on
 * storeMessage() (#3). Turn-cap enforcement uses derived COUNT(), same
 * class of test as ADR-032's quota checks.
 */
class QuickDrillSessionTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_quick_drill_without_scenario_id_picks_a_random_active_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'active', 'title' => 'Only active scenario']);
        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'inactive', 'title' => 'Inactive one']);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'mode' => 'quick_drill',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('roleplay_session.mode', 'quick_drill');
        $response->assertJsonPath('roleplay_session.scenario_title', 'Only active scenario');
    }

    public function test_quick_drill_with_no_active_scenario_available_returns_not_found(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'mode' => 'quick_drill',
        ])->assertNotFound();
    }

    public function test_quick_drill_can_still_hand_pick_a_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'active', 'title' => 'Hand-picked scenario']);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'mode' => 'quick_drill',
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated()->assertJsonPath('roleplay_session.scenario_title', 'Hand-picked scenario');
    }

    public function test_default_mode_is_full_scenario_and_still_requires_a_scenario_id(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $this->actingAs($agent)->postJson('/api/roleplay-sessions', [])
            ->assertStatus(422);
    }

    public function test_full_scenario_mode_ignores_random_pick_and_uses_the_given_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'active']);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated()->assertJsonPath('roleplay_session.mode', 'full_scenario');
    }

    public function test_sixth_agent_message_is_rejected_in_quick_drill_mode(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'quick_drill',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'agent',
                'content' => "Round {$i} response",
            ])->assertCreated();

            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'simulated_customer',
                'content' => "Round {$i} objection",
            ])->assertCreated();
        }

        $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'agent',
            'content' => 'A 6th response',
        ])->assertStatus(422);
    }

    public function test_round_5s_customer_reply_auto_ends_a_quick_drill_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'quick_drill',
            'status' => 'active',
        ]);

        for ($i = 0; $i < 4; $i++) {
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", ['role' => 'agent', 'content' => "r{$i}"])
                ->assertCreated()->assertJsonPath('session_ended', false);
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", ['role' => 'simulated_customer', 'content' => "c{$i}"])
                ->assertCreated()->assertJsonPath('session_ended', false);
        }

        $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", ['role' => 'agent', 'content' => 'round 5 response'])
            ->assertCreated()->assertJsonPath('session_ended', false);

        $finalCustomerReply = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", ['role' => 'simulated_customer', 'content' => 'round 5 objection']);
        $finalCustomerReply->assertCreated()->assertJsonPath('session_ended', true);

        $session->refresh();
        $this->assertSame('ended', $session->status);
        $this->assertNotNull($session->ended_at);
    }

    public function test_full_scenario_mode_never_auto_ends_from_message_count(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'full_scenario',
            'status' => 'active',
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", ['role' => 'agent', 'content' => "r{$i}"])->assertCreated();
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", ['role' => 'simulated_customer', 'content' => "c{$i}"])
                ->assertCreated()->assertJsonPath('session_ended', false);
        }

        $this->assertSame('active', $session->fresh()->status);
    }

    public function test_full_scenario_mode_has_no_turn_cap(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'full_scenario',
        ]);

        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'agent',
                'content' => "Turn {$i}",
            ])->assertCreated();
        }
    }

    public function test_restart_carries_over_quick_drill_mode(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'active',
            'mode' => 'quick_drill',
        ]);

        $response = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/restart");

        $response->assertCreated()->assertJsonPath('roleplay_session.mode', 'quick_drill');
    }
}
