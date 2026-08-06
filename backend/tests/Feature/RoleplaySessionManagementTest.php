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
 * Slice 2 (docs/adr.md ADR-026) — session start snapshots the scenario,
 * ownership mirrors ConversationController's bar, and message persistence
 * is a plain generic create (the LLM turn itself is a Next.js concern).
 */
class RoleplaySessionManagementTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent', 'status' => 'active']);
    }

    public function test_agent_can_start_a_session_from_a_visible_scenario_and_it_snapshots_the_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        // Organization::booted() auto-seeds the 6 PRD-default training types
        // (ADR-026 #6) — reuse the seeded "Objection Handling" rather than
        // creating a second one, which would collide with the unique
        // (organization_id, name) constraint.
        $trainingType = RoleplayTrainingType::where('organization_id', $organization->id)
            ->where('name', 'Objection Handling')
            ->firstOrFail();
        $scenario = RoleplayScenario::factory()->create([
            'organization_id' => $organization->id,
            'created_by' => null,
            'training_type_id' => $trainingType->id,
            'title' => 'Renewal price objection',
            'difficulty' => 'medium',
        ]);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ]);

        $response->assertCreated();
        $response->assertJsonPath('roleplay_session.status', 'active');
        $response->assertJsonPath('roleplay_session.scenario_title', 'Renewal price objection');
        $response->assertJsonPath('roleplay_session.training_type_name', 'Objection Handling');
        $response->assertJsonPath('roleplay_session.difficulty', 'medium');
    }

    public function test_agent_can_override_difficulty_when_starting_a_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'difficulty' => 'easy']);

        $response = $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
            'difficulty' => 'hard',
        ]);

        $response->assertCreated()->assertJsonPath('roleplay_session.difficulty', 'hard');
    }

    public function test_agent_cannot_start_a_session_from_another_agents_private_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $privateB = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentB->id]);

        $this->actingAs($agentA)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $privateB->id,
        ])->assertNotFound();
    }

    public function test_agent_cannot_start_a_session_from_an_inactive_scenario(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null, 'status' => 'inactive']);

        $this->actingAs($agent)->postJson('/api/roleplay-sessions', [
            'roleplay_scenario_id' => $scenario->id,
        ])->assertNotFound();
    }

    public function test_agent_can_send_and_receive_messages_on_their_own_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id]);

        $agentMsg = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'agent',
            'content' => 'Hi, how are you today?',
        ]);
        $agentMsg->assertCreated()->assertJsonPath('roleplay_message.role', 'agent');

        $customerMsg = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/messages", [
            'role' => 'simulated_customer',
            'content' => 'I am fine, but busy. What do you want?',
        ]);
        $customerMsg->assertCreated()->assertJsonPath('roleplay_message.role', 'simulated_customer');

        $show = $this->actingAs($agent)->getJson("/api/roleplay-sessions/{$session->id}");
        $show->assertOk();
        $this->assertCount(2, $show->json('roleplay_session.messages'));
    }

    public function test_agent_can_end_an_active_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'active']);

        $response = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/end");

        $response->assertOk();
        $response->assertJsonPath('roleplay_session.status', 'ended');
        $this->assertNotNull($response->json('roleplay_session.ended_at'));
    }

    public function test_ending_an_already_ended_session_is_rejected(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'ended']);

        $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/end")
            ->assertStatus(422);
    }

    public function test_agent_cannot_end_another_agents_session(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $sessionB = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agentB->id, 'status' => 'active']);

        $this->actingAs($agentA)->postJson("/api/roleplay-sessions/{$sessionB->id}/end")->assertForbidden();
    }

    public function test_coaching_report_can_be_stored_only_on_an_ended_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $active = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'active']);
        $ended = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'ended']);

        $payload = [
            'coaching_strengths' => ['Clear opening'],
            'coaching_improvement_areas' => ['Ask more discovery questions'],
            'coaching_missed_concerns' => ['Did not address price objection'],
            'coaching_better_response_example' => 'You could have said...',
            'coaching_recommended_next_step' => 'Practice objection handling scenarios.',
            'coaching_score' => 72,
        ];

        $this->actingAs($agent)->putJson("/api/roleplay-sessions/{$active->id}/coaching-report", $payload)
            ->assertStatus(422);

        $response = $this->actingAs($agent)->putJson("/api/roleplay-sessions/{$ended->id}/coaching-report", $payload);
        $response->assertOk();
        $response->assertJsonPath('roleplay_session.coaching_score', 72);
        $response->assertJsonPath('roleplay_session.coaching_strengths.0', 'Clear opening');
    }

    public function test_restart_abandons_the_current_session_and_creates_a_fresh_one_with_same_config(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'status' => 'active',
            'scenario_title' => 'Objection: too expensive',
            'difficulty' => 'medium',
        ]);

        $response = $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/restart");

        $response->assertCreated();
        $response->assertJsonPath('roleplay_session.status', 'active');
        $response->assertJsonPath('roleplay_session.scenario_title', 'Objection: too expensive');
        $response->assertJsonPath('roleplay_session.difficulty', 'medium');
        $this->assertNotSame($session->id, $response->json('roleplay_session.id'));
        $this->assertSame('abandoned', $session->fresh()->status);
    }

    public function test_restart_is_rejected_on_a_non_active_session(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agent->id, 'status' => 'ended']);

        $this->actingAs($agent)->postJson("/api/roleplay-sessions/{$session->id}/restart")
            ->assertStatus(422);
    }

    public function test_index_lists_only_the_agents_own_sessions(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        RoleplaySession::factory()->count(2)->create(['organization_id' => $organization->id, 'agent_id' => $agentA->id]);
        RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agentB->id]);

        $response = $this->actingAs($agentA)->getJson('/api/roleplay-sessions');

        $response->assertOk();
        $this->assertCount(2, $response->json('roleplay_sessions.data'));
    }

    public function test_agent_cannot_access_another_agents_session(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);
        $sessionB = RoleplaySession::factory()->create(['organization_id' => $organization->id, 'agent_id' => $agentB->id]);

        $this->actingAs($agentA)->getJson("/api/roleplay-sessions/{$sessionB->id}")->assertForbidden();
        $this->actingAs($agentA)->postJson("/api/roleplay-sessions/{$sessionB->id}/messages", [
            'role' => 'agent',
            'content' => 'Hi',
        ])->assertForbidden();
    }
}
