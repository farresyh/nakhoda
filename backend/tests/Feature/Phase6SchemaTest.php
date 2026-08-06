<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayMessage;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\RoleplayTrainingType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 0 (docs/adr.md ADR-026, build order) — org-isolation, auto-fill,
 * training-type seeding, scenario ownership-hybrid visibility, and the
 * nullOnDelete/cascadeOnDelete decisions for the 4 models new in Phase 6.
 * CRUD/session-turn/coaching-report behavior is later slices.
 */
class Phase6SchemaTest extends TestCase
{
    use RefreshDatabase;

    private function agent(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);
    }

    public function test_creating_an_organization_seeds_six_default_training_types(): void
    {
        $organization = Organization::factory()->create();

        $names = $organization->roleplayTrainingTypes()->pluck('name')->sort()->values()->all();
        $expected = collect(RoleplayTrainingType::DEFAULTS)->sort()->values()->all();

        $this->assertSame($expected, $names);
    }

    public function test_organization_scope_filters_roleplay_training_types(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        $this->actingAs($this->agent($orgA));

        $names = RoleplayTrainingType::all()->pluck('organization_id')->unique();
        $this->assertEquals([$orgA->id], $names->all());
        $this->assertNotContains($orgB->id, $names->all());
    }

    public function test_organization_scope_filters_roleplay_scenarios(): void
    {
        $orgA = Organization::factory()->create();
        $orgB = Organization::factory()->create();

        RoleplayScenario::factory()->create(['organization_id' => $orgA->id]);
        RoleplayScenario::factory()->create(['organization_id' => $orgB->id]);

        $this->actingAs($this->agent($orgA));

        $this->assertCount(1, RoleplayScenario::all());
    }

    public function test_creating_a_roleplay_session_auto_fills_organization_id(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create(['organization_id' => $organization->id]);
        $this->actingAs($agent);

        $session = RoleplaySession::create([
            'agent_id' => $agent->id,
            'roleplay_scenario_id' => $scenario->id,
            'scenario_title' => $scenario->title,
            'training_type_name' => 'Objection Handling',
            'customer_personality' => 'skeptical',
            'difficulty' => 'medium',
            'language' => 'en',
            'situation_brief' => 'Customer already has a competitor policy.',
        ]);

        $this->assertSame($organization->id, $session->organization_id);
    }

    public function test_a_roleplay_session_defaults_to_active_status(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);

        $session = RoleplaySession::create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'scenario_title' => 'Test scenario',
            'training_type_name' => 'Objection Handling',
            'customer_personality' => 'skeptical',
            'difficulty' => 'medium',
            'language' => 'en',
            'situation_brief' => 'Brief.',
        ]);

        // DB-level default, same convention as every other defaulted enum
        // in this codebase (Phase4SchemaTest's answer_feedback.review_status,
        // Phase5SchemaTest's unanswered_questions.status).
        $this->assertSame('active', $session->fresh()->status);
    }

    public function test_scenario_visible_to_scope_includes_shared_and_own_but_not_other_agents_private(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);

        $shared = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null]);
        $ownA = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentA->id]);
        RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentB->id]);

        $this->actingAs($agentA);

        $visibleIds = RoleplayScenario::visibleTo($agentA)->pluck('id')->all();

        $this->assertContains($shared->id, $visibleIds);
        $this->assertContains($ownA->id, $visibleIds);
        $this->assertCount(2, $visibleIds);
    }

    public function test_deleting_a_scenario_nullifies_roleplay_sessions_but_keeps_their_snapshot(): void
    {
        // ADR-026 #9 — roleplay_scenario_id is nullOnDelete, snapshot fields
        // on the session are the source of truth for historical display.
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $scenario = RoleplayScenario::factory()->create([
            'organization_id' => $organization->id,
            'title' => 'Original Title',
        ]);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
            'roleplay_scenario_id' => $scenario->id,
            'scenario_title' => 'Original Title',
        ]);

        $scenario->delete();

        $session->refresh();
        $this->assertNull($session->roleplay_scenario_id);
        $this->assertSame('Original Title', $session->scenario_title);
    }

    public function test_deleting_a_roleplay_session_cascades_to_its_messages(): void
    {
        $organization = Organization::factory()->create();
        $agent = $this->agent($organization);
        $session = RoleplaySession::factory()->create([
            'organization_id' => $organization->id,
            'agent_id' => $agent->id,
        ]);
        RoleplayMessage::factory()->create([
            'organization_id' => $organization->id,
            'roleplay_session_id' => $session->id,
        ]);

        $session->delete();

        $this->assertSame(0, RoleplayMessage::withoutGlobalScopes()->where('roleplay_session_id', $session->id)->count());
    }

    public function test_deactivating_an_agent_cascades_delete_to_their_private_scenarios_only(): void
    {
        $organization = Organization::factory()->create();
        $agentA = $this->agent($organization);
        $agentB = $this->agent($organization);

        $shared = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => null]);
        $privateA = RoleplayScenario::factory()->create(['organization_id' => $organization->id, 'created_by' => $agentA->id]);

        $agentA->delete();

        $this->assertSame(0, RoleplayScenario::withoutGlobalScopes()->whereKey($privateA->id)->count());
        $this->assertSame(1, RoleplayScenario::withoutGlobalScopes()->whereKey($shared->id)->count());
    }
}
