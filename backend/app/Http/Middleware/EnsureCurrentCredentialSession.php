<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Auth\AuthController;
use App\Services\AccountCredentials;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** ADR-111: invalidate a changed user's old sessions, not other users' sessions. */
final class EnsureCurrentCredentialSession
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->hasSession() && $request->user() &&
            (int) $request->session()->get(AccountCredentials::SESSION_VERSION, 0) !== (int) $request->user()->credential_version) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            Cookie::queue(Cookie::forget(AuthController::AUTH_INDICATOR_COOKIE));

            return response()->json(['message' => 'Sign in again with your current password.'], 401);
        }

        return $next($request);
    }
}
