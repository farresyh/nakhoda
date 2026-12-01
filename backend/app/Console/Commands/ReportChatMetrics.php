<?php

namespace App\Console\Commands;

use App\Contracts\ChatTurnSummarizer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * ADR-095 (S0) — thin adapter over ChatTurnSummarizer: the artisan command only
 * parses options and prints, so a platform report endpoint (ADR-069's
 * usage-analytics shape) can reuse the same aggregation later instead of owning
 * a second copy of the rules.
 *
 * Signature follows the repository's `resource:verb` convention
 * (messages:sweep-stuck, recordings:reconcile, platform:expire-trials).
 */
class ReportChatMetrics extends Command
{
    protected $signature = 'chat:report-turns
        {--days=7 : Whole days in the window, ending at --to}
        {--to= : Window end date (Y-m-d, defaults to today) — an explicit end keeps month-end and incident reports reproducible}
        {--bucket=day : day or week}
        {--slow=20000 : Milliseconds above which an answered turn counts as slow}';

    protected $description = 'Print chat turn outcome counts and duration summary from the message table (ADR-095).';

    public function handle(ChatTurnSummarizer $report): int
    {
        $days = (int) $this->option('days');
        $bucket = (string) $this->option('bucket');

        if ($days < 1 || ! in_array($bucket, ['day', 'week'], true)) {
            $this->error('--days must be >= 1 and --bucket must be day or week.');

            return self::FAILURE;
        }

        try {
            $to = $this->option('to')
                ? CarbonImmutable::parse((string) $this->option('to'))->endOfDay()
                : CarbonImmutable::now();
        } catch (\Throwable) {
            $this->error('--to must be a date, for example --to=2026-10-25.');

            return self::FAILURE;
        }

        // Whole days only, so a default run does not start mid-day and produce a
        // stub first bucket. Edge buckets of a week report can still be partial;
        // the header says so instead of the numbers hiding it.
        $from = $to->subDays($days)->startOfDay();
        $summary = $report->summarize($from, $to, $bucket, (int) $this->option('slow'));

        $this->line(sprintf(
            'chat turn metrics — window %s..%s bucket=%s source=messages%s',
            $from->toDateString(),
            $to->toDateString(),
            $summary['window']['bucket'],
            $bucket === 'week' ? ' (edge weeks may be partial)' : '',
        ));

        foreach ($summary['buckets'] as $row) {
            $this->line($this->formatRow($row['key'], $row['summary']));
        }

        $this->line($this->formatRow('totals', $summary['totals']));

        $unknown = $summary['unknown_statuses'];
        $this->line('unknown_statuses='.($unknown === [] ? 'none' : implode(',', $unknown)));

        // Decision 8 — an unknown status means the vocabulary drifted between
        // the writer and this report. Fail loudly rather than quietly dropping
        // the row from every count above.
        return $unknown === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $summary
     */
    private function formatRow(string $key, array $summary): string
    {
        $statuses = $summary['by_status'];
        ksort($statuses);
        $parts = [];
        foreach ($statuses as $status => $count) {
            $parts[] = "{$status}={$count}";
        }

        $slowDenominator = $summary['duration']['slow_denominator']
            ?? ($summary['duration']['sample'] + $summary['failed_turns']);

        return sprintf(
            '%s created=%d terminal=%d leftover=%d cohort=%d cohort_answered=%d answered_rate=%s failed_turns=%d dur_sample=%d median_ms=%s max_ms=%s slow_denom=%d slow_share=%s %s',
            $key,
            $summary['created'],
            $summary['terminal'],
            $summary['leftover'],
            $summary['cohort'],
            $summary['cohort_answered'],
            $this->rate($summary['answered_rate']),
            $summary['failed_turns'],
            $summary['duration']['sample'],
            $summary['duration']['median_ms'] ?? 'none',
            $summary['duration']['max_ms'] ?? 'none',
            $slowDenominator,
            $this->rate($summary['duration']['slow_share']),
            $parts === [] ? 'by_status=none' : implode(' ', $parts),
        );
    }

    private function rate(?float $value): string
    {
        return $value === null ? 'none' : number_format($value, 2, '.', '');
    }
}
