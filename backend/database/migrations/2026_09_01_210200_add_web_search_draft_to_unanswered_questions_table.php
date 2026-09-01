<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-087 — adds web_search_query, web_draft_answer, and
 * web_search_sources to unanswered_questions table for the self-learning
 * flywheel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unanswered_questions', function (Blueprint $table) {
            $table->text('web_search_query')->nullable()->after('agent_selected_at');
            $table->text('web_draft_answer')->nullable()->after('web_search_query');
            $table->json('web_search_sources')->nullable()->after('web_draft_answer');
        });
    }

    public function down(): void
    {
        Schema::table('unanswered_questions', function (Blueprint $table) {
            $table->dropColumn(['web_search_query', 'web_draft_answer', 'web_search_sources']);
        });
    }
};

