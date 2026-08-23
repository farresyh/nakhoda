<?php

namespace App\Http\Controllers;

use App\Models\LlmUsageLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-069 #4. Backs Next.js's completion.ts/roleplay/completion.ts/
 * roleplay/coaching.ts/transcription.ts — called from the same `after()`
 * fire-and-forget spot each of those already uses for `fillInMessage()`
 * (ADR-023 #7's write-ahead pattern), so a failure here never delays or
 * breaks the response the agent already received. Deliberately no
 * `internal` middleware (unlike /api/llm-credentials) — the worst case of a
 * forged call is a skewed cost estimate for the caller's own org, not a
 * secret leak, so the plain auth:sanctum bar every other agent/leader route
 * uses is proportionate here.
 *
 * transcription_long (DeepInfraTranscriptionService, Laravel-side queued
 * job) never calls this HTTP endpoint — it writes the row directly in PHP,
 * no round-trip needed since it's already in Laravel.
 */
class LlmUsageLogController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'max:50'],
            'model' => ['required', 'string', 'max:100'],
            'purpose' => ['required', Rule::in(['chat', 'roleplay_turn', 'coaching', 'transcription_short', 'knowledge_builder'])],
            'prompt_tokens' => ['nullable', 'integer', 'min:0'],
            'cached_tokens' => ['nullable', 'integer', 'min:0'],
            'completion_tokens' => ['nullable', 'integer', 'min:0'],
            'audio_seconds' => ['nullable', 'integer', 'min:0'],
        ]);

        // Always the acting agent's own usage — never a payload field, so
        // there's no cross-agent attribution to validate.
        $data['agent_id'] = $request->user()->id;

        $log = LlmUsageLog::create($data);

        return response()->json(['llm_usage_log' => $log], 201);
    }
}
