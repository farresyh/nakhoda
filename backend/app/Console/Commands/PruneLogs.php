<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * ADR-095 S4 — retention for the two append-only log tables, as a program instead of an
 * intention. `re_ranker_logs` stores customer question text and `llm_usage_logs` stores a
 * per-call record of every paid request; both grew with no owner and no policy.
 *
 * Deliberate choices:
 *  - Dry-run by default (`--apply` writes). Deleting evidence is the one thing this
 *    command can do that cannot be undone, so the plan is the default output.
 *  - The cutoffs come from `config/retention.php`, not from an option, so the policy has
 *    one owner; the option only changes how much is reported.
 *  - Rows are deleted in id-ordered chunks, so a large backlog cannot hold one long
 *    transaction against a live table.
 *  - The query builder is used directly: these tables are `BelongsToOrganization`, and
 *    retention is cross-tenant by definition — `OrganizationScope` would silently narrow
 *    it to the signed-in user's org (or fail with no user at all).
 */
class PruneLogs extends Command
{
    /** Rows deleted per statement. */
    private const CHUNK = 1000;

    protected $signature = 'logs:prune
                            {--apply : delete the rows instead of reporting them}';

    protected $description = 'Delete llm_usage_logs and re_ranker_logs older than their configured retention';

    /**
     * @return array<string, array{table: string, days: int}>
     */
    private function targets(): array
    {
        return [
            'llm_usage_logs' => [
                'table' => 'llm_usage_logs',
                'days' => max(1, (int) config('retention.llm_usage_logs_days')),
            ],
            're_ranker_logs' => [
                'table' => 're_ranker_logs',
                'days' => max(1, (int) config('retention.re_ranker_logs_days')),
            ],
        ];
    }

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $deleted = [];
        $cutoffs = [];

        foreach ($this->targets() as $name => $target) {
            $cutoff = CarbonImmutable::now()->subDays($target['days']);
            $cutoffs[$name] = $cutoff->toIso8601String();

            $pending = DB::table($target['table'])->where('created_at', '<', $cutoff)->count();

            if (! $apply) {
                $this->line(sprintf(
                    '%s: %d row(s) older than %s (keep %d days)%s',
                    $name,
                    $pending,
                    $cutoff->toDateString(),
                    $target['days'],
                    $pending > 0 ? ' — run with --apply to delete' : '',
                ));

                $deleted[$name] = 0;

                continue;
            }

            $deleted[$name] = $this->deleteOlderThan($target['table'], $cutoff);
            $this->line(sprintf(
                '%s: deleted %d row(s) older than %s (keep %d days)',
                $name,
                $deleted[$name],
                $cutoff->toDateString(),
                $target['days'],
            ));
        }

        if (! $apply) {
            return self::SUCCESS;
        }

        Log::info('logs.pruned', ['deleted' => $deleted, 'cutoffs' => $cutoffs]);

        return self::SUCCESS;
    }

    private function deleteOlderThan(string $table, CarbonImmutable $cutoff): int
    {
        $total = 0;

        do {
            // id-ordered chunks bound each statement; the subquery re-selects because the
            // previous chunk is already gone.
            $ids = DB::table($table)
                ->where('created_at', '<', $cutoff)
                ->orderBy('id')
                ->limit(self::CHUNK)
                ->pluck('id');

            if ($ids->isEmpty()) {
                break;
            }

            $total += DB::table($table)->whereIn('id', $ids->all())->delete();
        } while ($ids->count() === self::CHUNK);

        return $total;
    }
}
