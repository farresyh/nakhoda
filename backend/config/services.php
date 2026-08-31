<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    // Embeddings only (docs/adr.md ADR-004/ADR-006) — LLM completion is
    // called from frontend/, never from here. `transcribe_key` (ADR-084) is
    // the platform's own OpenAI key for long-recording transcription
    // (OpenAiTranscriptionService, gpt-transcribe) — deliberately a separate
    // key from `key` for cost-tracking isolation, same reasoning as
    // frontend's OPENAI_ROLEPLAY_API_KEY split (ADR-027).
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'transcribe_key' => env('OPENAI_TRANSCRIBE_API_KEY'),
    ],

    // docs/adr.md ADR-040 #2/#6 — long-recording transcription only
    // (TranscribeRecordingAnalysis job, chunked). The short-clip voice-to-text
    // path's Groq key lives in frontend/.env.local instead (/llm/transcribe,
    // ADR-004's "completion calls happen in Next.js" split) — same value can
    // be used in both places, same pattern as OPENAI_API_KEY existing in both
    // backend/.env (embeddings) and frontend/.env.local (roleplay).
    'groq' => [
        'key' => env('GROQ_API_KEY'),
    ],

    // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick (PAYG blocked).
    'deepinfra' => [
        'key' => env('DEEPINFRA_API_KEY'),
    ],

    // docs/adr.md ADR-069 #7 — platform-level balance check only
    // (DeepSeekBalanceService, Balance Provider page). LLM completion
    // itself is still called from frontend/ (ADR-004) — this is the one
    // exception where Laravel talks to DeepSeek directly, same key value
    // as frontend/.env.local's DEEPSEEK_API_KEY.
    'deepseek' => [
        'key' => env('DEEPSEEK_API_KEY'),
    ],

    // docs/adr.md ADR-086 — ElevenLabs Scribe v2 for Analyze a Recording
    // transcription with speaker diarization & live balance check.
    'elevenlabs' => [
        'key' => env('ELEVENLABS_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
