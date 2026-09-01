<?php

namespace App\Http\Controllers;

use App\Models\SystemSetting;
use Illuminate\Http\Request;

/**
 * AUDIT-4 (docs/prd.md §8.14, docs/adr.md ADR-035 #3). Leader-only — kept
 * separate from the agent+leader-readable GET /api/system-settings
 * (compliance reminder + welcome/fallback text, unchanged shape there).
 * BYOK keys are write-only from this API's point of view (ADR-035 #1) —
 * show() only ever reports whether a key is configured, never the key
 * itself; once saved, it can be replaced but never read back.
 */
class SettingsController extends Controller
{
    public function show(Request $request)
    {
        $organization = $request->user()->organization;
        $settings = $organization->systemSetting;

        return response()->json([
            'organization' => [
                'display_name' => $organization->display_name,
                'llm_mode' => $organization->llm_mode,
                'byok_deepseek_key_configured' => filled($organization->byok_deepseek_api_key_encrypted),
                'byok_openai_key_configured' => filled($organization->byok_openai_api_key_encrypted),
                // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick, same toggle.
                'byok_deepinfra_key_configured' => filled($organization->byok_deepinfra_api_key_encrypted),
            ],
            'system_settings' => [
                'compliance_reminder_text' => $settings?->compliance_reminder_text,
                'welcome_message' => $settings?->welcome_message,
                'fallback_message' => $settings?->fallback_message,
                'enabled_languages' => $settings?->enabled_languages,
                'enable_web_search_fallback' => (bool) ($settings?->enable_web_search_fallback ?? true),
            ],
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'display_name' => ['sometimes', 'string', 'max:255'],
            'llm_mode' => ['sometimes', 'in:platform,byok'],
            // Security Slice 6 LOW fix — no max-length previously, an
            // unbounded string was written straight into an encrypted
            // column. Real API keys are well under 200 chars; 500 leaves
            // headroom without allowing an arbitrarily large payload.
            'byok_deepseek_api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
            'byok_openai_api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
            // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick.
            'byok_deepinfra_api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
            'compliance_reminder_text' => ['sometimes', 'nullable', 'string'],
            'welcome_message' => ['sometimes', 'nullable', 'string'],
            'fallback_message' => ['sometimes', 'nullable', 'string'],
            'enabled_languages' => ['sometimes', 'nullable', 'array'],
            'enabled_languages.*' => ['string'],
            'enable_web_search_fallback' => ['sometimes', 'boolean'],
        ]);

        $organization = $request->user()->organization;

        $organizationUpdates = array_intersect_key($data, array_flip(['display_name', 'llm_mode']));
        // Only touch a key column when the request actually included that
        // field — omitting it means "leave the stored key untouched",
        // never a silent wipe just because the leader edited another field.
        if ($request->has('byok_deepseek_api_key')) {
            $organizationUpdates['byok_deepseek_api_key_encrypted'] = $data['byok_deepseek_api_key'];
        }
        if ($request->has('byok_openai_api_key')) {
            $organizationUpdates['byok_openai_api_key_encrypted'] = $data['byok_openai_api_key'];
        }
        if ($request->has('byok_deepinfra_api_key')) {
            $organizationUpdates['byok_deepinfra_api_key_encrypted'] = $data['byok_deepinfra_api_key'];
        }

        // docs/adr.md ADR-035 #1 (extended by ADR-040 #13, provider swapped
        // per ADR-042) — fail closed: byok can't be turned on unless all
        // three keys are non-blank once this request's own changes are
        // applied, so a call site can never silently fall back to the
        // platform key at completion-time because the org "forgot" one.
        $resolvedMode = $organizationUpdates['llm_mode'] ?? $organization->llm_mode;
        if ($resolvedMode === 'byok') {
            $resolvedDeepseekKey = array_key_exists('byok_deepseek_api_key_encrypted', $organizationUpdates)
                ? $organizationUpdates['byok_deepseek_api_key_encrypted']
                : $organization->byok_deepseek_api_key_encrypted;
            $resolvedOpenaiKey = array_key_exists('byok_openai_api_key_encrypted', $organizationUpdates)
                ? $organizationUpdates['byok_openai_api_key_encrypted']
                : $organization->byok_openai_api_key_encrypted;
            $resolvedDeepinfraKey = array_key_exists('byok_deepinfra_api_key_encrypted', $organizationUpdates)
                ? $organizationUpdates['byok_deepinfra_api_key_encrypted']
                : $organization->byok_deepinfra_api_key_encrypted;

            abort_if(
                blank($resolvedDeepseekKey) || blank($resolvedOpenaiKey) || blank($resolvedDeepinfraKey),
                422,
                'Enabling BYOK requires a DeepSeek, an OpenAI, and a DeepInfra API key to be set.'
            );
        }

        if ($organizationUpdates !== []) {
            $organization->update($organizationUpdates);
        }

        $settingsUpdates = array_intersect_key($data, array_flip([
            'compliance_reminder_text', 'welcome_message', 'fallback_message', 'enabled_languages',
            'enable_web_search_fallback',
        ]));
        if ($settingsUpdates !== []) {
            SystemSetting::query()->updateOrCreate(
                ['organization_id' => $organization->id],
                $settingsUpdates
            );
        }

        return $this->show($request);
    }
}
