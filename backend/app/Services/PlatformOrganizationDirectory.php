<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\DB;

/** Platform-only reader: search/facets/page over the same visible cohort. */
final class PlatformOrganizationDirectory
{
    public const PAGE_SIZES = [10, 25, 50];

    public const SORT_FIELDS = ['name', 'tier', 'subscription_status', 'status'];

    private const COLUMNS = [
        'id', 'name', 'code', 'vertical', 'status', 'tier', 'subscription_status', 'trial_ends_at',
        'knowledge_sharing_group_id', 'enabled_modules', 'created_at',
    ];

    public function __construct(private readonly SubscriptionCoverageReport $coverage) {}

    /** Keep the no-options response for older frontend builds. */
    public function legacy(): array
    {
        $db = DB::connection();
        [$sql, $bindings] = $this->coverage->projection($db, $db->table('organizations')->select(self::COLUMNS));
        $rows = $db->select("{$sql} SELECT * FROM covered ORDER BY name, id", $bindings);

        return ['organizations' => array_map($this->serialize(...), $rows)];
    }

    public function page(string $search, ?string $coverage, string $sort, string $direction, int $page, int $perPage): array
    {
        $db = DB::connection();
        $cohort = $db->table('organizations')->select(self::COLUMNS);
        if ($search !== '') {
            $literal = '%'.strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $cohort->whereRaw("(lower(name) LIKE lower(?) ESCAPE '!' OR lower(code) LIKE lower(?) ESCAPE '!')", [$literal, $literal]);
        }
        [$sql, $bindings] = $this->coverage->projection($db, $cohort);

        // Only fixed, whitelisted expressions can become SQL syntax.
        $field = in_array($sort, self::SORT_FIELDS, true) ? $sort : 'name';
        $order = $direction === 'desc' ? 'DESC' : 'ASC';
        $sortBy = $field === 'name' ? 'lower(name)' : $field;
        $resultSort = $field === 'name' ? 'lower(page.name)' : "page.{$field}";
        $facets = implode(",\n", array_map(
            fn (string $status) => "count(CASE WHEN coverage_status = '{$status}' THEN 1 END) AS count_{$status}",
            SubscriptionCoverageReport::STATUSES,
        ));

        $predicate = $coverage === null ? '' : 'WHERE coverage_status = ?';

        // LEFT JOIN returns facet totals even if no row matches this filter
        // or a previously visible page disappears between requests.
        $rows = $db->select(<<<SQL
            {$sql},
            totals AS (SELECT count(*) AS search_total, {$facets} FROM covered),
            page AS (
                SELECT * FROM covered {$predicate}
                ORDER BY {$sortBy} {$order}, id LIMIT ? OFFSET ?
            )
            SELECT page.*, totals.* FROM totals LEFT JOIN page ON 1 = 1 ORDER BY {$resultSort} {$order}, page.id
            SQL, [...$bindings, ...($coverage === null ? [] : [$coverage]), $perPage, ($page - 1) * $perPage]);

        $totals = $rows[0];
        $counts = [];
        foreach (SubscriptionCoverageReport::STATUSES as $status) {
            $counts[$status] = (int) $totals->{"count_{$status}"};
        }
        $searchTotal = (int) $totals->search_total;
        $total = $coverage === null ? $searchTotal : ($counts[$coverage] ?? 0);

        return [
            'organizations' => $totals->id === null ? [] : array_map($this->serialize(...), $rows),
            'directory' => [
                'page' => $page,
                'per_page' => $perPage,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'total' => $total,
                'search_total' => $searchTotal,
                'coverage_counts' => $counts,
            ],
        ];
    }

    private function serialize(object $row): array
    {
        // Keep Eloquent's date/JSON casts and the existing public projection.
        $model = (new Organization)->newFromBuilder(array_intersect_key((array) $row, array_flip(self::COLUMNS)));

        return [...$model->toArray(), 'billing_coverage' => $this->coverage->describe($model, $row)];
    }
}
