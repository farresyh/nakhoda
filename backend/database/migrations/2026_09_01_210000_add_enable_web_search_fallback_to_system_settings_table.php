<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-087 — adds enable_web_search_fallback to system_settings.
 * Defaults to true; allows leaders to toggle off web search fallback if
 * strict closed-library compliance is desired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->boolean('enable_web_search_fallback')->default(true)->after('chat_memory_turn_window');
        });
    }

    public function down(): void
    {
        Schema::table('system_settings', function (Blueprint $table) {
            $table->dropColumn('enable_web_search_fallback');
        });
    }
};

