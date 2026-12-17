<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * docs/adr.md ADR-046 #1/#7 — org-specific feature module toggle
 * (PlatformOrganizationController::assignModules).
 */
class PlatformOrganizationModulesTest extends TestCase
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

    public function test_platform_admin_can_enable_a_known_module(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-modules",
            ['enabled_modules' => ['jw_calculators']]
        );

        $response->assertOk();
        $this->assertSame(['jw_calculators'], $organization->fresh()->enabled_modules);
    }

    public function test_majestic_acp_enrollment_is_opt_in_and_reversible(): void
    {
        $admin = $this->platformAdmin();
        $existingCalculatorAgency = Organization::factory()->create(['enabled_modules' => ['jw_calculators']]);
        $otherAgency = Organization::factory()->create();
        $url = "/api/platform/organizations/{$existingCalculatorAgency->id}/assign-modules";
        $this->assertNotContains('majestic_acp', $existingCalculatorAgency->fresh()->enabled_modules ?? []);
        $this->assertNotContains('majestic_acp', $otherAgency->fresh()->enabled_modules ?? []);

        $this->actingAs($admin)->postJson($url, ['enabled_modules' => ['jw_calculators', 'majestic_acp']])->assertOk();
        $this->assertSame(['jw_calculators', 'majestic_acp'], $existingCalculatorAgency->fresh()->enabled_modules);
        $this->assertNotContains('majestic_acp', $otherAgency->fresh()->enabled_modules ?? []);

        $this->actingAs($admin)->postJson($url, ['enabled_modules' => ['jw_calculators']])->assertOk();
        $this->assertSame(['jw_calculators'], $existingCalculatorAgency->fresh()->enabled_modules);
    }

    public function test_platform_admin_can_clear_modules(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create(['enabled_modules' => ['jw_calculators']]);

        $response = $this->actingAs($admin)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-modules",
            ['enabled_modules' => []]
        );

        $response->assertOk();
        $this->assertSame([], $organization->fresh()->enabled_modules);
    }

    public function test_unknown_module_key_is_rejected(): void
    {
        $admin = $this->platformAdmin();
        $organization = Organization::factory()->create();

        $response = $this->actingAs($admin)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-modules",
            ['enabled_modules' => ['not_a_real_module']]
        );

        $response->assertUnprocessable();
    }

    public function test_leader_cannot_reach_assign_modules(): void
    {
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);

        $this->actingAs($leader)->postJson(
            "/api/platform/organizations/{$organization->id}/assign-modules",
            ['enabled_modules' => ['jw_calculators', 'majestic_acp']]
        )->assertForbidden();
    }
}
