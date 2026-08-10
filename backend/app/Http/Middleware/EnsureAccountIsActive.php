<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\AuthController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * AUTH-4: a leader can deactivate an agent without deleting records. That must
 * also kill any session the agent already has open elsewhere — checking
 * status only at login time isn't enough. Applied to every authenticated route.
 *
 * docs/adr.md ADR-044 #6/#8 — a platform admin's "Suspend Account" button
 * sets organizations.status, not users.status; a leader/agent whose own
 * account is still individually 'active' must still be kicked out when their
 * ORG is suspended, same kill-existing-session treatment as the per-user
 * case above. platform_admin has organization_id=null, so this check is
 * skipped for that role entirely — there's no org to be suspended.
 */
class EnsureAccountIsActive
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            $this->forceLogout($request);

            abort(403, 'This account has been deactivated.');
        }

        if ($user && $user->organization_id && $user->organization?->status !== 'active') {
            $this->forceLogout($request);

            abort(403, 'This organization has been suspended.');
        }

        return $next($request);
    }

    private function forceLogout(Request $request): void
    {
        Auth::guard('web')->logout();

        // Sanctum only attaches a session store when the request is
        // recognized as stateful (Origin/Referer matches
        // SANCTUM_STATEFUL_DOMAINS) — normally always true for a real
        // browser request via the Next.js proxy (ADR-003), but not
        // guaranteed for every caller, so guard rather than 500 here.
        if ($request->hasSession()) {
            $request->session()->invalidate();
        }

        Cookie::queue(Cookie::forget(AuthController::AUTH_INDICATOR_COOKIE));
    }
}
