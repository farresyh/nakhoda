<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-039 #5/#7/#8. Evaluation method (ADR-034) is gone —
 * methodology is now a single embedded default in the frontend
 * (DEFAULT_SALES_METHODOLOGY), no per-training-type/scenario/session config.
 *
 * - drop roleplay_training_types.evaluation_method
 * - drop roleplay_scenarios.evaluation_method
 * - drop roleplay_sessions.evaluation_method
 *
 * On-the-Spot sessions (ADR-039 #1) have no scenario, so the scenario-derived
 * snapshot columns on roleplay_sessions must become nullable — they stay
 * populated exactly as before for full_scenario sessions.
 *
 * roleplay_scenarios.training_type_id becomes nullable (ADR-039 #7) — the
 * dropdown stays in the form but is no longer required.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // difficulty carries a CHECK constraint (varchar+CHECK, not a
            // native enum — see ADR-039 migration 170000's docblock); the
            // Blueprint enum()->change() path generates invalid SQL on pgsql
            // (same issue the response_status migrations documented), so
            // drop the constraint, make it nullable, re-add it. The other
            // columns here are plain varchar/text with no constraint, so
            // plain ->nullable()->change() is fine.
            Schema::table('roleplay_sessions', function (Blueprint $table) {
                $table->dropColumn('evaluation_method');
                $table->string('scenario_title')->nullable()->change();
                $table->string('training_type_name')->nullable()->change();
                $table->string('customer_personality')->nullable()->change();
                $table->text('situation_brief')->nullable()->change();
            });

            DB::statement('ALTER TABLE roleplay_sessions DROP CONSTRAINT roleplay_sessions_difficulty_check');
            DB::statement('ALTER TABLE roleplay_sessions ALTER COLUMN difficulty DROP NOT NULL');
            DB::statement($this->difficultyCheckSql());

            Schema::table('roleplay_scenarios', function (Blueprint $table) {
                $table->dropColumn('evaluation_method');
                $table->foreignId('training_type_id')->nullable()->change();
            });

            Schema::table('roleplay_training_types', function (Blueprint $table) {
                $table->dropColumn('evaluation_method');
            });

            return;
        }

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->dropColumn('evaluation_method');
            $table->string('scenario_title')->nullable()->change();
            $table->string('training_type_name')->nullable()->change();
            $table->string('customer_personality')->nullable()->change();
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->nullable()->change();
            $table->text('situation_brief')->nullable()->change();
        });

        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->dropColumn('evaluation_method');
            $table->foreignId('training_type_id')->nullable()->change();
        });

        Schema::table('roleplay_training_types', function (Blueprint $table) {
            $table->dropColumn('evaluation_method');
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            Schema::table('roleplay_training_types', function (Blueprint $table) {
                $table->text('evaluation_method')->nullable();
            });

            Schema::table('roleplay_scenarios', function (Blueprint $table) {
                $table->text('evaluation_method')->nullable();
                $table->foreignId('training_type_id')->nullable(false)->change();
            });

            DB::statement('ALTER TABLE roleplay_sessions DROP CONSTRAINT roleplay_sessions_difficulty_check');
            DB::statement('ALTER TABLE roleplay_sessions ALTER COLUMN difficulty SET NOT NULL');
            DB::statement($this->difficultyCheckSql());

            Schema::table('roleplay_sessions', function (Blueprint $table) {
                $table->text('evaluation_method')->nullable();
                $table->string('scenario_title')->nullable(false)->change();
                $table->string('training_type_name')->nullable(false)->change();
                $table->string('customer_personality')->nullable(false)->change();
                $table->text('situation_brief')->nullable(false)->change();
            });

            return;
        }

        Schema::table('roleplay_training_types', function (Blueprint $table) {
            $table->text('evaluation_method')->nullable();
        });

        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->foreignId('training_type_id')->nullable(false)->change();
            $table->text('evaluation_method')->nullable();
        });

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->text('evaluation_method')->nullable();
            $table->string('scenario_title')->nullable(false)->change();
            $table->string('training_type_name')->nullable(false)->change();
            $table->string('customer_personality')->nullable(false)->change();
            $table->enum('difficulty', ['easy', 'medium', 'hard'])->nullable(false)->change();
            $table->text('situation_brief')->nullable(false)->change();
        });
    }

    private function difficultyCheckSql(): string
    {
        return "ALTER TABLE roleplay_sessions ADD CONSTRAINT roleplay_sessions_difficulty_check CHECK (difficulty IN ('easy', 'medium', 'hard'))";
    }
};
