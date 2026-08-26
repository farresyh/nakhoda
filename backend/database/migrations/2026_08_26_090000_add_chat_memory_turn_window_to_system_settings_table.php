<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-082 #2 — how many (question, answer) `answered` pairs the
 * Knowledge Assistant sends back to the model as conversation memory. Null
 * means "use the platform default" (3), same pattern as
 * unanswered_similarity_threshold/compliance_reminder_text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->integer('chat_memory_turn_window')->nullable()->after('enabled_languages');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('chat_memory_turn_window');
        });
    }
};
