<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 (docs/prd.md HOME-3, docs/adr.md ADR-028 #17) — leader-customizable
 * quick-start prompt suggestions shown on the agent home dashboard. Same
 * "minimal, deliberately incomplete" pattern as compliance_reminder_text
 * (ADR-023 #11) and both similarity thresholds: null means "use the
 * hardcoded platform default array", no Settings UI to edit this yet
 * (Phase 8, tinker-only until then).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->json('quick_start_prompts')->nullable()->after('unanswered_similarity_threshold');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('quick_start_prompts');
        });
    }
};
