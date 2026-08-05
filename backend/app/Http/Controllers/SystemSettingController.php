<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * CHAT-14 (docs/prd.md §8.3) — the only thing exposed from `system_settings`
 * so far is the compliance reminder, read by every authenticated user (not
 * leader-only, since agents are the ones who need to see it near the chat
 * input). No write endpoint yet — setting it is Phase 8's Settings UI
 * (AUDIT-4); this table stays read-only from the API's point of view until
 * then (docs/adr.md ADR-023 #11).
 */
class SystemSettingController extends Controller
{
    public function show(Request $request)
    {
        $settings = $request->user()->organization->systemSetting;

        return response()->json([
            'compliance_reminder_text' => $settings?->compliance_reminder_text,
        ]);
    }
}
