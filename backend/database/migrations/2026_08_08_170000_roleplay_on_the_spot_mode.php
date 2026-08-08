<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-039. Quick Drill (ADR-033) is removed and replaced by the
 * On-the-Spot Coach mode. Two enum changes + one column drop:
 *
 * - roleplay_sessions.mode: quick_drill → on_the_spot (no third mode — Quick
 *   Drill is gone entirely, ADR-039 #1)
 * - roleplay_messages.role: add 'coach' (the on-the-spot AI is a coach, not
 *   a simulated customer — ADR-039 #2)
 * - roleplay_messages.round_feedback: dropped (per-round DeepSeek tip was
 *   Quick-Drill-only, ADR-039 #6)
 *
 * Laravel's $table->enum() on this codebase's Postgres creates a varchar
 * column + CHECK constraint (verified against dev Postgres, not a native
 * enum type) — same pattern the response_status migrations used. pgsql
 * needs the constraint dropped and re-added with the new value list;
 * sqlite (tests) goes through Blueprint's ->change() which handles it fine.
 */
return new class extends Migration
{
    private const OLD_MODE_VALUES = ['full_scenario', 'quick_drill'];

    private const NEW_MODE_VALUES = ['full_scenario', 'on_the_spot'];

    private const OLD_ROLE_VALUES = ['agent', 'simulated_customer'];

    private const NEW_ROLE_VALUES = ['agent', 'simulated_customer', 'coach'];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // mode: rename the existing value (data-preserving) then re-add
            // the constraint without quick_drill.
            DB::statement('UPDATE roleplay_sessions SET mode = \'on_the_spot\' WHERE mode = \'quick_drill\'');
            DB::statement('ALTER TABLE roleplay_sessions DROP CONSTRAINT roleplay_sessions_mode_check');
            DB::statement($this->checkConstraintSql(
                'roleplay_sessions',
                'mode',
                self::NEW_MODE_VALUES
            ));

            // role: re-add the constraint with 'coach' allowed.
            DB::statement('ALTER TABLE roleplay_messages DROP CONSTRAINT roleplay_messages_role_check');
            DB::statement($this->checkConstraintSql(
                'roleplay_messages',
                'role',
                self::NEW_ROLE_VALUES
            ));

            Schema::table('roleplay_messages', function (Blueprint $table) {
                $table->dropColumn('round_feedback');
            });

            return;
        }

        // sqlite (tests) — Blueprint handles varchar+CHECK changes directly.
        Schema::table('roleplay_messages', function (Blueprint $table) {
            $table->enum('role', self::NEW_ROLE_VALUES)->change();
            $table->dropColumn('round_feedback');
        });

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->enum('mode', self::NEW_MODE_VALUES)->default('full_scenario')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Reverse: allow quick_drill again in the constraint (existing
            // on_the_spot rows stay — a real rollback would migrate them
            // back, but there's no data-preserving reverse of the rename
            // that also respects already-created on_the_spot rows).
            DB::statement('ALTER TABLE roleplay_sessions DROP CONSTRAINT roleplay_sessions_mode_check');
            DB::statement($this->checkConstraintSql(
                'roleplay_sessions',
                'mode',
                self::OLD_MODE_VALUES
            ));

            DB::statement('ALTER TABLE roleplay_messages DROP CONSTRAINT roleplay_messages_role_check');
            DB::statement($this->checkConstraintSql(
                'roleplay_messages',
                'role',
                self::OLD_ROLE_VALUES
            ));

            Schema::table('roleplay_messages', function (Blueprint $table) {
                $table->text('round_feedback')->nullable();
            });

            return;
        }

        Schema::table('roleplay_messages', function (Blueprint $table) {
            $table->enum('role', self::OLD_ROLE_VALUES)->change();
            $table->text('round_feedback')->nullable();
        });

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->enum('mode', self::OLD_MODE_VALUES)->default('full_scenario')->change();
        });
    }

    private function checkConstraintSql(string $table, string $column, array $values): string
    {
        $list = collect($values)->map(fn (string $value) => "'{$value}'")->implode(', ');

        return "ALTER TABLE {$table} ADD CONSTRAINT {$table}_{$column}_check CHECK ({$column} IN ({$list}))";
    }
};
