<?php

namespace App\Services;

use App\Contracts\ChatTurnSummarizer;
use App\Models\Message;
use App\Models\Scopes\OrganizationScope;
use Carbon\CarbonImmutable;

/**
 * ADR-095 decision 1/2/3 — the chat outcome report reads `messages`, not a
 * client-emitted sample: the denominator (assistant turns created) and the
 * numerator (turns that reached a terminal status) both come from rows the
 * write-ahead lifecycle cannot lose.
 *
 * Counts come first on purpose. At the volume this platform runs at, a daily
 * percentile is the second-worst of a handful of samples, so the report prints
 * n, per-status counts, median, max and a slow/failed share instead.
 *
 * The read is a single streaming pass: rows are folded into per-bucket integer
 * accumulators as they arrive, so memory holds counters and durations (ints),
 * never the hydrated models of the whole window.
 */
final class ChatTurnMetricsReport implements ChatTurnSummarizer
{
    /**
     * Turns that went through retrieval. Three of them did not end with a
     * knowledge-base answer (insufficient, disambiguation, answered from the
     * web per ADR-087) and one failed to complete, so the rate over this cohort
     * is "answered from knowledge" — the only SLO-bearing number.
     */
    public const RETRIEVAL_COHORT = [
        MessageTransitions::ANSWERED,
        'insufficient',
        'disambiguation',
        'web_search_answered',
        MessageTransitions::SYNC_FAILED,
    ];

    /**
     * Statuses produced before any retrieval cost is incurred. They are correct
     * behaviour or a commercial decision, so they are reported on their own
     * lines and never enter a denominator.
     */
    public const PRE_RETRIEVAL_COHORT = [
        'canned',
        'blocked',
        'gatekeeper_match',
        'quota_exceeded',
    ];

    /**
     * Only a streamed answer has a meaningful end-to-end duration. Instant
     * statuses complete in milliseconds and their `updated_at` can move later
     * when sources are attached (ADR-093 decision 5), so including them would
     * drag the median down and hide a real slowdown.
     */
    public const LATENCY_STATUSES = [
        MessageTransitions::ANSWERED,
    ];

    public const DEFAULT_SLOW_MS = 20000;

    /**
     * ADR-097 — only a chat conversation produces the turns this SLO is about.
     * The two AI builder modes store theirs in the same columns, but they have
     * no retrieval and no sources, so counting them would move the denominator
     * and the answered rate with leader-facing authoring chatter.
     */
    public const CHAT_MODE = 'knowledge_assistant';

