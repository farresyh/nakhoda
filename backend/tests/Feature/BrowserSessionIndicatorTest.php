<?php

namespace Tests\Feature;

use App\Http\Middleware\SyncBrowserSessionIndicator;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class BrowserSessionIndicatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_activity_renews_both_cookies_and_explicit_logout_removes_the_hint(): void
    {
        $this->freezeSecond();
        config(['session.lifetime' => 120]);
        $user = User::factory()->create([
            'organization_id' => Organization::factory()->create()->id,
            'role' => 'agent', 'password' => 'synthetic-password',
        ]);
        $login = $this->spa()->postJson('/api/login', ['email' => $user->email, 'password' => 'synthetic-password'])->assertOk();
        $hint = $login->getCookie(SyncBrowserSessionIndicator::COOKIE);
        $session = $login->getCookie(config('session.cookie'));
        $this->assertNotNull($hint);
        $this->assertSame($session->getExpiresTime(), $hint->getExpiresTime());
        $this->assertTrue($hint->isHttpOnly());
        $this->assertSame($session->getPath(), $hint->getPath());
        $this->assertSame($session->getDomain(), $hint->getDomain());
        $this->assertSame($session->getSameSite(), $hint->getSameSite());
        $this->assertSame($session->isSecure(), $hint->isSecure());
        $this->travel(10)->minutes();
        // No incoming hint: active pre-upgrade sessions recover at /me.
        $me = $this->spa($session->getValue())->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $user->id);
        $fresh = $me->getCookie(SyncBrowserSessionIndicator::COOKIE);
        $this->assertGreaterThan($hint->getExpiresTime(), $fresh->getExpiresTime());
        $this->assertSame($me->getCookie(config('session.cookie'))->getExpiresTime(), $fresh->getExpiresTime());

        $this->spa($session->getValue())->withCookie(SyncBrowserSessionIndicator::COOKIE, '1')
            ->postJson('/api/logout')->assertNoContent()->assertCookieExpired(SyncBrowserSessionIndicator::COOKIE);
        $this->spa($session->getValue())->getJson('/api/me')->assertUnauthorized()->assertCookieExpired(SyncBrowserSessionIndicator::COOKIE);
    }

    public function test_an_organization_suspended_after_sign_in_loses_its_active_routing_hint(): void
    {
        $org = Organization::factory()->create();
        $user = User::factory()->create([
            'organization_id' => $org->id, 'role' => 'leader', 'password' => 'synthetic-password',
        ]);
        $login = $this->spa()->postJson('/api/login', ['email' => $user->email, 'password' => 'synthetic-password'])->assertOk();
        $sessionId = $login->getCookie(config('session.cookie'))->getValue();

        $org->update(['status' => 'suspended']);
        $this->spa($sessionId)->withCookie(SyncBrowserSessionIndicator::COOKIE, '1')
            ->getJson('/api/me')->assertForbidden()->assertCookieExpired(SyncBrowserSessionIndicator::COOKIE);
        $this->spa($sessionId)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_anonymous_caller_gets_no_hint_and_expire_on_close_policy_is_preserved(): void
    {
        config(['session.expire_on_close' => true]);
        $this->spa()->getJson('/api/me')->assertUnauthorized()->assertCookieMissing(SyncBrowserSessionIndicator::COOKIE);
        $user = User::factory()->create(['role' => 'platform_admin', 'organization_id' => null, 'password' => 'synthetic-password']);
        $login = $this->spa()->postJson('/api/login', ['email' => $user->email, 'password' => 'synthetic-password'])->assertOk();
        foreach ([config('session.cookie'), SyncBrowserSessionIndicator::COOKIE] as $name) {
            $this->assertSame(0, $login->getCookie($name)->getExpiresTime());
        }
    }

    private function spa(string $sessionId = ''): self
    {
        config(['sanctum.stateful' => ['localhost:3000']]);
        Auth::forgetGuards();
        Auth::shouldUse('web');
        app('session')->driver()->flush();

        return $this->withCredentials()->withHeader('Origin', 'http://localhost:3000')
            ->withCookie(config('session.cookie'), $sessionId);
    }
}
