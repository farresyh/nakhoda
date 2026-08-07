<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-035 #5 — AI Knowledge Builder (BUILD-1) reuses
 * conversations/messages rather than a second table; `mode` distinguishes
 * a leader-teaching thread from a normal agent Knowledge Assistant thread.
 * Default keeps every existing conversation `knowledge_assistant` — zero
 * behavior change for Phase 4/5's conversations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->enum('mode', ['knowledge_assistant', 'knowledge_builder'])
                ->default('knowledge_assistant')->after('agent_id');
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
    }
};
