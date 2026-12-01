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

    // Embeddings + Vision OCR (ADR-004/ADR-006/ADR-090) — LLM chat/roleplay
    // completions run in frontend/, never from here.
    'openai' => [
        'key' => env('OPENAI_API_KEY'),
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
