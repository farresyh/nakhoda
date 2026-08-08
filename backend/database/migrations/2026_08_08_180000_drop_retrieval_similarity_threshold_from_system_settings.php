<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cleanup migration flagged as deferred back when ADR-038 was built
 * (docs/adr.md ADR-038, docs/progress.md): the numeric sufficiency gate this
 * column configured was fully replaced by the LLM semantic re-ranker — no
 * code path reads it any more (confirmed via repo-wide grep before writing
 * this migration). Kept in schema at the time for rollback safety; rollback
 * never happened, dropping now. unanswered_similarity_threshold (a distinct
 * setting, ADR-024 #3) is untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('retrieval_similarity_threshold');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->float('retrieval_similarity_threshold')->nullable()->after('compliance_reminder_text');
        });
    }
};
