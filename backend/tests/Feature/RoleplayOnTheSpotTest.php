<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\RoleplayTrainingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Slice 0/1 (docs/adr.md ADR-039) — the On-the-Spot Coach mode replaces
 * Quick Drill. Covered here: store() without a scenario (snapshot columns
 * null), full_scenario still requires a scenario, role=coach message
 * persistence, the 15-turn cap, and the per-agent 10/min rate limit.
 */
class RoleplayOnTheSpotTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_new_roleplay_session_defaults_to_full_scenario_mode(): void
    {
        $session = RoleplaySession::factory()->create()->fresh();

        $this->assertSame('full_scenario', $session->mode);
    }

    public function test_roleplay_session_on_the_spot_mode_is_mass_assignable(): void
    {
        $organization = Organization::factory()->create();
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'mode' => 'on_the_spot',
        ]);

        $this->assertSame('on_the_spot', $session->fresh()->mode);
    }

    public function test_store_creates_an_on_the_spot_session_without_a_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'mode' => 'on_the_spot',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('roleplay_session.mode', 'on_the_spot');
        $response->assertJsonPath('roleplay_session.status', 'active');
        $response->assertJsonPath('roleplay_session.roleplay_scenario_id', null);
        $response->assertJsonPath('roleplay_session.scenario_title', null);
        $response->assertJsonPath('roleplay_session.training_type_name', null);
        $response->assertJsonPath('roleplay_session.situation_brief', null);
    }

    public function test_on_the_spot_session_with_an_explicit_scenario_id_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'active']);

        // A scenario id with mode=on_the_spot makes no sense (no scenario
        // to snapshot) — it's rejected at validation, not silently ignored.
        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'mode' => 'on_the_spot',
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertStatus(422);
    }

    public function test_full_scenario_still_requires_a_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'mode' => 'full_scenario',
        ]);

        $response->assertStatus(422);
    }

    public function test_coach_messages_can_be_stored_on_an_on_the_spot_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'on_the_spot',
            'status' => 'active',
        ]);

        $agentMsg = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'agent',
            'content' => 'Cikgu kata dia tak mampu bayar premium bulanan.',
        ]);
        $agentMsg->assertCreated()->assertJsonPath('roleplay_message.role', 'agent');

        $coachMsg = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'coach',
            'content' => 'Apa jawapan awak bagi kepada dia masa tu?',
        ]);
        $coachMsg->assertCreated()->assertJsonPath('roleplay_message.role', 'coach');
    }

    public function test_on_the_spot_session_is_capped_at_15_agent_turns(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'on_the_spot',
            'status' => 'active',
        ]);

        for ($i = 1; $i <= 15; $i++) {
            // Keep under the per-agent 10/min rate limit so only the turn
            // cap is being exercised here.
            RateLimiter::clear('roleplay-turn:'.$agent->id);
            $response = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'agent',
                'content' => "Agent turn {$i}",
            ]);
            $response->assertCreated();
        }

        RateLimiter::clear('roleplay-turn:'.$agent->id);
        $sixteenth = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'agent',
            'content' => 'Agent turn 16',
        ]);
        $sixteenth->assertStatus(422);
        $this->assertSame(15, $session->messages()->where('role', 'agent')->count());
    }

    public function test_on_the_spot_turn_cap_does_not_block_the_coach_role(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'on_the_spot',
            'status' => 'active',
        ]);

        for ($i = 1; $i <= 15; $i++) {
            RateLimiter::clear('roleplay-turn:'.$agent->id);
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'agent',
                'content' => "Agent turn {$i}",
            ])->assertCreated();
        }

        // Coach replies are not agent turns — they keep flowing past the cap.
        $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'coach',
            'content' => 'Coach wrap-up',
        ])->assertCreated();
    }

    public function test_full_scenario_turn_cap_is_not_applied(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'full_scenario',
            'status' => 'active',
        ]);

        for ($i = 1; $i <= 20; $i++) {
            RateLimiter::clear('roleplay-turn:'.$agent->id);
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'agent',
                'content' => "Turn {$i}",
            ])->assertCreated();
        }
    }

    public function test_message_writes_are_rate_limited_per_agent(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'mode' => 'on_the_spot',
            'status' => 'active',
        ]);

        RateLimiter::clear('roleplay-turn:'.$agent->id);

        for ($i = 1; $i <= 10; $i++) {
            $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
                'role' => 'agent',
                'content' => "Turn {$i}",
            ])->assertCreated();
        }

        $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'agent',
            'content' => 'Turn 11',
        ])->assertStatus(429);
    }
}