    /**
     * @return array<string, mixed>
     */
    public function summarize(CarbonImmutable $from, CarbonImmutable $to, string $bucket = 'day', ?int $slowThresholdMs = null): array
    {
        $threshold = $slowThresholdMs ?? self::DEFAULT_SLOW_MS;
        $buckets = [];
        $unknown = [];

        // Deliberately cross-tenant: this is a platform report an operator runs,
        // and it must return the same numbers whether or not a user happens to
        // be authenticated in the process (the S3 endpoint exposes the same
        // service, where one always is). The trait's contract requires an
        // explicit bypass for a deliberate platform-wide read.
        Message::withoutGlobalScope(OrganizationScope::class)
            ->select([
                'messages.id', 'messages.role', 'messages.response_status',
                'messages.created_at', 'messages.updated_at',
            ])
            ->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
            ->where('conversations.mode', self::CHAT_MODE)
            ->where('messages.role', 'assistant')
            ->whereBetween('messages.created_at', [$from, $to])
            ->orderBy('messages.id')
            ->chunk(1000, function ($chunk) use (&$buckets, &$unknown, $bucket): void {
                foreach ($chunk as $row) {
                    $key = $this->bucketKey($row, $bucket);
                    $buckets[$key] ??= $this->emptyAccumulator();
                    $this->accumulate($buckets[$key], $row, $unknown);
                }
            });

        ksort($buckets);
        $totals = $this->emptyAccumulator();
        foreach ($buckets as $accumulator) {
            $this->mergeAccumulator($totals, $accumulator);
        }

        return [
            'window' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'bucket' => $bucket],
            'buckets' => array_map(
                fn (string $key, array $accumulator) => ['key' => $key, 'summary' => $this->finalize($accumulator, $threshold)],
                array_keys($buckets),
                array_values($buckets),
            ),
            'totals' => $this->finalize($totals, $threshold),
            'unknown_statuses' => array_keys($unknown),
        ];
    }

    /**
     * Buckets are keyed by their start date, so two reports over overlapping
     * windows line up instead of shifting with the window offset. Only buckets
     * that contain a turn are printed; `totals` covers the window.
     */
    private function bucketKey(Message $row, string $bucket): string
    {
        $at = $row->created_at === null
            ? CarbonImmutable::now()
            : CarbonImmutable::instance($row->created_at);

        return ($bucket === 'week' ? $at->startOfWeek() : $at->startOfDay())->toDateString();
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyAccumulator(): array
    {
        return [
            'created' => 0,
            'terminal' => 0,
            'leftover' => 0,
            'by_status' => [],
            'cohort' => 0,
            'cohort_answered' => 0,
            'failed' => 0,
            'durations' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $accumulator
     * @param  array<string, true>  $unknown
     */
    private function accumulate(array &$accumulator, Message $row, array &$unknown): void
    {
        $status = $row->response_status;
        $label = $status ?? '(null)';

        $accumulator['created']++;
        $accumulator['by_status'][$label] = ($accumulator['by_status'][$label] ?? 0) + 1;

        $known = $status !== null && in_array($status, MessageTransitions::ALL_STATUSES, true);
        if ($status !== null && ! $known) {
            $unknown[$status] = true;
        }

        if ($status === MessageTransitions::IN_PROGRESS) {
            if ($row->created_at !== null
                && $row->created_at->lt(now()->subMinutes(MessageTransitions::STUCK_AFTER_MINUTES))) {
                $accumulator['leftover']++;
            }

            return;
        }

        if (! $known) {
            // A null or unknown status stays visible in by_status but is never
            // counted as a completed turn.
            return;
        }

        $accumulator['terminal']++;

        if (in_array($status, self::RETRIEVAL_COHORT, true)) {
            $accumulator['cohort']++;
            if ($status === MessageTransitions::ANSWERED) {
                $accumulator['cohort_answered']++;
            }
        }

        if ($status === MessageTransitions::SYNC_FAILED) {
            $accumulator['failed']++;

            return;
        }

        if (in_array($status, self::LATENCY_STATUSES, true)
            && $row->created_at !== null
            && $row->updated_at !== null) {
            $accumulator['durations'][] = (int) $row->created_at->diffInMilliseconds($row->updated_at);
        }
    }

    /**
     * @param  array<string, mixed>  $target
     * @param  array<string, mixed>  $source
     */
    private function mergeAccumulator(array &$target, array $source): void
    {
        $target['created'] += $source['created'];
        $target['terminal'] += $source['terminal'];
        $target['leftover'] += $source['leftover'];
        $target['cohort'] += $source['cohort'];
        $target['cohort_answered'] += $source['cohort_answered'];
        $target['failed'] += $source['failed'];
        $target['durations'] = array_merge($target['durations'], $source['durations']);

        foreach ($source['by_status'] as $status => $count) {
            $target['by_status'][$status] = ($target['by_status'][$status] ?? 0) + $count;
        }
    }

    /**
     * @param  array<string, mixed>  $accumulator
     * @return array<string, mixed>
     */
    private function finalize(array $accumulator, int $slowThresholdMs): array
    {
        $durations = $accumulator['durations'];
        sort($durations);
        ksort($accumulator['by_status']);

        $terminal = $accumulator['terminal'];
        $slow = count(array_filter($durations, fn (int $ms) => $ms > $slowThresholdMs));
        $slowDenominator = count($durations) + $accumulator['failed'];

        return [
            'created' => $accumulator['created'],
            'terminal' => $terminal,
            'leftover' => $accumulator['leftover'],
            'by_status' => $accumulator['by_status'],
            'cohort' => $accumulator['cohort'],
            'cohort_answered' => $accumulator['cohort_answered'],
            // Printed beside slow_share, which counts a failure as slow: without
            // it 0.17 reads as "turns are slow" when it was entirely failures.
            'failed_turns' => $accumulator['failed'],
            'answered_rate' => $accumulator['cohort'] === 0
                ? null
                : $accumulator['cohort_answered'] / $accumulator['cohort'],
            'duration' => [
                'sample' => count($durations),
                'median_ms' => $durations === [] ? null : $this->median($durations),
                'max_ms' => $durations === [] ? null : max($durations),
                // A failure is counted as slow, not excluded: a latency number
                // that improves by losing the tail is worse than no number.
                // Divide by the measured+failed population (never instant turns).
                'slow_denominator' => $slowDenominator,
                'slow_share' => $slowDenominator === 0 ? null : ($slow + $accumulator['failed']) / $slowDenominator,
            ],
        ];
    }

    /**
     * @param  list<int>  $sorted
     */
    private function median(array $sorted): int
    {
        $count = count($sorted);
        $middle = intdiv($count, 2);

        return $count % 2 === 0
            ? (int) round(($sorted[$middle - 1] + $sorted[$middle]) / 2)
            : $sorted[$middle];
    }
}
