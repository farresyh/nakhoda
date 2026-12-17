<?php

namespace Tests\Feature;

use App\Http\Middleware\SyncBrowserSessionIndicator;
use App\Models\Organization;
use App\Models\PaidSubscriptionAccessEvent as Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OrganizationSignInNoticeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'synthetic-password';

    private const EXPIRED = 'Your agency’s subscription has expired.';

    private const SUSPENDED = 'Your agency’s access has been suspended.';

    private const HELP = 'Contact Nakhoda Support for help.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->parse('2026-12-17 12:00:00 Asia/Kuala_Lumpur'));
        config(['sanctum.stateful' => ['localhost:3000'], 'billing.paid_subscription_expiry_enabled' => true]);
    }

    private function org(): Organization
    {
        return Organization::factory()->create(['status' => 'inactive', 'subscription_status' => 'active', 'tier' => '1']);
    }

    private function member(Organization $org, string $role): User
    {
        return User::factory()->create(['role' => $role, 'status' => 'active', 'organization_id' => $org->id, 'password' => self::PASSWORD]);
    }

    private function period(Organization $org, string $start, string $end, string $tier = '1'): void
    {
        $org->subscriptionPayments()->create(['period_start' => $start, 'period_end' => $end, 'tier_at_payment' => $tier, 'amount' => '100.00']);
    }

    private function event(Organization $org, string $action): void
    {
        Event::create(['organization_id' => $org->id, 'action' => $action, 'as_of' => '2026-12-17', 'paid_through' => '2026-12-16']);
    }

    private function spa(string $session = ''): self
    {
        Auth::forgetGuards();
        Auth::shouldUse('web');
        app('session')->driver()->flush();

        return $this->withCredentials()->withHeader('Origin', 'http://localhost:3000')
            ->withCookie(config('session.cookie'), $session);
    }

    private function submit(User $user, string $password = self::PASSWORD, string $session = ''): TestResponse
    {
        return $this->spa($session)->postJson('/api/login', ['email' => $user->email, 'password' => $password]);
    }

    public static function members(): array
    {
        return [
            ['leader', 'Access to Nakhoda is paused. Contact Nakhoda Support to renew. Access will be restored once your renewal payment is recorded for the current period.'],
            ['agent', 'Access to Nakhoda is paused. Please contact your agency leader about renewing the subscription.'],
        ];
    }

    #[DataProvider('members')]
    public function test_only_checked_credentials_get_their_own_notice_without_establishing_a_session(string $role, string $body): void
    {
        $org = $this->org();
        $this->period($org, '2026-11-17', '2026-12-16');
        $this->event($org, Event::EXPIRED);
        $user = $this->member($org, $role);
        $response = $this->submit($user)->assertForbidden()->assertExactJson([
            'message' => self::EXPIRED.' '.$body, 'sign_in_notice' => ['title' => self::EXPIRED, 'body' => $body],
        ])->assertCookieMissing(SyncBrowserSessionIndicator::COOKIE);
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->assertGuest('web');
        $this->assertNull($user->fresh()->last_login_at);
        $this->spa($response->getCookie(config('session.cookie'))->getValue())->getJson('/api/me')->assertUnauthorized();
    }

    public static function genericCases(): array
    {
        return [['untracked'], ['trial'], ['manual-after-expiry'], ['conflicting'], ['current'], ['flag-off']];
    }

    #[DataProvider('genericCases')]
    public function test_unattributed_manual_or_unconfirmed_suspensions_never_request_payment(string $case): void
    {
        $org = $this->org();
        $this->period($org, '2026-11-17', '2026-12-16');
        if ($case !== 'untracked' && $case !== 'trial') {
            $this->event($org, Event::EXPIRED);
        }
        match ($case) {
            'manual-after-expiry' => $this->event($org, Event::MANUAL_SUSPENDED),
            'current' => $this->period($org, '2026-12-17', '2027-01-16'),
            'conflicting' => $this->period($org, '2026-11-17', '2026-12-16', '2'),
            'trial' => $org->update(['subscription_status' => 'trial']),
            'flag-off' => config(['billing.paid_subscription_expiry_enabled' => false]),
            default => null,
        };
        $this->submit($this->member($org, 'agent'))->assertForbidden()->assertExactJson([
            'message' => self::SUSPENDED.' '.self::HELP, 'sign_in_notice' => ['title' => self::SUSPENDED, 'body' => self::HELP],
        ]);
        $this->assertGuest('web');
    }

    public function test_bad_credentials_and_individual_deactivation_never_get_an_organization_notice(): void
    {
        $org = $this->org();
        $this->period($org, '2026-11-17', '2026-12-16');
        $this->event($org, Event::EXPIRED);
        $user = $this->member($org, 'leader');
        $bad = $this->submit($user, 'wrong-fixture-password')->assertUnprocessable()->assertJsonMissingPath('sign_in_notice');
        $this->spa()->postJson('/api/login', ['email' => 'unknown@example.test', 'password' => self::PASSWORD])->assertExactJson($bad->json());
        $user->update(['status' => 'inactive']);
        $this->submit($user)->assertUnprocessable()->assertJsonPath('errors.email.0', 'This account has been deactivated.')->assertJsonMissingPath('sign_in_notice');
        $this->assertGuest('web');
    }

    public function test_verified_blocked_login_clears_a_preexisting_browser_session(): void
    {
        $active = $this->member(Organization::factory()->create(), 'leader');
        $session = $this->submit($active)->assertOk()->getCookie(config('session.cookie'))->getValue();
        $this->withCookie(SyncBrowserSessionIndicator::COOKIE, '1');
        $this->submit($this->member($this->org(), 'agent'), self::PASSWORD, $session)
            ->assertForbidden()->assertCookieExpired(SyncBrowserSessionIndicator::COOKIE);
        $this->spa($session)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_current_paid_renewal_restores_sign_in_without_a_stale_notice(): void
    {
        $org = $this->org();
        $this->period($org, '2026-11-17', '2026-12-16');
        $this->event($org, Event::EXPIRED);
        $user = $this->member($org, 'leader');
        $this->submit($user)->assertForbidden();
        $this->period($org, '2026-12-17', '2027-01-16');
        $this->artisan('platform:reconcile-paid-subscriptions', ['--apply' => true])->assertSuccessful();
        $this->submit($user)->assertOk()->assertJsonPath('user.id', $user->id)->assertJsonMissingPath('sign_in_notice');
    }
}
