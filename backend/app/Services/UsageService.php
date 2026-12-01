<?php

namespace App\Services;

use App\Models\Message;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\RoleplaySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * docs/adr.md ADR-029 #5-14, ADR-032. Usage is always derived from
 * COUNT() queries against messages/roleplay_sessions — never a separate
 * incrementing counter (ADR-029 #5, same "avoid two sources of truth"
 * principle as ADR-021). All thresholds/status math lives here, once
 * (ADR-032 #1) — callers (HTTP controllers, RoleplaySessionController)
 * read the computed status, never re-derive the 80%/100% math themselves.
 */
class UsageService
{
    public const POOLS = ['chat', 'roleplay'];

    public const FAIR_USE_ALERT_RATIO = 0.4;

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * ADR-032 #1 — {pool, used, limit, status}. status is 'ok' below 80%,
     * 'warning' from 80% up to (not including) 100%, 'blocked' at/over.
     */
    public function poolStatus(Organization $organization, string $pool): array
    {
        $used = $this->orgUsageThisMonth($organization, $pool);
        $limit = $this->limitFor($organization, $pool);

        return [
            'pool' => $pool,
            'used' => $used,
            'limit' => $limit,
            'status' => $this->statusFor($used, $limit),
        ];
    }

    public function orgUsageThisMonth(Organization $organization, string $pool): int
    {
        return $this->orgUsageInRange($organization, $pool, $this->currentPeriodStart(), $this->currentPeriodEnd());
    }

    public function agentUsageThisMonth(Organization $organization, string $pool, int $agentId): int
    {
        return $this->agentUsageInRange($organization, $pool, $agentId, $this->currentPeriodStart(), $this->currentPeriodEnd());
    }

    /**
     * docs/adr.md ADR-069 #2 — same derived-COUNT shape as
     * orgUsageThisMonth(), but for an explicit date range rather than the
     * calendar-month-reset window that method (and the quota-enforcement
     * call-sites that share it below) are pinned to. Platform Admin's
     * Usage Analytics page is the only caller — quota enforcement always
     * goes through orgUsageThisMonth()/agentUsageThisMonth(), never this
     * directly, so the 80%/100% threshold semantics never leak into a
     * report that has no such concept.
     */
    public function orgUsageInRange(Organization $organization, string $pool, Carbon $from, Carbon $to): int
    {
        if ($pool === 'chat') {
            return $this->baseQuery($organization, $pool, $from, $to)->count();
        }

        // docs/adr.md ADR-040 #12 — "Analyze a Recording" folds into the
        // same roleplay pool rather than a third quota dimension, so the
        // roleplay count is now two tables summed, not one.
        return $this->roleplaySessionQuery($organization, $from, $to)->count()
            + $this->recordingAnalysisQuery($organization, $from, $to)->count();
    }

    public function agentUsageInRange(Organization $organization, string $pool, int $agentId, Carbon $from, Carbon $to): int
    {
        if ($pool === 'chat') {
            return $this->scopeToAgent($this->baseQuery($organization, $pool, $from, $to), $agentId)->count();
        }

        return $this->roleplaySessionQuery($organization, $from, $to)->where('agent_id', $agentId)->count()
            + $this->recordingAnalysisQuery($organization, $from, $to)->where('agent_id', $agentId)->count();
    }

    /**
     * ADR-032 #2/#7 — one row per active user with their own count this
     * month, for the leader Usage page's breakdown table. Deliberately
     * per-pool, not merged into one combined number (ADR-029 #6/ADR-032
     * #7). Covers every active user in the org, not just role=agent —
     * chat/roleplay have no role restriction (any authenticated user can
     * use them), so a leader's own usage genuinely counts against the same
     * org pool and must show up here too, not just in the org total.
     * Unlike `AgentController::index()` (Team management, which is
     * deliberately agent-only — that screen manages subordinate accounts,
     * a different concern), this one has no reason to exclude leaders.
     */
    public function userBreakdown(Organization $organization, string $pool): Collection
    {
        return $this->userBreakdownInRange($organization, $pool, $this->currentPeriodStart(), $this->currentPeriodEnd());
    }

    // docs/adr.md ADR-069 #2 — range variant of userBreakdown(), same
    // reasoning as orgUsageInRange() above.
    public function userBreakdownInRange(Organization $organization, string $pool, Carbon $from, Carbon $to): Collection
    {
        return User::where('organization_id', $organization->id)
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(fn (User $user) => [
                'agent_id' => $user->id,
                'name' => $user->name,
                'role' => $user->role,
                'used' => $this->agentUsageInRange($organization, $pool, $user->id, $from, $to),
            ]);
    }

    /**
     * ADR-032 #4 — the single entry point every enforcement call-site uses
     * instead of calling poolStatus() directly: computes the pool status
     * AND fires the org-level 80% warning / this-agent's 40% fair-use
     * alert as a side effect, each deduped against `notifications` by
     * calendar month (no new column, ADR-032 #4) rather than re-querying
     * every agent on every call — only the acting agent's own share is
     * checked here, since that's the only count this request could have
     * just pushed over the line.
     */
    public function evaluateAndNotify(Organization $organization, string $pool, User $actingAgent): array
    {
        $status = $this->poolStatus($organization, $pool);

        if (in_array($status['status'], ['warning', 'blocked'], true)) {
            $this->notifyOrgThresholdOnce($organization, $pool);
        }

        // docs/adr.md ADR-044 #11 — a null limit (tier=custom, "Unlimited")
        // has no meaningful ratio to alert on.
        if ($status['limit'] !== null && $status['limit'] > 0) {
            $agentUsed = $this->agentUsageThisMonth($organization, $pool, $actingAgent->id);
            if ($agentUsed / $status['limit'] >= self::FAIR_USE_ALERT_RATIO) {
                $this->notifyFairUseOnce($organization, $pool, $actingAgent);
            }
        }

        return $status;
    }

    private function notifyOrgThresholdOnce(Organization $organization, string $pool): void
    {
        $link = "/leader/usage?pool={$pool}";

        $alreadyNotified = Notification::where('organization_id', $organization->id)
            ->where('type', 'quota_warning')
            ->where('link', $link)
            ->where('created_at', '>=', $this->currentPeriodStart())
            ->exists();

        if ($alreadyNotified) {
            return;
        }

        $this->notifications->notifyLeaders(
            $organization,
            'quota_warning',
            'Monthly usage running high',
            ucfirst($pool)." usage has crossed 80% of this month's limit.",
            $link,
        );
    }

    private function notifyFairUseOnce(Organization $organization, string $pool, User $agent): void
    {
        $link = "/leader/usage?pool={$pool}&agent={$agent->id}";

        $alreadyNotified = Notification::where('organization_id', $organization->id)
            ->where('type', 'fair_use_alert')
            ->where('link', $link)
            ->where('created_at', '>=', $this->currentPeriodStart())
            ->exists();

        if ($alreadyNotified) {
            return;
        }

        $this->notifications->notifyLeaders(
            $organization,
            'fair_use_alert',
            'One agent is using a large share of the team pool',
            "{$agent->name} has used over ".(self::FAIR_USE_ALERT_RATIO * 100)."% of the team's monthly {$pool} pool by themselves this month.",
            $link,
        );
    }

    /**
     * ADR-029 #10 — BYOK orgs bypass usage-quota entirely (agent_limit
     * still applies elsewhere, untouched by this). organizations.llm_mode
     * is Phase 8 scope (docs/adr.md ADR-004 Consequence #6) and doesn't
     * exist as a column yet, so this always reads null/false today — no
     * org can be BYOK until that column lands, at which point this starts
     * working correctly with no change needed here.
     */
    public function isBypassed(Organization $organization): bool
    {
        return $organization->llm_mode === 'byok';
    }

    /**
     * docs/adr.md ADR-029 #7/#10, ADR-032 #8, ADR-040 #12 — shared roleplay
     * pool enforcement for both RoleplaySession creation and RecordingAnalysis
     * upload confirmation. BYOK orgs bypass entirely.
     */
    public function enforceRoleplayQuota(User $user): void
    {
        $organization = $user->organization;

        if ($this->isBypassed($organization)) {
            return;
        }

        $status = $this->evaluateAndNotify($organization, 'roleplay', $user);

        abort_if(
            $status['status'] === 'blocked',
            422,
            "Your team's monthly usage limit has been reached for this month. Please contact your leader."
        );
    }

    public function currentPeriodStart(): Carbon
    {
        return Carbon::now()->startOfMonth();
    }

    public function currentPeriodEnd(): Carbon
    {
        return Carbon::now()->startOfMonth()->addMonthNoOverflow();
    }

    private function limitFor(Organization $organization, string $pool): ?int
    {
        return $pool === 'chat' ? $organization->monthly_message_quota : $organization->monthly_roleplay_quota;
    }

    // docs/adr.md ADR-044 #11 — null (tier=custom, "Unlimited") always
    // reads 'ok', never blocked/warning; a numeric limit keeps the
    // pre-existing 80%/100% math unchanged.
    private function statusFor(int $used, ?int $limit): string
    {
        if ($limit === null) {
            return 'ok';
        }

        if ($limit <= 0 || $used >= $limit) {
            return 'blocked';
        }

        if ($used / $limit >= 0.8) {
            return 'warning';
        }

        return 'ok';
    }

    private function baseQuery(Organization $organization, string $pool, Carbon $from, Carbon $to): Builder
    {
        // ADR-029 #7 — only a genuinely LLM-generated turn counts.
        // gatekeeper_match is its own response_status precisely so it
        // never gets counted here (docs/adr.md ADR-032, the bug fixed
        // right before this service was written) — canned/blocked/
        // insufficient were already distinct values, never 'answered'.
        return Message::where('organization_id', $organization->id)
            ->where('role', 'assistant')
            ->where('response_status', 'answered')
            ->whereBetween('created_at', [$from, $to]);
    }

    private function scopeToAgent(Builder $query, int $agentId): Builder
    {
        return $query->whereHas('conversation', fn (Builder $q) => $q->where('agent_id', $agentId));
    }

    // ADR-029 #7 — roleplay is metered per session-created, not per turn
    // inside it.
    private function roleplaySessionQuery(Organization $organization, Carbon $from, Carbon $to): Builder
    {
        return RoleplaySession::where('organization_id', $organization->id)
            ->whereBetween('created_at', [$from, $to]);
    }

    // ADR-040 #12 — metered per upload-confirmed, the "Analyze a Recording"
    // equivalent of a roleplay session-start (RecordingAnalysisController::
    // store(), not any later step in the pipeline).
    private function recordingAnalysisQuery(Organization $organization, Carbon $from, Carbon $to): Builder
    {
        return RecordingAnalysis::where('organization_id', $organization->id)
            ->whereBetween('created_at', [$from, $to]);
    }
}
