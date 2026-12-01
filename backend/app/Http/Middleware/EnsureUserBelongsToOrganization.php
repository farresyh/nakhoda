<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces that tenant-scoped endpoints can only be called by accounts
 * bound to an organization (leader or agent). Platform admins have
 * organization_id = null (ADR-044), which causes OrganizationScope to no-op;
 * without this gate they could leak cross-tenant rows or trigger null-org 500s.
 */
class EnsureUserBelongsToOrganization
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || $request->user()->organization_id === null) {
            abort(403, 'This action requires an organization account.');
        }

        return $next($request);
    }
}
