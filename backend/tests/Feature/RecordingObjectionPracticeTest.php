<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\RoleplayMessage;
use App\Models\RoleplayScenario;
use App\Models\RoleplaySession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class RecordingObjectionPracticeTest extends TestCase
{
    use RefreshDatabase;

    private const CREATE = '/api/roleplay-sessions/practice';

    private function member(Organization $organization, string $role = 'agent'): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => $role, 'status' => 'active']);
    }

    public function test_preview_does_not_create_a_session_and_start_saves_only_the_selected_fictional_exercise(): void
    {
        Http::preventStrayRequests();
        $organization = Organization::factory()->create();
        $member = $this->member($organization);

        $preview = $this->actingAs($member)->getJson('/api/roleplay-practice-presets')
            ->assertOk()->assertJsonCount(2, 'presets')->json('presets.1');
        $this->assertSame('needs_time_v1', $preview['key']);
        $this->assertDatabaseCount('roleplay_sessions', 0);
        $this->assertDatabaseCount('roleplay_messages', 0);
        $scenarioCount = RoleplayScenario::withoutGlobalScopes()->count();

        $started = $this->postJson(self::CREATE, ['preset' => $preview['key'], 'difficulty' => 'hard'])
            ->assertCreated()->assertJsonPath('roleplay_session.mode', 'full_scenario')
            ->assertJsonPath('roleplay_session.practice_preset', $preview['key'])
            ->assertJsonPath('roleplay_session.scenario_title', $preview['title'])
            ->assertJsonPath('roleplay_session.situation_brief', $preview['brief'])
            ->assertJsonPath('roleplay_session.difficulty', 'hard')
            ->assertJsonPath('roleplay_session.agent_id', $member->id)
            ->assertJsonPath('roleplay_session.organization_id', $organization->id)
            ->assertJsonPath('roleplay_session.roleplay_scenario_id', null)
            ->assertJsonPath('roleplay_session.product_id', null);
        $id = $started->json('roleplay_session.id');
        $this->getJson("/api/roleplay-sessions/{$id}")->assertOk()
            ->assertJsonCount(1, 'roleplay_session.messages')
            ->assertJsonPath('roleplay_session.messages.0.role', 'simulated_customer')
            ->assertJsonPath('roleplay_session.messages.0.content', $preview['opening']);
        $this->assertDatabaseCount('roleplay_scenarios', $scenarioCount);
        Http::assertNothingSent();
    }

    public function test_rejects_extra_fields_instead_of_recording_private_input_and_requires_catalogue_keys(): void
    {
        $agent = $this->member(Organization::factory()->create());
        $this->actingAs($agent)->postJson(self::CREATE, [
            'preset' => 'premium_budget_v1', 'difficulty' => 'medium', 'transcript' => 'synthetic private detail',
        ])->assertUnprocessable();
        $this->postJson(self::CREATE, ['preset' => 'nonexistent', 'difficulty' => 'medium'])->assertUnprocessable();
        $this->postJson(self::CREATE, ['preset' => 'premium_budget_v1', 'difficulty' => 'unknown'])->assertUnprocessable();
        $this->assertDatabaseCount('roleplay_sessions', 0);
        $this->assertDatabaseCount('roleplay_messages', 0);
    }

    public function test_a_leader_can_practise_but_no_other_member_owns_that_session(): void
    {
        $org = Organization::factory()->create();
        $leader = $this->member($org, 'leader');
        $sameOrg = $this->member($org);
        $otherOrg = $this->member(Organization::factory()->create());

        $id = $this->actingAs($leader)->postJson(self::CREATE, ['preset' => 'premium_budget_v1', 'difficulty' => 'easy'])
            ->assertCreated()->json('roleplay_session.id');
        $this->actingAs($sameOrg)->getJson("/api/roleplay-sessions/{$id}")->assertForbidden();
        $this->actingAs($otherOrg)->getJson("/api/roleplay-sessions/{$id}")->assertNotFound();
    }

    public function test_restart_reuses_the_fictional_opening_and_difficulty_with_a_new_session(): void
    {
        $agent = $this->member(Organization::factory()->create());
        $id = $this->actingAs($agent)->postJson(self::CREATE, ['preset' => 'premium_budget_v1', 'difficulty' => 'easy'])
            ->assertCreated()->json('roleplay_session.id');
        $opening = $this->getJson("/api/roleplay-sessions/{$id}")->json('roleplay_session.messages.0.content');

        $nextId = $this->postJson("/api/roleplay-sessions/{$id}/restart")
            ->assertCreated()->assertJsonPath('roleplay_session.practice_preset', 'premium_budget_v1')
            ->assertJsonPath('roleplay_session.difficulty', 'easy')->json('roleplay_session.id');
        $this->assertNotSame($id, $nextId);
        $this->assertDatabaseHas('roleplay_sessions', ['id' => $id, 'status' => 'abandoned']);
        $this->getJson("/api/roleplay-sessions/{$nextId}")->assertOk()
            ->assertJsonCount(1, 'roleplay_session.messages')
            ->assertJsonPath('roleplay_session.messages.0.content', $opening);
    }

    public function test_failed_opening_save_does_not_leave_an_unseeded_session(): void
    {
        $agent = $this->member(Organization::factory()->create());
        RoleplayMessage::creating(fn () => throw new RuntimeException('Synthetic opening save failure'));

        $this->actingAs($agent)->postJson(self::CREATE, ['preset' => 'premium_budget_v1', 'difficulty' => 'medium'])
            ->assertServerError();

        $this->assertDatabaseCount('roleplay_sessions', 0);
        $this->assertDatabaseCount('roleplay_messages', 0);
    }

    public function test_authentication_and_existing_quota_still_gate_practice(): void
    {
        $this->getJson('/api/roleplay-practice-presets')->assertUnauthorized();
        $this->postJson(self::CREATE, ['preset' => 'premium_budget_v1', 'difficulty' => 'medium'])->assertUnauthorized();

        $org = Organization::factory()->create(['monthly_roleplay_quota' => 1]);
        $agent = $this->member($org);
        RoleplaySession::factory()->create(['organization_id' => $org->id, 'agent_id' => $agent->id]);
        $this->actingAs($agent)->postJson(self::CREATE, ['preset' => 'premium_budget_v1', 'difficulty' => 'medium'])
            ->assertUnprocessable();
        $this->assertDatabaseCount('roleplay_sessions', 1);
        $this->assertDatabaseCount('roleplay_messages', 0);
    }
}
