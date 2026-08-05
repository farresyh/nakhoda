<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (docs/prd.md §8.10 UQ-3, docs/adr.md ADR-024 #3) — grouping
 * cut-off for "substantially similar" unanswered questions. Deliberately a
 * separate setting from retrieval_similarity_threshold (ADR-023 #8): this
 * compares question-to-question paraphrase similarity, not question-to-
 * answer, so it starts at a stricter 0.85 default rather than 0.75. Null
 * means "use the platform default", same pattern as every other setting on
 * this table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->float('unanswered_similarity_threshold')->nullable()->after('retrieval_similarity_threshold');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('unanswered_similarity_threshold');
        });
    }
};
