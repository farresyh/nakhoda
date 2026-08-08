<?php

return [
    // Security Slice 6 MEDIUM fix — shared secret between this backend and
    // Next.js's server-side backendFetch(), required by EnsureRequestIsInternal
    // on routes that must never be reachable from a browser even with a
    // valid Sanctum session (currently just GET /api/llm-credentials).
    'api_secret' => env('INTERNAL_API_SECRET'),
];
