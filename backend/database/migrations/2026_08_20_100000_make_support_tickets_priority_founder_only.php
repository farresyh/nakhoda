<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-070 #7 — corrected same-session: priority is a
 * platform_admin-only triage/filter tool, not something a submitter ever
 * sets. Nullable, no default — a ticket starts with no priority until the
 * founder assigns one, rather than every ticket meaninglessly defaulting to
 * "medium".
 *
 * pgsql's enum is a varchar+CHECK constraint (same as roleplay_sessions.difficulty,
 * see 2026_08_08_170001's docblock) — Blueprint's enum()->change() generates
 * invalid SQL when combined with dropping the default/not-null in one
 * statement, so drop the constraint, alter, re-add it, same established
 * workaround.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE support_tickets DROP CONSTRAINT support_tickets_priority_check');
            DB::statement('ALTER TABLE support_tickets ALTER COLUMN priority DROP NOT NULL');
            DB::statement('ALTER TABLE support_tickets ALTER COLUMN priority DROP DEFAULT');
            DB::statement($this->checkSql());

            return;
        }

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->enum('priority', ['low', 'medium', 'high'])->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        // Backfill: no ticket should end up NOT NULL with a null value.
        DB::table('support_tickets')->whereNull('priority')->update(['priority' => 'medium']);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE support_tickets DROP CONSTRAINT support_tickets_priority_check');
            DB::statement("ALTER TABLE support_tickets ALTER COLUMN priority SET DEFAULT 'medium'");
            DB::statement('ALTER TABLE support_tickets ALTER COLUMN priority SET NOT NULL');
            DB::statement($this->checkSql());

            return;
        }

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->enum('priority', ['low', 'medium', 'high'])->nullable(false)->default('medium')->change();
        });
    }

    private function checkSql(): string
    {
        return "ALTER TABLE support_tickets ADD CONSTRAINT support_tickets_priority_check CHECK (priority IN ('low', 'medium', 'high'))";
    }
};
