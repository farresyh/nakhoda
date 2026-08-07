<?php

namespace App\Http\Controllers;

use App\Services\UsageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-029/ADR-032. Agent+leader accessible — completion.ts
 * (chat) calls this before the gatekeeper runs; RoleplaySessionController
 * calls UsageService directly in-process instead of hitting this route
 * (no reason for Laravel to make an HTTP call to itself).
 */
class UsageController extends Controller
{
    public function check(Request $request, UsageService $usage)
    {
        $data = $request->validate([
            'pool' => ['required', Rule::in(UsageService::POOLS)],
        ]);

        $organization = $request->user()->organization;

        if ($usage->isBypassed($organization)) {
            return response()->json([
                'pool' => $data['pool'],
                'status' => 'ok',
                'used' => 0,
                'limit' => null,
                'bypassed' => true,
            ]);
        }

        return response()->json([
            ...$usage->evaluateAndNotify($organization, $data['pool'], $request->user()),
            'bypassed' => false,
        ]);
    }

    /**
     * ADR-032 #2 — leader-only, the full picture behind the plain
     * ok/warning/blocked status agents see: both pools' status plus a
     * per-user breakdown table (the same numbers the fair-use alert acts
     * on, made visible directly rather than only found out about via a
     * notification — includes the leader's own usage, not just agents',
     * since chat/roleplay have no role restriction). ADR-029 #9's "no
     * exact numbers to agents" rule is about the agent-facing surface
     * only — this route is leader-only.
     */
    public function leaderIndex(Request $request, UsageService $usage)
    {
        $organization = $request->user()->organization;
        $bypassed = $usage->isBypassed($organization);

        $pools = collect(UsageService::POOLS)->mapWithKeys(fn (string $pool) => [
            $pool => [
                ...$usage->poolStatus($organization, $pool),
                'users' => $usage->userBreakdown($organization, $pool),
            ],
        ]);

        return response()->json([
            'tier' => $organization->tier,
            'bypassed' => $bypassed,
            'reset_at' => $usage->currentPeriodEnd()->toIso8601String(),
            'pools' => $pools,
        ]);
    }
}
