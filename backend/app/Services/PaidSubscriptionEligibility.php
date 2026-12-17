<?php

namespace App\Services;

use App\Models\PaidSubscriptionAccessEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** One ledger and access assessment for operator preview and enforcement. */
final class PaidSubscriptionEligibility
{
    public const SUSPEND = 'suspend';

    public const RESTORE = 'restore';

    private const ORGANIZATION_COLUMNS = ['id', 'name', 'code', 'status', 'subscription_status', 'trial_ends_at'];

    public function __construct(private readonly SubscriptionCoverageReport $coverage) {}

    public function asOf(): CarbonImmutable
    {
        return $this->coverage->asOf();
    }

    public function cohort(Connection $db): Builder
    {
        return $db->table('organizations')->select(self::ORGANIZATION_COLUMNS);
    }

    public function organization(int $id, CarbonImmutable $asOf): ?object
    {
        $db = DB::connection();
        [$sql, $bindings] = $this->projection($db, $this->cohort($db)->where('id', $id), $asOf);

        return $db->selectOne("{$sql} SELECT * FROM classified", $bindings);
    }

    public function nextBatch(int $limit): array
    {
        $db = DB::connection();
        $cohort = $this->cohort($db)->whereIn('subscription_status', ['active', 'overdue']);
        [$sql, $bindings] = $this->projection($db, $cohort, $this->asOf());

        return $db->select("{$sql} SELECT id, access_action FROM classified
            WHERE access_action IS NOT NULL ORDER BY id LIMIT ?", [...$bindings, $limit]);
    }

    public function isExpiredPaidCoverage(object $assessment): bool
    {
        return in_array($assessment->recorded_reason, ['paid_coverage_ended', 'coverage_gap'], true);
    }

    /** @return array{string, array} */
    public function projection(Connection $db, Builder $cohort, CarbonImmutable $asOf, int $graceDays = 0): array
    {
        [$coverage, $bindings] = $this->coverage->projection($db, $cohort, $asOf);
        $pgsql = $db->getDriverName() === 'pgsql';
        $start = $pgsql ? 'p.period_start' : 'date(p.period_start)';
        $end = $pgsql ? 'p.period_end' : 'date(p.period_end)';
        $cutoff = $pgsql ? 'cast(? as date)' : 'date(?)';
        $previousExpiry = $pgsql ? 'access_event.paid_through' : 'date(access_event.paid_through)';
        $systemSuspended = PaidSubscriptionAccessEvent::EXPIRED;
        $manualRestored = PaidSubscriptionAccessEvent::MANUAL_RESTORED;

        $sql = <<<SQL
            {$coverage},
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
            recorded AS (
                SELECT covered.id, covered.name, covered.code, covered.status AS account_status,
                    EXISTS (SELECT 1 FROM subscription_payments p
                        JOIN subscription_payment_effects effect ON effect.payment_id = p.id
                        CROSS JOIN clock WHERE p.organization_id = covered.id AND p.voided_at IS NULL
                        AND effect.state IN ('scheduled', 'review')
                        AND {$start} <= clock.today AND {$end} >= clock.today) AS unsettled_tier,
                    access_event.action AS last_access_event, {$previousExpiry} AS last_access_paid_through,
                    CASE WHEN invalid_dates = 1 THEN NULL ELSE coalesce(current_end, past_end) END AS paid_through,
                    CASE WHEN invalid_dates = 1 THEN NULL ELSE next_start END AS next_period_start,
                    CASE
                        WHEN conflicting_tiers = 1 THEN 'conflicting_payment_tiers'
                        WHEN invalid_dates = 1 THEN 'billing_state_unconfirmed'
                        WHEN coverage_status IN ('paid', 'due_soon', 'overdue', 'gap', 'upcoming')
                            AND subscription_status NOT IN ('active', 'overdue') THEN 'billing_state_unconfirmed'
                        WHEN coverage_status IN ('paid', 'due_soon') THEN 'coverage_current'
                        WHEN coverage_status = 'upcoming' THEN 'future_coverage_only'
                        WHEN coverage_status IN ('overdue', 'gap') THEN CASE
                            WHEN past_end >= {$cutoff} THEN 'within_grace_period'
                            WHEN coverage_status = 'gap' THEN 'coverage_gap'
                            ELSE 'paid_coverage_ended'
                        END
                        WHEN subscription_status = 'trial' OR (
                            coverage_status = 'trial_ended' AND NOT EXISTS (
                                SELECT 1 FROM subscription_payments p WHERE p.organization_id = covered.id
                            )
                        ) THEN 'unpaid_trial'
                        WHEN subscription_status IN ('active', 'overdue') THEN 'missing_payment_history'
                        ELSE 'no_paid_subscription'
                    END AS recorded_reason
                FROM covered
                LEFT JOIN history_flags ON history_flags.organization_id = covered.id
                LEFT JOIN paid_subscription_access_events access_event ON access_event.id = (
                    SELECT id FROM paid_subscription_access_events e
                    WHERE e.organization_id = covered.id ORDER BY id DESC LIMIT 1
                )
            ),
            reasoned AS (
                SELECT recorded.*, CASE
                    WHEN account_status = 'inactive' THEN 'access_inactive'
                    WHEN last_access_event = '{$systemSuspended}' THEN 'billing_state_unconfirmed'
                    WHEN recorded_reason IN ('paid_coverage_ended', 'coverage_gap')
                        AND last_access_event = '{$manualRestored}'
                        AND last_access_paid_through = paid_through THEN 'manual_access_override'
                    ELSE recorded_reason
                END AS reason
                FROM recorded
            ),
            classified AS (
                SELECT reasoned.*, CASE reason
                    WHEN 'access_inactive' THEN 'already_suspended'
                    WHEN 'paid_coverage_ended' THEN 'candidate'
                    WHEN 'coverage_gap' THEN 'candidate'
                    WHEN 'within_grace_period' THEN 'in_grace'
                    WHEN 'coverage_current' THEN 'covered'
                    WHEN 'unpaid_trial' THEN 'not_applicable'
                    WHEN 'no_paid_subscription' THEN 'not_applicable'
                    ELSE 'review'
                END AS preview_status,
                CASE
                    WHEN reason IN ('paid_coverage_ended', 'coverage_gap') THEN 'suspend'
                    WHEN account_status = 'inactive' AND last_access_event = '{$systemSuspended}'
                        AND recorded_reason = 'coverage_current' AND NOT unsettled_tier THEN 'restore'
                END AS access_action
                FROM reasoned
            )
            SQL;

        return [$sql, [...$bindings, $asOf->subDays($graceDays)->toDateString()]];
    }
}
