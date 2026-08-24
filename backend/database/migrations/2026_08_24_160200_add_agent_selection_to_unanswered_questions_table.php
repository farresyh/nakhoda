<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-080 #4 — informational only, does NOT change the `status`
 * enum/workflow (UQ-4). Filled in after the agent recovers via a
 * disambiguation option pick (ADR-080 #3), so the leader review screen can
 * show "agent self-resolved, picked: [label]" as extra context without
 * altering the review queue itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('unanswered_questions', function (Blueprint $table) {
            $table->text('agent_selected_chunk_label')->nullable()->after('missing_context');
            $table->timestamp('agent_selected_at')->nullable()->after('agent_selected_chunk_label');
        });
    }

    public function down(): void
    {
        Schema::table('unanswered_questions', function (Blueprint $table) {
            $table->dropColumn(['agent_selected_chunk_label', 'agent_selected_at']);
        });
    }
};
