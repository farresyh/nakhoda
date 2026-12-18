<?php

namespace Tests\Feature;

use App\Models\KnowledgeSharingGroup;
use App\Models\LeaderAcpGrantEvent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaderAcpAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $admin;

    private User $leader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create(['knowledge_sharing_group_id' => KnowledgeSharingGroup::factory()->create()->id]);
        $this->admin = User::factory()->create(['organization_id' => null, 'role' => 'platform_admin', 'status' => 'active', 'must_change_password' => false]);
        $this->leader = $this->member();
    }

    private function member(string $role = 'leader', ?Organization $org = null): User
    {
        return User::factory()->create(['organization_id' => ($org ?? $this->org)->id, 'role' => $role, 'status' => 'active', 'must_change_password' => false]);
    }

    private function uri(?User $member = null): string
    {
        $id = ($member ?? $this->leader)->id;

        return "/api/platform/organizations/{$this->org->id}/users/{$id}/acp-assignment";
    }

    private function payload(bool $assigned, int $revision = 0): array
    {
        return ['sharing_group_id' => $this->org->knowledge_sharing_group_id, 'expected_revision' => $revision, 'assigned' => $assigned];
    }

    private function me(User $user, bool $allowed): void
    {
        $this->actingAs($user->fresh())->getJson('/api/me')->assertOk()->assertJsonPath('user.capabilities.majestic_acp', $allowed)
            ->assertJsonMissingPath('user.latest_acp_decision')->assertJsonMissingPath('user.acp_assignment');
    }

    public function test_one_explicit_decision_is_audited_and_idempotent_without_enrolling_others_or_changing_modules(): void
    {
        $agent = $this->member('agent');
        $nextLeader = $this->member();
        $partner = Organization::factory()->create(['knowledge_sharing_group_id' => $this->org->knowledge_sharing_group_id]);
        $peer = $this->member('leader', $partner);
        $before = $this->org->fresh()->getRawOriginal();
        $this->me($this->leader, false);

        $result = $this->actingAs($this->admin)->putJson($this->uri(), $this->payload(true))->assertOk();
        $revision = $result->json('acp_assignment.revision');
        $this->putJson($this->uri(), $this->payload(true))->assertOk()->assertJsonPath('acp_assignment.revision', $revision);
        $this->getJson("/api/platform/organizations/{$this->org->id}/users")->assertOk()
            ->assertJsonFragment(['acp_assignment' => ['assigned' => true, 'revision' => $revision]])->assertJsonMissingPath('users.0.latest_acp_decision');
        $this->assertSame($this->admin->id, LeaderAcpGrantEvent::findOrFail($revision)->recorded_by);
        $this->assertDatabaseCount('leader_acp_grant_events', 1);
        $this->assertSame($before, $this->org->fresh()->getRawOriginal());
        $this->me($this->leader, true);
        $this->me($agent, false);
        $this->me($nextLeader, false);
        $this->me($peer, false);

        $this->actingAs($this->admin)->putJson($this->uri(), $this->payload(false))->assertConflict();
        $revoked = $this->putJson($this->uri(), $this->payload(false, $revision))->assertOk()->json('acp_assignment.revision');
        $this->putJson($this->uri(), $this->payload(false, $revision))->assertOk()->assertJsonPath('acp_assignment.revision', $revoked);
        $this->putJson($this->uri(), $this->payload(true))->assertConflict();
        $this->me($this->leader, false);
        $this->assertDatabaseCount('leader_acp_grant_events', 2);
    }

    public function test_ordinary_enrollment_is_unchanged_even_after_revoking_a_separate_decision(): void
    {
        $agent = $this->member('agent');
        $this->org->update(['enabled_modules' => ['jw_calculators']]);
        $this->me($agent, false);
        $this->org->update(['enabled_modules' => ['jw_calculators', 'majestic_acp']]);
        $this->me($agent, true);
        $rev = $this->actingAs($this->admin)->putJson($this->uri(), $this->payload(true))->assertOk()->json('acp_assignment.revision');
        $this->putJson($this->uri(), $this->payload(false, $rev))->assertOk();
        $this->me($this->leader, true);
        $this->me($this->admin, false);
    }

    public function test_only_platform_administrator_may_decide_for_an_existing_leader_in_exact_selected_org_and_group(): void
    {
        $agent = $this->member('agent');
        $peer = $this->member('leader', Organization::factory()->create());
        $this->putJson($this->uri(), $this->payload(true))->assertUnauthorized();
        $this->actingAs($this->leader)->putJson($this->uri(), $this->payload(true))->assertForbidden();
        $this->actingAs($agent)->putJson($this->uri(), $this->payload(true))->assertForbidden();
        $this->actingAs($this->admin)->putJson($this->uri($agent), $this->payload(true))->assertUnprocessable();
        $this->putJson($this->uri($peer), $this->payload(true))->assertNotFound();
        $this->putJson($this->uri(), ['sharing_group_id' => KnowledgeSharingGroup::factory()->create()->id] + $this->payload(true))->assertConflict();
        $this->putJson($this->uri(), ['assigned' => true])->assertUnprocessable();
        $this->org->update(['knowledge_sharing_group_id' => null]);
        $this->putJson($this->uri(), ['sharing_group_id' => 123] + $this->payload(true))->assertConflict();
        $this->assertDatabaseEmpty('leader_acp_grant_events');
    }

    public function test_group_reassignment_invalidates_existing_grants_and_rejoining_does_not_restore_them(): void
    {
        $group = $this->org->knowledge_sharing_group_id;
        $other = KnowledgeSharingGroup::factory()->create();
        $this->actingAs($this->admin)->putJson($this->uri(), $this->payload(true))->assertOk();
        $assign = "/api/platform/organizations/{$this->org->id}/assign-sharing-group";
        $this->postJson($assign, ['knowledge_sharing_group_id' => $group])->assertOk();
        $this->assertDatabaseCount('leader_acp_grant_events', 1);
        $this->postJson($assign, ['knowledge_sharing_group_id' => $other->id])->assertOk();
        $this->assertDatabaseCount('leader_acp_grant_events', 2);
        $this->postJson($assign, ['knowledge_sharing_group_id' => $group])->assertOk();
        $this->me($this->leader, false);
    }

    public function test_suspension_credentials_role_and_account_remain_hard_boundaries(): void
    {
        $this->org->update(['status' => 'inactive']);
        $this->actingAs($this->admin)->putJson($this->uri(), $this->payload(true))->assertOk();
        $this->assertSame('inactive', $this->org->fresh()->status);
        $this->actingAs($this->leader->fresh())->getJson('/api/me')->assertForbidden();
        $this->org->update(['status' => 'active']);
        $this->me($this->leader, true);
        $this->leader->update(['role' => 'agent']);
        $this->me($this->leader, false);
        $this->leader->update(['role' => 'leader', 'status' => 'inactive']);
        $this->actingAs($this->leader->fresh())->getJson('/api/me')->assertForbidden();
        $this->leader->update(['status' => 'active', 'must_change_password' => true]);
        $this->actingAs($this->leader->fresh())->getJson('/api/me')->assertOk()->assertJsonMissingPath('user.capabilities')->assertJsonPath('user.organization', null);
        $this->leader->update(['must_change_password' => false]);
        $this->actingAs($this->leader->fresh())->putJson('/api/me', ['name' => 'Synthetic Leader'])->assertOk()->assertJsonPath('user.capabilities.majestic_acp', true);
    }
}
