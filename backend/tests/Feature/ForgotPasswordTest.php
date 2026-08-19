<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * docs/adr.md ADR-068 — self-service forgot-password (reset-link via email),
 * built on Laravel's own password-broker (previously dead code, never wired
 * to a route).
 */
class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_a_reset_link_for_a_registered_email(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'agent@example.com']);

        $response = $this->postJson('/api/forgot-password', ['email' => 'agent@example.com']);

        $response->assertOk();
        Mail::assertSent(ResetPasswordMail::class, fn ($mail) => $mail->hasTo($user->email));
    }

    // ADR-068 #4 — the response must not reveal whether the email exists.
    public function test_forgot_password_returns_the_same_generic_response_for_an_unregistered_email(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com']);

        $response->assertOk();
        $response->assertJsonPath('message', 'If that email is registered, a password reset link has been sent.');
        Mail::assertNothingSent();
    }

    public function test_forgot_password_request_is_rate_limited(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'agent@example.com']);

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/forgot-password', ['email' => 'agent@example.com'])->assertOk();
        }

        $this->postJson('/api/forgot-password', ['email' => 'agent@example.com'])
            ->assertStatus(429);
    }

    public function test_reset_password_sets_the_new_password_and_clears_the_must_change_password_flag(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'agent@example.com',
            'password' => Hash::make('old-password'),
            'must_change_password' => true,
        ]);

        $this->postJson('/api/forgot-password', ['email' => 'agent@example.com'])->assertOk();

        $token = null;
        Mail::assertSent(ResetPasswordMail::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return true;
        });

        $response = $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'agent@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertOk();

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('brand-new-pass', $user->password));
    }

    public function test_reset_password_rejects_an_invalid_token(): void
    {
        $user = User::factory()->create(['email' => 'agent@example.com']);

        $response = $this->postJson('/api/reset-password', [
            'token' => 'not-a-real-token',
            'email' => 'agent@example.com',
            'password' => 'brand-new-pass',
            'password_confirmation' => 'brand-new-pass',
        ]);

        $response->assertUnprocessable();
        $this->assertFalse(Hash::check('brand-new-pass', $user->fresh()->password));
    }

    public function test_reset_password_rejects_a_too_short_new_password(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'agent@example.com']);

        $this->postJson('/api/forgot-password', ['email' => 'agent@example.com'])->assertOk();

        $token = null;
        Mail::assertSent(ResetPasswordMail::class, function ($mail) use (&$token) {
            $token = $mail->token;

            return true;
        });

        $response = $this->postJson('/api/reset-password', [
            'token' => $token,
            'email' => 'agent@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertUnprocessable();
    }
}
