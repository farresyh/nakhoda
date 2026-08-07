<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-035 #3 — same "null = platform default" pattern as
 * compliance_reminder_text/both similarity thresholds/quick_start_prompts.
 * `fallback_message` overrides frontend's hardcoded INSUFFICIENT_KNOWLEDGE_REPLY
 * when set; `welcome_message` shows on the agent home dashboard;
 * `enabled_languages` is informational only for MVP — no functional gate
 * reads it yet (ADR-035 #3's explicit consequence, not an oversight).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->text('welcome_message')->nullable()->after('quick_start_prompts');
            $table->text('fallback_message')->nullable()->after('welcome_message');
            $table->json('enabled_languages')->nullable()->after('fallback_message');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn(['welcome_message', 'fallback_message', 'enabled_languages']);
        });
    }
};
