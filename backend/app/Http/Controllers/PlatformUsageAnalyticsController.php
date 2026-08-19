<?php

namespace App\Http\Controllers;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Services\LlmCostEstimator;
use App\Services\UsageService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * docs/adr.md ADR-069 #2 — Platform Admin "Usage Analytics" page. Cross-org
 * equivalent of UsageController::leaderIndex() (ADR-032 #2), but for an
 * explicit date-range rather than the calendar-month-reset window
 * quota-enforcement uses, and across every organization at once rather than
 * the caller's own org.
 *
 * No OrganizationScope bypass needed here: Organization itself carries no
 * such scope (ADR-044 #2's own note — it IS the tenant boundary), and every
 * UsageService query already filters by organization_id explicitly, so it
 * reads correctly regardless of the calling platform_admin's own
 * organization_id (null) — see OrganizationScope::apply()'s own
 * auth()->user()->organization_id check, which simply no-ops for a
 * platform_admin.
 */
class PlatformUsageAnalyticsController extends Controller
{
    public function __construct(
        private readonly UsageService $usage,
        private readonly LlmCostEstimator $costEstimator,
    ) {}

    /**
     * Cross-org summary table — one row per organization, chat + roleplay
     * count for the requested range. Defaults to the last 30 days when no
     * range is given (trial orgs run ~7/14/30-day windows starting
     * mid-month, so "this calendar month" would be the wrong default here).
     */
    public function index(Request $request)
    {
        [$from, $to] = $this->resolveRange($request);

        $organizations = Organization::query()
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'tier', 'subscription_status', 'created_at']);

        $rows = $organizations->map(fn (Organization $organization) => [
            'organization_id' => $organization->id,
            'name' => $organization->name,
            'code' => $organization->code,
            'tier' => $organization->tier,
            'subscription_status' => $organization->subscription_status,
            'created_at' => $organization->created_at,
            'chat_count' => $this->usage->orgUsageInRange($organization, 'chat', $from, $to),
            'roleplay_count' => $this->usage->orgUsageInRange($organization, 'roleplay', $from, $to),
            'estimated_cost_usd' => $this->estimatedCost($organization, $from, $to),
        ]);

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'organizations' => $rows,
        ]);
    }

    /**
     * Per-agent drill-down for one organization, both pools, same range
     * shape as index(). Mirrors UsageController::leaderIndex()'s
     * per-pool { ...poolStatus-like counts, users } shape, minus the
     * status/limit fields — a report has no "blocked at 100%" concept.
     */
    public function show(Request $request, Organization $organization)
    {
        [$from, $to] = $this->resolveRange($request);

        $pools = collect(UsageService::POOLS)->mapWithKeys(fn (string $pool) => [
            $pool => [
                'used' => $this->usage->orgUsageInRange($organization, $pool, $from, $to),
                'users' => $this->usage->userBreakdownInRange($organization, $pool, $from, $to),
            ],
        ]);

        return response()->json([
            'organization' => $organization->only(['id', 'name', 'code', 'tier']),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'pools' => $pools,
        ]);
    }

    // docs/adr.md ADR-069 #5/#6 — estimate only, from our own logged
    // tokens/duration against config/llm-rates.php, computed at
    // report-time. Loads every log row for the org+range into memory to
    // sum via LlmCostEstimator — fine at this org/message volume (same
    // "trivial at 10 org/~200 agent scale" reasoning ADR-029 #5 already
    // applied to the plain COUNT() queries elsewhere in this file.
    private function estimatedCost(Organization $organization, Carbon $from, Carbon $to): float
    {
        $logs = LlmUsageLog::where('organization_id', $organization->id)
            ->whereBetween('created_at', [$from, $to])
            ->get();

        return round($this->costEstimator->estimateTotal($logs), 4);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveRange(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? Carbon::parse($data['to'])->endOfDay() : Carbon::now();
        $from = isset($data['from']) ? Carbon::parse($data['from'])->startOfDay() : $to->copy()->subDays(30)->startOfDay();

        return [$from, $to];
    }
}
