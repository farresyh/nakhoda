<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * A failed queue job is the one failure this application records but nobody reads.
 * `failed_jobs` is written by the worker alone, the dashboard has no alert, and a job
 * with `--tries=1` leaves exactly one row and no other trace — the same shape of blind
 * spot ADR-099 closed for the scheduled backup.
 *
 * This command makes a recent failure visible as a durable log line and a failing
 * scheduled task, and it reports per queue and per exception head (never payloads, never
 * customer content) so an operator can tell a provider outage from one broken job.
 * The window is what makes it useful: historical rows stay historical, and the check
 * clears itself once the queue has been clean for the window.
 */
class AssertQueueClean extends Command
{
    protected $signature = 'queue:assert-clean
                            {--hours=24 : Fail when a job failed within this many hours}';

    protected $description = 'Fail when the queue recorded a failed job inside the window, so a failure cannot stay invisible';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $since = CarbonImmutable::now()->subHours($hours);

        $rows = DB::table('failed_jobs')
            ->where('failed_at', '>=', $since)
            ->get(['queue', 'exception', 'failed_at']);

        if ($rows->isEmpty()) {
            $this->info("no failed jobs in the last {$hours}h");

            return self::SUCCESS;
        }

        $byQueue = $this->countBy($rows, fn ($row) => (string) $row->queue);
        $byClass = $this->countBy($rows, fn ($row) => $this->exceptionHead((string) $row->exception));

        Log::error('queue.failed_recent', [
            'hours' => $hours,
            'count' => $rows->count(),
            'oldest' => (string) $rows->min('failed_at'),
            'newest' => (string) $rows->max('failed_at'),
            'by_queue' => $byQueue,
            'by_class' => $byClass,
        ]);

        $this->error($rows->count()." failed job(s) in the last {$hours}h");

        foreach ($byClass as $class => $count) {
            $this->line("  {$count} × {$class}");
        }

        foreach ($byQueue as $queue => $count) {
            $this->line("  queue={$queue} count={$count}");
        }

        $this->line('  inspect with: php artisan queue:failed (never retry blindly — see docs/recording-reliability-runbook.md)');

        return self::FAILURE;
    }

    /**
     * @param  Collection<int, object>  $rows
     * @return array<string, int>
     */
    private function countBy(Collection $rows, callable $key): array
    {
        $counts = [];

        foreach ($rows as $row) {
            $name = $key($row);
            $counts[$name] = ($counts[$name] ?? 0) + 1;
        }

        arsort($counts);

        return $counts;
    }

    /**
     * The first line of the stack trace, which carries the exception class and the job it
     * belongs to ("Illuminate\Queue\MaxAttemptsExceededException: App\Jobs\X has been
     * attempted too many times."). Truncated so one pathological message cannot flood the
     * log, and never the payload.
     */
    private function exceptionHead(string $exception): string
    {
        $head = strtok($exception, "\n");
        $head = is_string($head) ? trim($head) : '';

        return $head === '' ? 'unknown' : mb_substr($head, 0, 120);
    }
}
