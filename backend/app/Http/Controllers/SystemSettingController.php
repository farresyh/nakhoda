<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * CHAT-14 (docs/prd.md §8.3) + ADR-035 #3 + ADR-037 Slice 1 — everything an
 * agent needs to read out of `system_settings` (compliance reminder, welcome
 * message, fallback message, enabled_languages), read by every authenticated
 * user (not leader-only, since agents are the ones consuming this). Write
 * access lives on the leader-only SettingsController (`/leader/settings`,
 * ADR-035) — this controller stays read-only.
 */
class SystemSettingController extends Controller
{
    public function show(Request $request)
    {
        $settings = $request->user()->organization->systemSetting;

        return response()->json([
            'compliance_reminder_text' => $settings?->compliance_reminder_text,
            'welcome_message' => $settings?->welcome_message,
            'fallback_message' => $settings?->fallback_message,
            // docs/adr.md ADR-037 Slice 1 — language centralization; every
            // authenticated user (agent or leader) needs to read the org's
            // configured language for both completion routing and UI pre-fill.
            'enabled_languages' => $settings?->enabled_languages,
            // docs/adr.md ADR-082 #2 — null means "use the platform default
            // (3)"; completion.ts resolves that default, not this endpoint.
            'chat_memory_turn_window' => $settings?->chat_memory_turn_window,
            // docs/adr.md ADR-087 — web search fallback toggle (defaults to true).
            'enable_web_search_fallback' => (bool) ($settings?->enable_web_search_fallback ?? true),
        ]);
    }
}
