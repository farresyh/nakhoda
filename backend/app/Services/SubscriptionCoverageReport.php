<?php

namespace App\Services;

use App\Models\Organization;
use Carbon\CarbonImmutable;
use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;

/** Read-only MY-date coverage for the directory and expiry preview. */
final class SubscriptionCoverageReport
{
    public const STATUSES = ['paid', 'due_soon', 'overdue', 'gap', 'upcoming', 'trial', 'trial_ended', 'no_payment'];

    private const TIMEZONE = 'Asia/Kuala_Lumpur';

    public function asOf(): CarbonImmutable
    {
        return Date::now(self::TIMEZONE)->toImmutable();
    }

    /**
     * Return the CTE prefix and bindings for the platform-visible organization cohort.
     * Coverage and its facet/count queries use one statement snapshot and date.
     *
     * @return array{string, array}
     */
    public function projection(Connection $db, Builder $cohort, ?CarbonImmutable $asOf = null): array
    {
        $asOf = ($asOf ?? $this->asOf())->setTimezone(self::TIMEZONE);
        $pgsql = $db->getDriverName() === 'pgsql';
        // Only SQLite stores Eloquent's date casts with a trailing 00:00:00.
        $start = $pgsql ? 'p.period_start' : 'date(p.period_start)';
        $end = $pgsql ? 'p.period_end' : 'date(p.period_end)';
        $priorEndPlusDay = $pgsql ? 'prior_end + 1' : "date(prior_end, '+1 day')";
        $pastEnd = $pgsql ? 'max(p.period_end)' : 'date(max(p.period_end))';
        $clock = $pgsql
            ? 'cast(? as date), cast(? as date), cast(? as timestamp)'
            : 'date(?), date(?), ?';
        $trialEnded = $pgsql
            ? 'trial_ends_at < clock.as_of'
            : 'julianday(trial_ends_at) < julianday(clock.as_of)';

        // Merge adjacent/overlapping inclusive periods using the running MAX
        // of previous ends, not the previous row's end (a nested row may be
        // shorter). Expired periods cannot bridge a gap on or after today;
        // use the existing coverage index for the most recent past end there.
        $sql = <<<SQL
            WITH
            clock(today, due_soon_through, as_of) AS (VALUES ({$clock})),
            cohort AS ({$cohort->toSql()}),
            periods AS (
                SELECT p.id, p.organization_id, {$start} AS period_start, {$end} AS period_end
                FROM subscription_payments p JOIN cohort c ON c.id = p.organization_id CROSS JOIN clock
                WHERE p.voided_at IS NULL AND p.period_end >= clock.today
            ),
            preceding AS (
                SELECT periods.*, max(period_end) OVER (
                    PARTITION BY organization_id ORDER BY period_start, period_end, id
                    ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                ) AS prior_end
                FROM periods
            ),
            numbered AS (
                SELECT preceding.*, sum(CASE WHEN prior_end IS NULL OR period_start > {$priorEndPlusDay}
                    THEN 1 ELSE 0 END) OVER (
                    PARTITION BY organization_id ORDER BY period_start, period_end, id
                    ROWS UNBOUNDED PRECEDING
                ) AS island
                FROM preceding
            ),
            islands AS (
                SELECT organization_id, min(period_start) AS starts_on, max(period_end) AS ends_on
                FROM numbered GROUP BY organization_id, island
            ),
            open_periods AS (
                SELECT organization_id,
                    max(CASE WHEN starts_on <= clock.today THEN ends_on END) AS current_end,
                    min(CASE WHEN starts_on > clock.today THEN starts_on END) AS next_start
                FROM islands CROSS JOIN clock GROUP BY organization_id
            ),
            facts AS (
                SELECT cohort.*, open_periods.current_end, open_periods.next_start,
                    CASE WHEN open_periods.current_end IS NULL THEN (
                        SELECT {$pastEnd} FROM subscription_payments p
                        WHERE p.organization_id = cohort.id AND p.voided_at IS NULL AND p.period_end < clock.today
                    ) END AS past_end
                FROM cohort LEFT JOIN open_periods ON open_periods.organization_id = cohort.id CROSS JOIN clock
            ),
            covered AS (
                SELECT facts.*, CASE
                    WHEN current_end IS NOT NULL THEN CASE WHEN current_end <= clock.due_soon_through THEN 'due_soon' ELSE 'paid' END
                    WHEN next_start IS NOT NULL THEN CASE WHEN past_end IS NULL THEN 'upcoming' ELSE 'gap' END
                    WHEN past_end IS NOT NULL THEN 'overdue'
                    WHEN ({$trialEnded}) AND subscription_status IN ('trial', 'overdue') THEN 'trial_ended'
                    WHEN trial_ends_at IS NOT NULL AND subscription_status = 'trial' THEN 'trial'
                    ELSE 'no_payment'
                END AS coverage_status
                FROM facts CROSS JOIN clock
            )
            SQL;

        return [$sql, [
            $asOf->toDateString(),
            $asOf->addDays(7)->toDateString(),
            $asOf->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s.u'),
            ...$cohort->getBindings(),
        ]];
    }

    /** @return array{status: string, paid_through: ?string, next_period_start: ?string, trial_ends_on: ?string} */
    public function describe(Organization $organization, object $row): array
    {
        return [
            'status' => $row->coverage_status,
            'paid_through' => $row->current_end ?? $row->past_end,
            'next_period_start' => $row->next_start,
            'trial_ends_on' => in_array($row->coverage_status, ['trial', 'trial_ended'], true)
                ? $organization->trial_ends_at->toImmutable()->setTimezone(self::TIMEZONE)->toDateString()
                : null,
        ];
    }
}
