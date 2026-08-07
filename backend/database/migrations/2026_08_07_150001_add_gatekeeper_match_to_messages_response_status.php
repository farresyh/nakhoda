<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bug found while designing ADR-032 slice 1's UsageService: the gatekeeper
 * layer 3 exact-match short-circuit (completion.ts's respondInstantly call
 * for retrieval.gatekeeper_match, zero LLM cost) has been storing
 * response_status='answered' since Phase 4 — the exact same value a
 * genuinely LLM-generated turn gets. ADR-029 #7 needs to count only the
 * latter for chat-quota purposes, and the two are currently
 * indistinguishable in the data. Splits them into their own enum value;
 * no existing code or test relied on gatekeeper-match being stored as
 * 'answered' specifically (confirmed by grep before writing this).
 *
 * Blueprint's enum()->change() generates an invalid combined
 * "ALTER COLUMN ... TYPE ... CHECK (...)" statement on Postgres (Postgres
 * doesn't allow a CHECK clause inline in ALTER COLUMN TYPE) — confirmed by
 * hitting the syntax error against real dev Postgres before writing this
 * driver-specific version. Sqlite (tests) has no named constraint to drop,
 * so the Blueprint ->change() approach (which already works fine there,
 * verified via the full test suite) stays the path for that driver.
 */
return new class extends Migration
{
    private const OLD_VALUES = ['answered', 'canned', 'blocked', 'insufficient', 'in_progress', 'sync_failed'];

    private const NEW_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'in_progress', 'sync_failed'];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT messages_response_status_check');
            DB::statement($this->checkConstraintSql(self::NEW_VALUES));

            return;
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->enum('response_status', self::NEW_VALUES)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT messages_response_status_check');
            DB::statement($this->checkConstraintSql(self::OLD_VALUES));

            return;
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->enum('response_status', self::OLD_VALUES)->nullable()->change();
        });
    }

    private function checkConstraintSql(array $values): string
    {
        $list = collect($values)->map(fn (string $value) => "'{$value}'")->implode(', ');

        return "ALTER TABLE messages ADD CONSTRAINT messages_response_status_check CHECK (response_status IN ({$list}))";
    }
};
