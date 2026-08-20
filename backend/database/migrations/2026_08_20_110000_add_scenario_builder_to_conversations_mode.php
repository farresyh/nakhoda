<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-071 #1 — Scenario Builder reuses conversations/messages
 * exactly like Knowledge Builder did (ADR-035 #5), just a third `mode`
 * value. Leader-only enforcement lives in ConversationController::store(),
 * not here.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Laravel's enum() on pgsql is varchar+CHECK, not a native enum
            // type — Blueprint's enum()->change() emits invalid SQL here
            // (same issue ADR-039/ADR-070's migrations already documented),
            // so drop+re-add the CHECK constraint directly instead. Default
            // ('knowledge_assistant') and nullability are untouched, so no
            // Schema::table() call is needed at all.
            DB::statement('ALTER TABLE conversations DROP CONSTRAINT conversations_mode_check');
            DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_mode_check CHECK (mode IN ('knowledge_assistant', 'knowledge_builder', 'scenario_builder'))");

            return;
        }

        Schema::table('conversations', function (Blueprint $table) {
            $table->enum('mode', ['knowledge_assistant', 'knowledge_builder', 'scenario_builder'])
                ->default('knowledge_assistant')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE conversations DROP CONSTRAINT conversations_mode_check');
            DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_mode_check CHECK (mode IN ('knowledge_assistant', 'knowledge_builder'))");

            return;
        }

        Schema::table('conversations', function (Blueprint $table) {
            $table->enum('mode', ['knowledge_assistant', 'knowledge_builder'])
                ->default('knowledge_assistant')->change();
        });
    }
};
