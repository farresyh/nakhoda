<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ADR-048 companion piece — real save for /profile (PUT /api/me), replacing
 * the old TailAdmin scaffold's console.log stub. Name only, see
 * AuthController::update()'s doc comment for why email/role/org are excluded.
 */
class ProfileUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_update_own_name(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
            'name' => 'Old Name',
        ]);

        $response = $this->actingAs($user)->putJson('/api/me', ['name' => 'New Name']);

        $response->assertOk();
        $response->assertJsonPath('user.name', 'New Name');
        $this->assertSame('New Name', $user->fresh()->name);
    }

    public function test_name_is_required(): void
    {
        $organization = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->putJson('/api/me', ['name' => ''])
            ->assertUnprocessable();
    }

    public function test_guest_cannot_update_profile(): void
    {
        $this->putJson('/api/me', ['name' => 'New Name'])->assertUnauthorized();
    }
}
