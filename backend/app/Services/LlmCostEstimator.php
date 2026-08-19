<?php

namespace App\Services;

use App\Models\LlmUsageLog;
use Illuminate\Support\Carbon;

/**
 * docs/adr.md ADR-069 #5 — cost computed at report-time from config/
 * llm-rates.php, never stored per-row. A provider price change only ever
 * means editing that file, no backfill migration.
 *
 * NEVER trust a provider's own self-reported "cost" field in an API
 * response (DeepInfra's is confirmed wrong, ~100x in one real test —
 * ADR-042 #4/ADR-062) — this class only ever multiplies our own logged
 * tokens/duration against our own hardcoded rates.
 */
class LlmCostEstimator
{
    public function estimate(LlmUsageLog $log): float
    {
        return $log->audio_seconds !== null
            ? $this->estimateDuration($log)
            : $this->estimateTokens($log);
    }

    /**
     * @param  iterable<LlmUsageLog>  $logs
     */
    public function estimateTotal(iterable $logs): float
    {
        $total = 0.0;
        foreach ($logs as $log) {
            $total += $this->estimate($log);
        }

        return $total;
    }

    private function estimateDuration(LlmUsageLog $log): float
    {
        $ratePerMinute = config("llm-rates.duration_models.{$log->model}");
        if ($ratePerMinute === null) {
            return 0.0;
        }

        return ($log->audio_seconds / 60) * $ratePerMinute;
    }

    private function estimateTokens(LlmUsageLog $log): float
    {
        $rates = config("llm-rates.token_models.{$log->model}");
        if ($rates === null) {
            return 0.0;
        }

        $cachedTokens = $log->cached_tokens ?? 0;
        $cacheMissTokens = max(0, ($log->prompt_tokens ?? 0) - $cachedTokens);
        $completionTokens = $log->completion_tokens ?? 0;

        $band = isset($rates['peak_hours_utc']) && $this->isPeakHour($log->created_at, $rates['peak_hours_utc'])
            ? 'peak'
            : 'off_peak';

        return ($cachedTokens / 1_000_000) * $this->rateFor($rates['input_cache_hit_per_million'], $band)
            + ($cacheMissTokens / 1_000_000) * $this->rateFor($rates['input_cache_miss_per_million'], $band)
            + ($completionTokens / 1_000_000) * $this->rateFor($rates['output_per_million'], $band);
    }

    /**
     * @param  float|array{peak: float, off_peak: float}  $rate
     */
    private function rateFor(float|array $rate, string $band): float
    {
        return is_array($rate) ? $rate[$band] : $rate;
    }

    /**
     * @param  array<int, array{0: int, 1: int}>  $peakHoursUtc  half-open [start, end) UTC hour ranges
     */
    private function isPeakHour(Carbon $createdAt, array $peakHoursUtc): bool
    {
        $hour = $createdAt->clone()->utc()->hour;

        foreach ($peakHoursUtc as [$start, $end]) {
            if ($hour >= $start && $hour < $end) {
                return true;
            }
        }

        return false;
    }
}
