<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** Mirror the web session's routing hint. This cookie never authorizes a request. */
final class SyncBrowserSessionIndicator
{
    public const COOKIE = 'nakhoda_authed';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Stateless API callers have no browser session or hint to maintain.
        if (! $request->hasSession()) {
            return $response;
        }

        // Inspect the web guard's *final* session, after login, logout and
        // revocation. Do not mint a hint for API tokens or anonymous sessions.
        $guard = Auth::guard('web');
        if ($request->session()->has($guard->getName()) && $guard->check()) {
            $minutes = config('session.expire_on_close') ? 0 : (int) config('session.lifetime');
            $cookie = Cookie::make(self::COOKIE, '1', $minutes);
        } elseif ($request->cookies->has(self::COOKIE)) {
            $cookie = Cookie::forget(self::COOKIE);
        } else {
            return $response;
        }

        // CookieJar inherits the session's domain, path, secure and same-site
        // settings. Remain HttpOnly and mirror optional browser partitioning.
        $response->headers->setCookie($cookie->withPartitioned((bool) config('session.partitioned')));

        return $response;
    }
}
