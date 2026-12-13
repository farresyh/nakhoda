<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** ADR-108: read-only reconciliation against recorded payment coverage. */
final class SubscriptionExpiryPreview
{
    public const DEFAULT_GRACE_DAYS = 7;

    public const STATUSES = ['candidate', 'review', 'already_suspended', 'in_grace', 'covered', 'not_applicable'];

    private const PAGE_SIZE = 25;

    public function __construct(private readonly SubscriptionCoverageReport $coverage) {}

    public function page(int $graceDays, int $page, string $filter): array
    {
        $db = DB::connection();
        $asOf = $this->coverage->asOf();
        $cohort = $db->table('organizations')->select(['id', 'name', 'code', 'status', 'subscription_status', 'trial_ends_at']);
        [$sql, $bindings] = $this->coverage->projection($db, $cohort, $asOf);
        $pgsql = $db->getDriverName() === 'pgsql';
        $start = $pgsql ? 'p.period_start' : 'date(p.period_start)';
        $end = $pgsql ? 'p.period_end' : 'date(p.period_end)';
        $cutoff = $pgsql ? 'cast(? as date)' : 'date(?)';

        // Status fragments come only from the fixed enum. The requested
        // filter, time threshold and pagination values are bound parameters.
        $facets = implode(",\n", array_map(
            fn (string $status) => "count(CASE WHEN preview_status = '{$status}' THEN 1 END) AS count_{$status}",
            self::STATUSES,
        ));
        $priority = implode(' ', array_map(
            fn (string $status, int $rank) => "WHEN '{$status}' THEN {$rank}",
            self::STATUSES,
            array_keys(self::STATUSES),
        ));
        $predicate = $filter === 'all' ? '' : 'WHERE preview_status = ?';

        // History flags do not alter coverage or entitlement. Count exact
        // statuses, then take the page in the same database statement.
        $rows = $db->select(<<<SQL
            {$sql},
            questionable_periods AS (
                SELECT p.organization_id,
                    count(DISTINCT p.tier_at_payment) AS tiers, {$start} AS starts_on, {$end} AS ends_on
                FROM subscription_payments p JOIN cohort c ON c.id = p.organization_id
                WHERE p.voided_at IS NULL
                GROUP BY p.organization_id, {$start}, {$end}
                HAVING count(DISTINCT p.tier_at_payment) > 1 OR {$start} IS NULL OR {$end} IS NULL OR {$start} > {$end}
            ),
            history_flags AS (
                SELECT organization_id, max(CASE WHEN tiers > 1 THEN 1 ELSE 0 END) AS conflicting_tiers,
                    max(CASE WHEN starts_on IS NULL OR ends_on IS NULL OR starts_on > ends_on THEN 1 ELSE 0 END) AS invalid_dates
                FROM questionable_periods GROUP BY organization_id
            ),
            reasoned AS (
                SELECT covered.id, covered.name, covered.code,
                    CASE WHEN invalid_dates = 1 THEN NULL ELSE coalesce(current_end, past_end) END AS paid_through,
                    CASE WHEN invalid_dates = 1 THEN NULL ELSE next_start END AS next_period_start,
                    CASE
                        WHEN covered.status = 'inactive' THEN 'access_inactive'
                        WHEN conflicting_tiers = 1 THEN 'conflicting_payment_tiers'
                        WHEN invalid_dates = 1 THEN 'billing_state_unconfirmed'
                        WHEN coverage_status IN ('paid', 'due_soon', 'overdue', 'gap', 'upcoming')
                            AND subscription_status NOT IN ('active', 'overdue') THEN 'billing_state_unconfirmed'
                        WHEN coverage_status IN ('paid', 'due_soon') THEN 'coverage_current'
                        WHEN coverage_status = 'gap' THEN 'coverage_gap'
                        WHEN coverage_status = 'upcoming' THEN 'future_coverage_only'
                        WHEN coverage_status = 'overdue' THEN
                            CASE WHEN past_end < {$cutoff} THEN 'paid_coverage_ended' ELSE 'within_grace_period' END
                        WHEN subscription_status = 'trial' OR (
                            coverage_status = 'trial_ended' AND NOT EXISTS (
                                SELECT 1 FROM subscription_payments p WHERE p.organization_id = covered.id
                            )
                        ) THEN 'unpaid_trial'
                        WHEN subscription_status IN ('active', 'overdue') THEN 'missing_payment_history'
                        ELSE 'no_paid_subscription'
                    END AS reason
                FROM covered LEFT JOIN history_flags ON history_flags.organization_id = covered.id
            ),
            classified AS (
                SELECT reasoned.*, CASE reason
                    WHEN 'access_inactive' THEN 'already_suspended'
                    WHEN 'paid_coverage_ended' THEN 'candidate'
                    WHEN 'within_grace_period' THEN 'in_grace'
                    WHEN 'coverage_current' THEN 'covered'
                    WHEN 'unpaid_trial' THEN 'not_applicable'
                    WHEN 'no_paid_subscription' THEN 'not_applicable'
                    ELSE 'review'
                END AS preview_status
                FROM reasoned
            ),
            totals AS (SELECT count(*) AS cohort_total, {$facets} FROM classified),
            preview_page AS (
                SELECT classified.*, CASE preview_status {$priority} END AS sort_rank FROM classified {$predicate}
                ORDER BY sort_rank, lower(name), id LIMIT ? OFFSET ?
            )
            SELECT preview_page.*, totals.* FROM totals LEFT JOIN preview_page ON 1 = 1
            ORDER BY preview_page.sort_rank, lower(preview_page.name), preview_page.id
            SQL, [
            ...$bindings,
            $asOf->subDays($graceDays)->toDateString(),
            ...($filter === 'all' ? [] : [$filter]),
            self::PAGE_SIZE,
            ($page - 1) * self::PAGE_SIZE,
        ]);

        $summary = $rows[0];
        $counts = [];
        foreach (self::STATUSES as $status) {
            $counts[$status] = (int) $summary->{"count_{$status}"};
        }
        $total = $filter === 'all' ? (int) $summary->cohort_total : $counts[$filter];

        return [
            'as_of' => $asOf->toDateString(),
            'grace_days' => $graceDays,
            'counts' => $counts,
            'page' => $page,
            'last_page' => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'total' => $total,
            'items' => $summary->id === null ? [] : array_map(static fn (object $row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'code' => $row->code,
                'status' => $row->preview_status,
                'reason' => $row->reason,
                'paid_through' => $row->paid_through,
                'next_period_start' => $row->next_period_start,
            ], $rows),
        ];
    }
}
