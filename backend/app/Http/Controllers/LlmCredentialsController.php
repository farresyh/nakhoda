<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * docs/adr.md ADR-035 #1/#2 — server-to-server only. Called from Next.js's
 * backendFetch() (forwarding the caller's own Sanctum session), never from
 * the browser directly — a decrypted key only ever lives inside a single
 * Next.js Route Handler invocation's own server-side memory for the
 * duration of one completion call, never sent back to the browser.
 */
class LlmCredentialsController extends Controller
{
    public function show(Request $request)
    {
        $organization = $request->user()->organization;
        $isByok = $organization->llm_mode === 'byok';

        return response()->json([
            'llm_mode' => $organization->llm_mode,
            'deepseek_api_key' => $isByok ? $organization->byok_deepseek_api_key_encrypted : null,
            'openai_api_key' => $isByok ? $organization->byok_openai_api_key_encrypted : null,
            // docs/adr.md ADR-040 #13 — same llm_mode toggle, no separate flag.
            'groq_api_key' => $isByok ? $organization->byok_groq_api_key_encrypted : null,
            // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick, same toggle.
            'deepinfra_api_key' => $isByok ? $organization->byok_deepinfra_api_key_encrypted : null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
