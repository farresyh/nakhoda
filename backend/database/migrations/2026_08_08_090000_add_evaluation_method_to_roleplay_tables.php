<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-034. Leader-authored sales methodology, verbatim-injected into the
 * roleplay/coaching prompts (no parsing/validation on our side). Two-tier:
 * roleplay_training_types.evaluation_method is the reusable default;
 * roleplay_scenarios.evaluation_method optionally overrides it (null =
 * inherit). roleplay_sessions.evaluation_method is the RESOLVED value,
 * snapshotted at session-creation time — same discipline as every other
 * roleplay_sessions snapshot column (ADR-026 #9), so a later edit to the
 * scenario/training-type never rewrites an in-progress or past session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roleplay_training_types', function (Blueprint $table) {
            $table->text('evaluation_method')->nullable()->after('name');
        });

        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->text('evaluation_method')->nullable()->after('situation_brief');
        });

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->text('evaluation_method')->nullable()->after('situation_brief');
        });
    }

    public function down(): void
    {
        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->dropColumn('evaluation_method');
        });

        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->dropColumn('evaluation_method');
        });

        Schema::table('roleplay_training_types', function (Blueprint $table) {
            $table->dropColumn('evaluation_method');
        });
    }
};
