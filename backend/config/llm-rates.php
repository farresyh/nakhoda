<?php

// docs/adr.md ADR-069 #5. Estimates only, for the Usage Analytics "estimated
// cost" column — never trust a provider's own self-reported cost field
// (DeepInfra's is confirmed wrong, ~100x in one real test — ADR-042 #4/
// ADR-062); this file is the only source of truth for pricing, deliberately
// separate from the tokens/duration logged in llm_usage_logs so a price
// change never needs a data backfill.
//
// Prices verified 2026-08-19 against each provider's own pricing page.
// DeepSeek and OpenAI both revise pricing periodically — re-check before
// trusting these numbers for anything beyond a rough estimate, same
// "unvalidated, adjust when real data lands" posture docs/progress.md
// already carries for the quota/tier numbers.

return [

    // USD per 1,000,000 tokens. A rate is either a flat float, or an
    // array{peak: float, off_peak: float} paired with 'peak_hours_utc'.
    'token_models' => [

        // api-docs.deepseek.com/quick_start/pricing. Two keys carry the same
        // numbers on purpose: cost is looked up by the `model` label stored in
        // `llm_usage_logs` (ADR-069 #5), so every label that can appear needs a
        // rate. `deepseek-chat` is the retired alias (historical rows only —
        // it is served as `deepseek-flash`; confirmed by a live call on
        // 2026-10-26 whose response echoed "model":"deepseek-flash"), and
        // `deepseek-flash` is the id the app pins now. A missing key returns
        // 0.0 silently, which is why `LlmCostEstimatorTest` asserts both.
        // Cache-hit input tokens are ~20-30x cheaper than cache-miss.
        // Peak = 01:00-04:00 and 06:00-10:00 UTC (2x off-peak rate).
        'deepseek-chat' => [
            'peak_hours_utc' => [[1, 4], [6, 10]],
            'input_cache_hit_per_million' => ['peak' => 0.014, 'off_peak' => 0.007],
            'input_cache_miss_per_million' => ['peak' => 0.44, 'off_peak' => 0.22],
            'output_per_million' => ['peak' => 1.32, 'off_peak' => 0.66],
        ],

        'deepseek-flash' => [
            'peak_hours_utc' => [[1, 4], [6, 10]],
            'input_cache_hit_per_million' => ['peak' => 0.014, 'off_peak' => 0.007],
            'input_cache_miss_per_million' => ['peak' => 0.44, 'off_peak' => 0.22],
            'output_per_million' => ['peak' => 1.32, 'off_peak' => 0.66],
        ],

        // developers.openai.com/api/docs/models/gpt-4o — flat, no peak/
        // off-peak pricing.
        'gpt-4o' => [
            'input_cache_hit_per_million' => 1.25,
            'input_cache_miss_per_million' => 2.50,
            'output_per_million' => 10.00,
        ],

        // developers.openai.com/api/docs/models/gpt-4o-mini — flat, verified
        // 2026-10-27 against the model page ($0.15 input / $0.075 cached input
        // / $0.60 output per 1M). Two live producers write this label and both
        // were priced at 0.0 before this entry existed: web-search answers
        // (frontend `webSearch.ts`, billed from `chat/completion.ts`) and
        // scanned-PDF OCR (backend `OpenAiVisionOcrService`). The model page
        // marks gpt-4o-mini `Deprecated`, so treat this as the current rate for
        // a model that still serves — moving off it is a separate decision.
        'gpt-4o-mini' => [
            'input_cache_hit_per_million' => 0.075,
            'input_cache_miss_per_million' => 0.15,
            'output_per_million' => 0.60,
        ],

    ],

    // USD per minute of audio.
    'duration_models' => [
        // docs/adr.md ADR-086 — ElevenLabs Scribe v2 ($0.22/hour = $0.003666/minute).
        'scribe_v2' => 0.00367,
        // docs/adr.md ADR-084 — both transcription paths (long: backend
        // OpenAiTranscriptionService; short: frontend/src/lib/ai/
        // transcription.ts) now run on OpenAI gpt-transcribe. ~10x the old
        // whisper-large-v3 rate, ~22x turbo — deliberate, quality over cost
        // (still sub-$0.50 for a 90-minute recording).
        'gpt-transcribe' => 0.0045,
        // docs/adr.md ADR-042 #1 — DeepInfra short-clip path, kept as a
        // dormant fallback rate (see DeepInfraTranscriptionService).
        'whisper-large-v3-turbo' => 0.0002,
        // docs/adr.md ADR-062 — DeepInfra long-recording path, dormant
        // fallback. Full model not turbo — a materially different rate,
        // don't collapse the two into one entry.
        'whisper-large-v3' => 0.00045,
    ],

];
