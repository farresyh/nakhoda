<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security Slice 6 MEDIUM fix (docs/progress.md Phase 9 Slice 6 finding #1):
 * /api/llm-credentials was gated only by auth:sanctum, which is satisfied
 * identically whether the request came from Next.js's backendFetch() (the
 * only intended caller, per ADR-035 #1/#2) or from any authenticated user's
 * own browser calling the same same-origin path directly — Sanctum's cookie
 * auth can't tell those apart, so any authenticated org member (including
 * agents) could previously call this route themselves and read their org's
 * plaintext decrypted BYOK key straight out of the JSON response.
 *
 * Requires a shared secret (INTERNAL_API_SECRET, known only to the backend
 * and to Next.js's server-side backendFetch() — never shipped to the
 * browser) on top of the existing Sanctum session check. A browser request
 * has a valid session cookie but never this header, so it 403s here before
 * reaching the controller.
 */
class EnsureRequestIsInternal
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('internal.api_secret');

        if (! $expected || ! hash_equals((string) $expected, (string) $request->header('X-Internal-Api-Secret'))) {
            abort(403, 'This endpoint is only callable server-to-server.');
        }

        return $next($request);
    }
}
