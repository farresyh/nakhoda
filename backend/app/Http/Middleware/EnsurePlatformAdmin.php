<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * docs/adr.md ADR-044 #2. Register on every route under /api/platform/*
 * only — this is the sole gate on the sole surface allowed to read/write
 * across organizations (OrganizationScope bypass lives in the controllers
 * behind this middleware, never anywhere else, ADR-044 #2/AGENTS.md's
 * tenant-isolation rule).
 */
class EnsurePlatformAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! $request->user()->isPlatformAdmin()) {
            abort(403, 'This action is restricted to platform admin accounts.');
        }

        return $next($request);
    }
}
