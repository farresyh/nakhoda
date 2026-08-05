<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 slice 2 (docs/prd.md §10, docs/adr.md ADR-023 #8) — the
 * sufficiency-gate cut-off, deliberately a configurable setting rather than
 * a hardcoded constant, since the 0.75 starting value is an educated guess
 * with no real usage data behind it yet (see docs/progress.md's open items).
 * Null means "use the platform default" — same pattern as
 * compliance_reminder_text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->float('retrieval_similarity_threshold')->nullable()->after('compliance_reminder_text');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('retrieval_similarity_threshold');
        });
    }
};
