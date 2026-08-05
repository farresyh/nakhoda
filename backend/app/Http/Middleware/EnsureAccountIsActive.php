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
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            Cookie::queue(Cookie::forget(AuthController::AUTH_INDICATOR_COOKIE));

            abort(403, 'This account has been deactivated.');
        }

        return $next($request);
    }
}
