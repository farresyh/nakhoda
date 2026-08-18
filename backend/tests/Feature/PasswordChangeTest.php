<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * docs/adr.md ADR-065 #5/#6 — the force-change-on-first-login companion:
 * a user whose must_change_password flag is set changes their own password
 * through this endpoint (clearing the flag), and the login response exposes
 * the flag so the frontend can route them to the change page.
 */
class PasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_changing_password_sets_the_new_password_and_clears_the_flag(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-horse'), 'must_change_password' => true, 'status' => 'active']);

        $response = $this->actingAs($user)->postJson('/api/change-password', [
            'current_password' => 'correct-horse',
            'new_password' => 'brand-new-pass',
            'new_password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertOk();
        $response->assertJsonPath('user.must_change_password', false);

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('brand-new-pass', $user->password));
    }

    public function test_changing_password_rejects_a_wrong_current_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-horse'), 'must_change_password' => true, 'status' => 'active']);

        $response = $this->actingAs($user)->postJson('/api/change-password', [
            'current_password' => 'wrong-password',
            'new_password' => 'brand-new-pass',
            'new_password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertUnprocessable();
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertFalse(Hash::check('brand-new-pass', $user->fresh()->password));
    }

    public function test_changing_password_rejects_a_too_short_new_password(): void
    {
        $user = User::factory()->create(['password' => Hash::make('correct-horse'), 'must_change_password' => true, 'status' => 'active']);

        $response = $this->actingAs($user)->postJson('/api/change-password', [
            'current_password' => 'correct-horse',
            'new_password' => 'short',
            'new_password_confirmation' => 'short',
        ]);

        $response->assertUnprocessable();
    }

    public function test_login_response_exposes_the_must_change_password_flag(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('correct-horse'),
            'must_change_password' => true,
            'status' => 'active',
        ]);

        // Sanctum's stateful session middleware only starts the session when
        // the Referer/Origin host matches SANCTUM_STATEFUL_DOMAINS — needed
        // here because login() (unlike actingAs() routes) has no $request->user()
        // yet to trigger the stateful branch.
        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'correct-horse',
        ], ['Referer' => 'http://localhost:3000', 'Origin' => 'http://localhost:3000']);

        $response->assertOk();
        $response->assertJsonPath('user.must_change_password', true);
    }

    public function test_change_password_requires_an_authenticated_session(): void
    {
        $response = $this->postJson('/api/change-password', [
            'current_password' => 'irrelevant',
            'new_password' => 'brand-new-pass',
            'new_password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertUnauthorized();
    }
}
