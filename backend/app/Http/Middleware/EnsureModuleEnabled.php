<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * docs/adr.md ADR-046 #1 / ADR-049 #1. Reusable gate for any
 * App\Support\FeatureModules key — register as `module:<key>` on a route
 * group. Faraid is the first backend consumer; jw_calculators has never
 * needed this (client-side-only, sidebar-visibility gating was enough,
 * ADR-046 #6) but Faraid is server-authoritative so the API itself must
 * refuse a non-enabled org, not just hide the nav link.
 */
class EnsureModuleEnabled
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $module): Response
    {
        $enabledModules = $request->user()?->organization?->enabled_modules ?? [];

        abort_unless(in_array($module, $enabledModules, true), 403, 'This module is not enabled for your organization.');

        return $next($request);
    }
}
