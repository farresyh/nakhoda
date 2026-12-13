<?php

namespace Tests\Feature;

use App\Mail\ResetPasswordMail;
use App\Models\Organization;
use App\Models\User;
use App\Services\AccountCredentials;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class CredentialDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_HOST = 'localhost:3000';

    private function admin(): User
    {
        return User::factory()->create(['role' => 'platform_admin', 'organization_id' => null, 'status' => 'active']);
    }

    private function leader(Organization $organization): User
    {
        return User::factory()->create(['organization_id' => $organization->id, 'role' => 'leader', 'status' => 'active']);
    }

    public function test_creating_an_organization_emails_an_invitation_but_returns_no_credentials(): void
    {
        Mail::fake();

        $response = $this->actingAs($this->admin())->postJson('/api/platform/organizations', [
            'name' => 'Synthetic Agency',
            'code' => 'syn-invite',
            'leader_name' => 'Synthetic Leader',
            'leader_email' => 'leader@onboarding.example.test',
            'trial_duration_days' => 14,
        ]);

        $response->assertCreated()->assertJsonPath('credential_delivery', ['kind' => 'invitation', 'status' => 'sent'])
            ->assertJsonMissingPath('temporary_password')->assertJsonMissingPath('leader.password')
            ->assertJsonPath('leader.must_change_password', true);
        $leader = User::query()->findOrFail($response->json('leader.id'));
        Mail::assertSent(ResetPasswordMail::class, function (ResetPasswordMail $mail) use ($leader, $response) {
            $record = DB::table('password_reset_tokens')->where('email', $leader->email)->firstOrFail();

            return $mail->hasTo($leader->email) && $mail->kind === 'invitation'
                && Hash::check($mail->token, $record->token)
                && ! str_contains($response->getContent(), $mail->token)
                && str_contains($mail->content()->with['resetUrl'], '/reset-password?')
                && ! str_contains($mail->render(), 'Temporary password');
        });
    }

    public function test_agent_invitation_is_single_use_and_enables_the_account_only_after_setting_a_password(): void
    {
        Mail::fake();
        $organization = Organization::factory()->create();
        $response = $this->actingAs($this->leader($organization))->postJson('/api/leader/agents', [
            'name' => 'Synthetic Agent',
            'email' => 'agent@onboarding.example.test',
        ]);
        $response->assertCreated()->assertJsonPath('credential_delivery.status', 'sent')
            ->assertJsonMissingPath('temporary_password')->assertJsonPath('agent.must_change_password', true);
        $agent = User::query()->findOrFail($response->json('agent.id'));
        $token = Mail::sent(ResetPasswordMail::class)->sole()->token;
        $input = [
            'token' => $token, 'email' => $agent->email,
            'password' => 'synthetic-final-password',
            'password_confirmation' => 'synthetic-final-password',
        ];

        $this->postJson('/api/reset-password', $input)->assertOk();
        $agent->refresh();
        $this->assertFalse($agent->must_change_password);
        $this->assertTrue(Hash::check('synthetic-final-password', $agent->password));
        $this->assertSame(1, $agent->credential_version);
        $this->postJson('/api/reset-password', $input)->assertUnprocessable();
        $this->assertSame(1, $agent->fresh()->credential_version);
    }

    public function test_pending_user_can_retry_setup_with_a_new_password_without_losing_the_link(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'pending@onboarding.example.test',
            'must_change_password' => true,
            'password' => 'synthetic-temporary-password',
        ]);

        $this->postJson('/api/forgot-password', ['email' => $user->email])->assertOk();
        $link = ['email' => $user->email, 'token' => Mail::sent(ResetPasswordMail::class)->sole()->token];
        $this->postJson('/api/reset-password', $link + [
            'password' => 'synthetic-temporary-password',
            'password_confirmation' => 'synthetic-temporary-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue($user->fresh()->must_change_password);
        $this->assertSame(0, $user->fresh()->credential_version);

        $this->postJson('/api/reset-password', $link + [
            'password' => 'synthetic-chosen-password',
            'password_confirmation' => 'synthetic-chosen-password',
        ])->assertOk();
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertSame(1, $user->fresh()->credential_version);
    }

    public function test_resend_waits_then_replaces_the_previous_link_and_retains_expiration(): void
    {
        Mail::fake();
        $organization = Organization::factory()->create();
        $leader = $this->leader($organization);
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent']);
        $target = "/api/leader/agents/{$agent->id}/reset-password";

        $this->actingAs($leader)->postJson($target)->assertOk()->assertJsonPath('credential_delivery.status', 'sent');
        $first = Mail::sent(ResetPasswordMail::class)->sole()->token;
        $this->postJson($target)->assertOk()->assertJsonPath('credential_delivery.status', 'throttled');
        Mail::assertSent(ResetPasswordMail::class, 1);

        $this->travel(61)->seconds();
        $this->postJson($target)->assertOk()->assertJsonPath('credential_delivery.status', 'sent');
        $second = Mail::sent(ResetPasswordMail::class)->last()->token;
        $this->assertFalse(Password::tokenExists($agent, $first));
        $this->assertTrue(Password::tokenExists($agent, $second));
        $this->travel(61)->minutes();
        $this->assertFalse(Password::tokenExists($agent, $second));
    }

    public function test_platform_operator_can_send_a_reset_without_disrupting_existing_access(): void
    {
        Mail::fake();
        $leader = $this->leader(Organization::factory()->create());
        $oldHash = $leader->password;

        $this->actingAs($this->admin())->postJson("/api/platform/users/{$leader->id}/reset-password")
            ->assertOk()->assertJsonPath('credential_delivery', ['kind' => 'reset', 'status' => 'sent'])
            ->assertJsonMissingPath('temporary_password');
        $this->assertSame($oldHash, $leader->fresh()->password);
        $this->assertSame(0, $leader->fresh()->credential_version);
        $this->assertFalse($leader->fresh()->must_change_password);
        Mail::assertSent(ResetPasswordMail::class, fn (ResetPasswordMail $mail) => $mail->hasTo($leader->email));
    }

    public function test_transport_failure_is_reported_without_rolling_back_the_new_account(): void
    {
        Mail::shouldReceive('mailer')->once()->andThrow(new RuntimeException('synthetic mail detail'));

        $response = $this->actingAs($this->admin())->postJson('/api/platform/organizations', [
            'name' => 'Synthetic Agency',
            'code' => 'syn-failure',
            'leader_name' => 'Synthetic Leader',
            'leader_email' => 'leader@onboarding.example.test',
            'trial_duration_days' => 14,
        ]);

        $response->assertCreated()->assertJsonPath('credential_delivery.status', 'unavailable')
            ->assertJsonMissingPath('temporary_password');
        $leader = User::query()->findOrFail($response->json('leader.id'));
        $this->assertTrue($leader->must_change_password);
        $this->assertDatabaseHas('organizations', ['id' => $leader->organization_id]);
        $this->assertStringNotContainsString('synthetic mail detail', $response->getContent());
    }

    public function test_secret_delivery_does_not_use_the_log_transport(): void
    {
        config(['mail.default' => 'log']);
        Mail::fake();
        $leader = $this->leader(Organization::factory()->create());
        $this->actingAs($this->admin())->postJson("/api/platform/users/{$leader->id}/reset-password")
            ->assertOk()->assertJsonPath('credential_delivery.status', 'unavailable');
        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $leader->email]);
    }

    public function test_changing_a_recipient_address_clears_the_old_address_link(): void
    {
        Mail::fake();
        $organization = Organization::factory()->create();
        $agent = User::factory()->create(['organization_id' => $organization->id, 'role' => 'agent']);
        $this->actingAs($this->leader($organization))->postJson("/api/leader/agents/{$agent->id}/reset-password")
            ->assertOk();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $agent->email]);

        $this->putJson("/api/leader/agents/{$agent->id}", ['email' => 'new@onboarding.example.test'])->assertOk();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $agent->email]);
    }

    public function test_pending_password_keeps_only_minimal_session_info_and_change_available(): void
    {
        $organization = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $organization->id,
            'role' => 'agent',
            'status' => 'active',
            'must_change_password' => true,
            'password' => Hash::make('fixture-first-password'),
        ]);

        $this->actingAs($agent)->getJson('/api/me')->assertOk()->assertJsonPath('user.organization', null)
            ->assertJsonPath('user.must_change_password', true)->assertJsonMissingPath('user.credential_version');
        $this->getJson('/api/dashboard')->assertForbidden()->assertJsonPath('code', 'PASSWORD_CHANGE_REQUIRED');
        $this->putJson('/api/me', ['name' => 'Example Rename'])->assertForbidden();
        $this->postJson('/api/change-password', [
            'current_password' => 'fixture-first-password',
            'new_password' => 'fixture-final-password',
            'new_password_confirmation' => 'fixture-final-password',
        ])->assertOk()->assertJsonPath('user.must_change_password', false);
        $this->actingAs($agent->fresh())->getJson('/api/dashboard')->assertOk();
    }

    public function test_migration_era_session_stays_active_until_its_own_credentials_change(): void
    {
        $org = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $org->id,
            'role' => 'agent',
            'password' => 'fixture-current-password',
        ]);
        $other = User::factory()->create(['organization_id' => $org->id, 'role' => 'agent']);
        $legacy = $this->legacyBrowserSession($agent);
        $unrelated = $this->legacyBrowserSession($other);

        $this->spaBrowser($legacy)->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $agent->id)
            ->assertSessionMissing(AccountCredentials::SESSION_VERSION);

        // Change the version independently of the hash: this exercises the
        // middleware that handles old sessions, not Sanctum's hash check.
        $agent->forceFill(['credential_version' => 1])->save();
        $this->spaBrowser($legacy)->getJson('/api/me')->assertUnauthorized()
            ->assertJsonPath('message', 'Sign in again with your current password.');
        $this->spaBrowser($unrelated)->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $other->id);

        $newSession = $this->spaBrowser()->postJson('/api/login', [
            'email' => $agent->email,
            'password' => 'fixture-current-password',
        ])->assertOk()->assertSessionHas(AccountCredentials::SESSION_VERSION, 1)
            ->getCookie(config('session.cookie'));
        $this->assertNotNull($newSession);
        $this->spaBrowser($newSession->getValue())->getJson('/api/me')->assertOk()
            ->assertJsonPath('user.id', $agent->id);
    }

    public function test_password_change_keeps_the_rotated_browser_session_and_ends_the_other_session(): void
    {
        $org = Organization::factory()->create();
        $agent = User::factory()->create([
            'organization_id' => $org->id,
            'role' => 'agent',
            'must_change_password' => true,
            'password' => 'fixture-first-password',
        ]);
        $current = $this->legacyBrowserSession($agent);
        $otherDevice = $this->legacyBrowserSession($agent);
        foreach ([$current, $otherDevice] as $id) {
            $this->spaBrowser($id)->getJson('/api/me')->assertOk()
                ->assertJsonPath('user.must_change_password', true);
        }

        $rotated = $this->spaBrowser($current)->postJson('/api/change-password', [
            'current_password' => 'fixture-first-password',
            'new_password' => 'fixture-final-password',
            'new_password_confirmation' => 'fixture-final-password',
        ])->assertOk()->assertJsonPath('user.must_change_password', false)
            ->assertSessionHas(AccountCredentials::SESSION_VERSION, 1)
            ->getCookie(config('session.cookie'));
        $this->assertNotNull($rotated);
        $this->assertNotSame($current, $rotated->getValue());

        $this->spaBrowser($rotated->getValue())->getJson('/api/me')->assertOk()
            ->assertJsonPath('user.id', $agent->id)->assertJsonPath('user.must_change_password', false);
        $this->spaBrowser($otherDevice)->getJson('/api/me')->assertUnauthorized();
    }

    private function legacyBrowserSession(User $user): string
    {
        // A persisted pre-upgrade web session has a user ID, no version stamp.
        $session = clone app('session')->driver();
        $session->flush();
        $session->setId(null);
        $session->start();
        $session->put(Auth::guard('web')->getName(), $user->getKey());
        $session->save();

        return $session->getId();
    }

    private function spaBrowser(string $sessionId = ''): self
    {
        config(['sanctum.stateful' => [self::SPA_HOST]]);
        // Feature tests reuse these objects across requests; only the
        // session handler and cookies persist across real browser requests.
        Auth::forgetGuards();
        Auth::shouldUse('web');
        app('session')->driver()->flush();

        return $this->withCredentials()->withHeader('Origin', 'http://'.self::SPA_HOST)
            ->withCookie(config('session.cookie'), $sessionId);
    }
}
