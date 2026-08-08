<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-038 #6 — when the LLM re-ranker judges insufficient, its reasoning
 * about what specific information is missing gets stored here so both the
 * agent (via ResolvedQuestionView) and the leader (via the review screen)
 * can see exactly what knowledge gap needs to be filled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unanswered_questions', function (Blueprint $table) {
            $table->text('missing_context')->nullable()->after('resolution_answer_text');
        });
    }

    public function down(): void
    {
        Schema::table('unanswered_questions', function (Blueprint $table) {
            $table->dropColumn('missing_context');
        });
    }
};
