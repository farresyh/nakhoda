<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * AUTH-2: restricts Leader/Admin routes to authorised leader accounts.
 * Register on every route group under /api/leader/*.
 */
class EnsureUserIsLeader
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->isLeader()) {
            abort(403, 'This action is restricted to leader accounts.');
        }

        return $next($request);
    }
}
