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

        // api-docs.deepseek.com/quick_start/pricing — the deepseek-chat
        // alias frontend/src/lib/ai/provider.ts calls currently resolves
        // to deepseek-v4-flash server-side (confirmed via a live API call
        // this session, response echoed back "model":"deepseek-v4-flash").
        // Cache-hit input tokens are ~20-30x cheaper than cache-miss.
        // Peak = 01:00-04:00 and 06:00-10:00 UTC (2x off-peak rate).
        'deepseek-chat' => [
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

    ],

    // USD per minute of audio.
    'duration_models' => [
        // docs/adr.md ADR-042 #1 — short-clip path (frontend/src/lib/ai/
        // transcription.ts).
        'whisper-large-v3-turbo' => 0.0002,
        // docs/adr.md ADR-062 — long-recording path (backend
        // DeepInfraTranscriptionService), full model not turbo, swapped
        // deliberately for the hallucination fix — a materially different
        // rate, don't collapse the two into one entry.
        'whisper-large-v3' => 0.00045,
    ],

];
