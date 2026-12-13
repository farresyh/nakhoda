<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** ADR-108: read-only reconciliation against recorded payment coverage. */
final class SubscriptionExpiryPreview
{
    public const DEFAULT_GRACE_DAYS = 0;

    public const STATUSES = ['candidate', 'review', 'already_suspended', 'in_grace', 'covered', 'not_applicable'];

    private const PAGE_SIZE = 25;

    public function __construct(private readonly PaidSubscriptionEligibility $eligibility) {}

    public function page(int $graceDays, int $page, string $filter): array
    {
        $db = DB::connection();
        $asOf = $this->eligibility->asOf();
        [$sql, $bindings] = $this->eligibility->projection($db, $this->eligibility->cohort($db), $asOf, $graceDays);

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

        // Totals and the filtered page use the same assessment snapshot.
        $rows = $db->select(<<<SQL
            {$sql},
            totals AS (SELECT count(*) AS cohort_total, {$facets} FROM classified),
            preview_page AS (
                SELECT classified.*, CASE preview_status {$priority} END AS sort_rank FROM classified {$predicate}
                ORDER BY sort_rank, lower(name), id LIMIT ? OFFSET ?
            )
            SELECT preview_page.*, totals.* FROM totals LEFT JOIN preview_page ON 1 = 1
            ORDER BY preview_page.sort_rank, lower(preview_page.name), preview_page.id
            SQL, [
            ...$bindings,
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
