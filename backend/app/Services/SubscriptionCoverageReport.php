<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/** Read-only coverage on the platform list. Never used for billing or account access. */
class SubscriptionCoverageReport
{
    private const TIMEZONE = 'Asia/Kuala_Lumpur';

    private const DUE_SOON_DAYS = 7;

    /**
     * @param  Collection<int, Organization>  $organizations
     * @return array<int, array{status: string, paid_through: ?string, next_period_start: ?string, trial_ends_on: ?string}>
     */
    public function forOrganizations(Collection $organizations): array
    {
        if ($organizations->isEmpty()) {
            return [];
        }

        $asOf = Date::now(self::TIMEZONE)->toImmutable();
        $today = $asOf->toDateString();
        $dueSoonThrough = $asOf->addDays(self::DUE_SOON_DAYS)->toDateString();

        // ADR-044: the platform-only list has already selected the visible organizations.
        // No amounts, receipts, or records outside that set enter this projection.
        $periods = SubscriptionPayment::query()->toBase()
            ->whereIntegerInRaw('organization_id', $organizations->modelKeys())
            ->whereNull('voided_at');

        $pastEnds = (clone $periods)->where('period_end', '<', $today)
            ->selectRaw('organization_id, max(period_end) as paid_through')
            ->groupBy('organization_id')
            ->pluck('paid_through', 'organization_id');

        $openPeriods = $periods->where('period_end', '>=', $today)
            ->select(['organization_id', 'period_start', 'period_end'])
            ->orderBy('organization_id')->orderBy('period_start')->cursor();

        $currentEnds = [];
        $nextStarts = [];
        foreach ($openPeriods as $period) {
            $orgId = $period->organization_id;
            if (isset($nextStarts[$orgId])) {
                continue;
            }

            $start = $this->dateOnly($period->period_start);
            $end = $this->dateOnly($period->period_end);
            $currentEnd = $currentEnds[$orgId] ?? null;
            // The open periods include today or start after it. Adjacent inclusive
            // periods extend coverage; a future record must not fill an earlier gap.
            $nextCoveredDay = $currentEnd !== null
                ? CarbonImmutable::parse($currentEnd, self::TIMEZONE)->addDay()->toDateString()
                : $today;

            if ($start > $nextCoveredDay) {
                $nextStarts[$orgId] = $start;
            } elseif ($currentEnd === null || $end > $currentEnd) {
                $currentEnds[$orgId] = $end;
            }
        }

        $report = [];
        foreach ($organizations as $organization) {
            $currentEnd = $currentEnds[$organization->id] ?? null;
            $pastEnd = $this->dateOnly($pastEnds->get($organization->id));
            $nextStart = $nextStarts[$organization->id] ?? null;
            $coverage = [
                'status' => 'no_payment',
                'paid_through' => $currentEnd ?? $pastEnd,
                'next_period_start' => $nextStart,
                'trial_ends_on' => null,
            ];

            if ($currentEnd !== null) {
                $coverage['status'] = $currentEnd <= $dueSoonThrough ? 'due_soon' : 'paid';
            } elseif ($nextStart !== null) {
                $coverage['status'] = $pastEnd === null ? 'upcoming' : 'gap';
            } elseif ($pastEnd !== null) {
                $coverage['status'] = 'overdue';
            } elseif ($organization->trial_ends_at !== null) {
                $trialEnd = $organization->trial_ends_at->toImmutable()->setTimezone(self::TIMEZONE);
                // Keep expired trials distinct even after the existing trial job
                // has updated their recorded subscription status to overdue.
                if ($trialEnd->lt($asOf) && in_array($organization->subscription_status, ['trial', 'overdue'], true)) {
                    $coverage['status'] = 'trial_ended';
                } elseif ($organization->subscription_status === 'trial') {
                    $coverage['status'] = 'trial';
                }

                if (in_array($coverage['status'], ['trial', 'trial_ended'], true)) {
                    $coverage['trial_ends_on'] = $trialEnd->toDateString();
                }
            }

            $report[$organization->id] = $coverage;
        }

        return $report;
    }

    private function dateOnly(?string $value): ?string
    {
        // PostgreSQL DATE is YYYY-MM-DD; SQLite test fixtures can also retain a time suffix.
        return $value === null ? null : substr($value, 0, 10);
    }
}
