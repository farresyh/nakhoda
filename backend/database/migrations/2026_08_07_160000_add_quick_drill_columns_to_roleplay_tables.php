<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-033. Quick Drill reuses roleplay_sessions/roleplay_messages entirely —
 * no new tables (ADR-033 #2). mode distinguishes the two roleplay flows;
 * round_feedback holds the per-round DeepSeek coaching tip generated
 * alongside each quick_drill customer turn (ADR-033 #4), left null for
 * full_scenario sessions and for the simulated_customer role always.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->enum('mode', ['full_scenario', 'quick_drill'])->default('full_scenario')->after('roleplay_scenario_id');
        });

        Schema::table('roleplay_messages', function (Blueprint $table) {
            $table->text('round_feedback')->nullable()->after('content');
        });
    }

    public function down(): void
    {
        Schema::table('roleplay_messages', function (Blueprint $table) {
            $table->dropColumn('round_feedback');
        });

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
    }
};
