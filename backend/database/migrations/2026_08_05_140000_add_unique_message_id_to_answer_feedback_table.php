<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 slice 6 (docs/prd.md CONV-4/5) — one feedback row per message.
 * CONV-4 ("mark helpful or not helpful") and CONV-5 ("report as incorrect")
 * are both a single current state per answer, not a stacking log — the
 * controller does an upsert keyed on this constraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answer_feedback', function (Blueprint $table) {
            $table->unique('message_id');
        });
    }

    public function down(): void
    {
        Schema::table('answer_feedback', function (Blueprint $table) {
            $table->dropUnique(['message_id']);
        });
    }
};
