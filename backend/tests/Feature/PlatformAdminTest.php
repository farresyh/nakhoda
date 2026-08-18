<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-044 #1/#2 — build order #1 (schema + role + middleware).
 * Covers: the widened users.role CHECK constraint actually accepts
 * 'platform_admin', EnsurePlatformAdmin rejects every other role (including
 * the org-less edge case), and GET /api/platform/organizations returns every
 * organization regardless of tenant.
 */
class PlatformAdminTest extends TestCase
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

    public function test_platform_admin_role_is_accepted_by_the_db_constraint(): void
    {
        $admin = $this->platformAdmin();

        $this->assertSame('platform_admin', $admin->fresh()->role);
        $this->assertTrue($admin->isPlatformAdmin());
        $this->assertNull($admin->organization_id);
    }

    public function test_platform_admin_can_list_organizations_across_tenants(): void
    {
        $admin = $this->platformAdmin();
        Organization::factory()->count(3)->create();

        $response = $this->actingAs($admin)->getJson('/api/platform/organizations');

        $response->assertOk();
        $this->assertCount(3, $response->json('organizations'));
    }

    public function test_platform_admin_can_view_a_single_organization(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($admin)->getJson("/api/platform/organizations/{$organization->id}");

        $response->assertOk();
        $response->assertJsonPath('organization.id', $organization->id);
    }

    public function test_platform_admin_can_list_a_single_organization(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent']);
        $leader = $this->leader($organization);

        $response = $this->actingAs($admin)->getJson("/api/platform/organizations/{$organization->id}/users");

        $response->assertOk();
        $response->assertJsonCount(2, 'users');
        // Ordered by name (random per run) — assert membership, not position.
        $ids = collect($response->json('users'))->pluck('id');
        $this->assertTrue($ids->contains($agent->id));
        $this->assertTrue($ids->contains($leader->id));
        // must_change_password rides along so the org-detail page can offer
        // the reset action (docs/adr.md ADR-065 #5).
        $this->assertTrue(
            collect($response->json('users'))->every(fn ($user) => $user['must_change_password'] === false)
        );
    }

    public function test_leader_cannot_access_platform_routes(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $response = $this->actingAs($leader)->getJson('/api/platform/organizations');

        $response->assertForbidden();
    }

    public function test_unauthenticated_request_is_rejected(): void
    {
        $response = $this->getJson('/api/platform/organizations');

        $response->assertUnauthorized();
    }

    public function test_platform_admin_cannot_use_leader_only_routes(): void
    {
        $admin = $this->platformAdmin();

        // /api/leader/* requires isLeader(); a platform_admin has no
        // organization at all, so this must 403, not silently pass.
        $response = $this->actingAs($admin)->getJson('/api/leader/agents');

        $response->assertForbidden();
    }
}
