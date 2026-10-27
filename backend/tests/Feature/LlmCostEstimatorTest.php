<?php

namespace Tests\Feature;

use App\Models\LlmUsageLog;
use App\Services\LlmCostEstimator;
use App\Services\OpenAiVisionOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * docs/adr.md ADR-069 #5 — cost computed at report-time from config/
 * llm-rates.php, never stored. Rates asserted here are the real values in
 * that file (not re-derived) — if the config changes, update these too.
 */
class LlmCostEstimatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_gpt_4o_cost_uses_flat_cache_hit_and_miss_rates(): void
    {
        $log = LlmUsageLog::factory()->create([
            'provider' => 'openai',
            'model' => 'gpt-4o',
            'purpose' => 'roleplay_turn',
            'prompt_tokens' => 1_000_000,
            'cached_tokens' => 400_000,
            'completion_tokens' => 1_000_000,
        ]);

        $cost = app(LlmCostEstimator::class)->estimate($log);

        // 400k cached @ $1.25/M + 600k cache-miss @ $2.50/M + 1M output @ $10/M
        $expected = (400_000 / 1_000_000) * 1.25 + (600_000 / 1_000_000) * 2.50 + 10.00;
        $this->assertEqualsWithDelta($expected, $cost, 0.0001);
    }

    public function test_deepseek_cost_uses_off_peak_rate_outside_peak_hours(): void
    {
        // 12:00 UTC is outside both peak windows (01:00-04:00, 06:00-10:00).
        $log = LlmUsageLog::factory()->create([
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => 1_000_000,
            'cached_tokens' => 0,
            'completion_tokens' => 1_000_000,
            'created_at' => Carbon::create(2026, 8, 19, 12, 0, 0, 'UTC'),
        ]);

        $cost = app(LlmCostEstimator::class)->estimate($log);

        $expected = 0.22 + 0.66; // off-peak cache-miss input + off-peak output, 1M tokens each
        $this->assertEqualsWithDelta($expected, $cost, 0.0001);
    }

    public function test_deepseek_cost_doubles_during_peak_hours(): void
    {
        // 02:00 UTC falls in the 01:00-04:00 peak window.
        $log = LlmUsageLog::factory()->create([
            'provider' => 'deepseek',
            'model' => 'deepseek-chat',
            'purpose' => 'chat',
            'prompt_tokens' => 1_000_000,
            'cached_tokens' => 0,
            'completion_tokens' => 1_000_000,
            'created_at' => Carbon::create(2026, 8, 19, 2, 0, 0, 'UTC'),
        ]);

        $cost = app(LlmCostEstimator::class)->estimate($log);

        $expected = 0.44 + 1.32; // peak cache-miss input + peak output, 1M tokens each
        $this->assertEqualsWithDelta($expected, $cost, 0.0001);
    }

    public function test_every_completion_label_the_app_can_write_has_a_rate(): void
    {
        // Cost is looked up by the label stored on the row, and a missing key returns 0.0
        // silently — so changing the label without adding its rate makes every new turn
        // look free. The label moved from the retired alias to `deepseek-flash`; both must
        // price identically, because they are the same served model.
        //
        // Every label below is written by a live producer, so the list is not "the models we
        // like" — it is the set of rows the usage report will actually sum:
        //   deepseek-flash — chat completion (frontend/src/lib/ai/provider.ts)
        //   deepseek-chat  — the retired alias, still on historical rows
        //   gpt-4o         — roleplay turns (provider.ts, roleplay client)
        //   gpt-4o-mini    — web-search answers (frontend/src/lib/chat/webSearch.ts) and
        //                    scanned-PDF OCR (backend OpenAiVisionOcrService)
        $labels = ['deepseek-chat', 'deepseek-flash', 'gpt-4o', 'gpt-4o-mini'];

        $at = Carbon::create(2026, 8, 19, 12, 0, 0, 'UTC');
        $costs = [];

        foreach ($labels as $model) {
            $log = LlmUsageLog::factory()->create([
                'provider' => 'deepseek',
                'model' => $model,
                'purpose' => 'chat',
                'prompt_tokens' => 1_000_000,
                'cached_tokens' => 0,
                'completion_tokens' => 1_000_000,
                'created_at' => $at,
            ]);

            $costs[$model] = app(LlmCostEstimator::class)->estimate($log);
        }

        foreach ($labels as $model) {
            $this->assertGreaterThan(0.0, $costs[$model], "a missing rate prices {$model} at 0.0");
        }

        $this->assertEqualsWithDelta($costs['deepseek-chat'], $costs['deepseek-flash'], 0.0001);
    }

    public function test_ocr_service_model_label_has_a_rate(): void
    {
        // The OCR label is declared in one place now, so this assertion follows it
        // instead of repeating the string: change the model and this goes red rather
        // than silently pricing every scanned page at zero.
        $this->assertIsArray(
            config('llm-rates.token_models.'.OpenAiVisionOcrService::MODEL),
            'OpenAiVisionOcrService::MODEL has no token_models rate entry'
        );
    }

    public function test_transcription_cost_uses_per_minute_duration_rate(): void
    {
        $log = LlmUsageLog::factory()->create([
            'provider' => 'deepinfra',
            'model' => 'whisper-large-v3-turbo',
            'purpose' => 'transcription_short',
            'prompt_tokens' => null,
            'cached_tokens' => null,
            'completion_tokens' => null,
            'audio_seconds' => 600, // 10 minutes
        ]);

        $cost = app(LlmCostEstimator::class)->estimate($log);

        $this->assertEqualsWithDelta(10 * 0.0002, $cost, 0.00001);
    }

    public function test_long_path_transcription_uses_the_full_model_rate_not_turbo(): void
    {
        $log = LlmUsageLog::factory()->create([
            'provider' => 'deepinfra',
            'model' => 'whisper-large-v3',
            'purpose' => 'transcription_long',
            'prompt_tokens' => null,
            'cached_tokens' => null,
            'completion_tokens' => null,
            'audio_seconds' => 600,
        ]);

        $cost = app(LlmCostEstimator::class)->estimate($log);

        $this->assertEqualsWithDelta(10 * 0.00045, $cost, 0.00001);
    }

    public function test_unknown_model_estimates_zero_rather_than_erroring(): void
    {
        $log = LlmUsageLog::factory()->create([
            'provider' => 'someone-new',
            'model' => 'not-in-the-rate-table',
            'purpose' => 'chat',
            'prompt_tokens' => 1000,
            'cached_tokens' => 0,
            'completion_tokens' => 1000,
        ]);

        $this->assertSame(0.0, app(LlmCostEstimator::class)->estimate($log));
    }

    public function test_estimate_total_sums_across_mixed_token_and_duration_logs(): void
    {
        $tokenLog = LlmUsageLog::factory()->create([
            'model' => 'gpt-4o',
            'purpose' => 'roleplay_turn',
            'prompt_tokens' => 1_000_000,
            'cached_tokens' => 0,
            'completion_tokens' => 0,
        ]);
        $durationLog = LlmUsageLog::factory()->create([
            'model' => 'whisper-large-v3-turbo',
            'purpose' => 'transcription_short',
            'prompt_tokens' => null,
            'cached_tokens' => null,
            'completion_tokens' => null,
            'audio_seconds' => 60,
        ]);

        $total = app(LlmCostEstimator::class)->estimateTotal(LlmUsageLog::all());

        $this->assertEqualsWithDelta(2.50 + 0.0002, $total, 0.0001);
    }
}
