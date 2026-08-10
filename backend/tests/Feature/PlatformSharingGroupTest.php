<?php

namespace Tests\Feature;

use App\Models\KnowledgeSharingGroup;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-045 — Sharing Group management build. Covers the group
 * entity CRUD (PlatformSharingGroupController) and the one actual-assign
 * call site (PlatformOrganizationController::assignSharingGroup, #1).
 */
class PlatformSharingGroupTest extends TestCase
{
    use RefreshDatabase;

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'organization_id' => null,
            'role' => 'platform_admin',
            'status' => 'active',
        ]);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'leader',
            'status' => 'active',
        ]);
    }

    public function test_platform_admin_can_list_groups_with_their_roster(): void
    {
        $admin = $this->platformAdmin();
        $group = KnowledgeSharingGroup::create(['name' => 'JW Group']);
        Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);
        Organization::factory()->create(); // ungrouped, must not appear in the roster

        $response = $this->actingAs($admin)->getJson('/api/platform/sharing-groups');

        $response->assertOk();
        $this->assertCount(1, $response->json('sharing_groups'));
        $this->assertCount(1, $response->json('sharing_groups.0.organizations'));
    }

    public function test_platform_admin_can_create_a_group(): void
    {
        $admin = $this->platformAdmin();

        $response = $this->actingAs($admin)->postJson('/api/platform/sharing-groups', ['name' => 'JW Group']);

        $response->assertCreated();
        $this->assertDatabaseHas('knowledge_sharing_groups', ['name' => 'JW Group']);
    }

    public function test_group_name_must_be_unique_on_create(): void
    {
        $admin = $this->platformAdmin();
        KnowledgeSharingGroup::create(['name' => 'JW Group']);

        $response = $this->actingAs($admin)->postJson('/api/platform/sharing-groups', ['name' => 'JW Group']);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('name');
    }

    public function test_platform_admin_can_rename_a_group(): void
    {
        $admin = $this->platformAdmin();
        $group = KnowledgeSharingGroup::create(['name' => 'JW Group']);

        $response = $this->actingAs($admin)->putJson("/api/platform/sharing-groups/{$group->id}", ['name' => 'JW Agency Group']);

        $response->assertOk();
        $this->assertSame('JW Agency Group', $group->fresh()->name);
    }

    public function test_rename_uniqueness_check_ignores_the_group_being_renamed(): void
    {
        $admin = $this->platformAdmin();
        $group = KnowledgeSharingGroup::create(['name' => 'JW Group']);

        // Renaming to its own current name must not 422 against itself.
        $response = $this->actingAs($admin)->putJson("/api/platform/sharing-groups/{$group->id}", ['name' => 'JW Group']);

        $response->assertOk();
    }

    public function test_rename_still_rejects_another_groups_name(): void
    {
        $admin = $this->platformAdmin();
        KnowledgeSharingGroup::create(['name' => 'JW Group']);
        $other = KnowledgeSharingGroup::create(['name' => 'Warisan Group']);

        $response = $this->actingAs($admin)->putJson("/api/platform/sharing-groups/{$other->id}", ['name' => 'JW Group']);

        $response->assertUnprocessable();
    }

    public function test_deleting_a_group_detaches_every_member_org_and_returns_the_pre_delete_roster(): void
    {
        $admin = $this->platformAdmin();
        $group = KnowledgeSharingGroup::create(['name' => 'JW Group']);
        $member = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);

        $response = $this->actingAs($admin)->deleteJson("/api/platform/sharing-groups/{$group->id}");

        $response->assertOk();
        $this->assertCount(1, $response->json('detached_organizations'));
        $this->assertSame($member->id, $response->json('detached_organizations.0.id'));
        $this->assertNull($member->fresh()->knowledge_sharing_group_id);
        $this->assertDatabaseMissing('knowledge_sharing_groups', ['id' => $group->id]);
    }

    public function test_platform_admin_can_assign_an_org_to_a_group(): void
    {
        $admin = $this->platformAdmin();
        $group = KnowledgeSharingGroup::create(['name' => 'JW Group']);
        $organization = Organization::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-sharing-group",
            ['knowledge_sharing_group_id' => $group->id]
        );

        $response->assertOk();
        $this->assertSame($group->id, $organization->fresh()->knowledge_sharing_group_id);
    }

    public function test_platform_admin_can_unassign_an_org_from_its_group(): void
    {
        $admin = $this->platformAdmin();
        $group = KnowledgeSharingGroup::create(['name' => 'JW Group']);
        $organization = Organization::factory()->create(['knowledge_sharing_group_id' => $group->id]);

        $response = $this->actingAs($admin)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-sharing-group",
            ['knowledge_sharing_group_id' => null]
        );

        $response->assertOk();
        $this->assertNull($organization->fresh()->knowledge_sharing_group_id);
    }

    public function test_assigning_a_nonexistent_group_id_is_rejected(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-sharing-group",
            ['knowledge_sharing_group_id' => 999999]
        );

        $response->assertUnprocessable();
    }

    public function test_leader_cannot_reach_any_sharing_group_route(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $this->actingAs($leader)->getJson('/api/platform/sharing-groups')->assertForbidden();
        $this->actingAs($leader)->postJson('/api/platform/sharing-groups', ['name' => 'X'])->assertForbidden();
        $this->actingAs($leader)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-sharing-group",
            ['knowledge_sharing_group_id' => null]
        )->assertForbidden();
    }
}
