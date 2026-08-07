<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-037 Slice 1 — language centralization. Drops three dead
 * columns now that system_settings.enabled_languages is the single
 * authoritative language source (org-level, leader-set, binary English/BM).
 *
 * - roleplay_scenarios.language   → was a free-text picker, never enforced
 * - roleplay_sessions.language    → was a snapshot of the scenario's value
 * - users.language_preference     → had UI at TeamManager.tsx, never read
 *                                   by any completion path (dead code)
 *
 * KnowledgeVersion.language is NOT touched — that's KNOW-7 metadata, not
 * a completion/routing language preference.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->dropColumn('language');
        });

        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->dropColumn('language');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('language_preference');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('language_preference')->nullable();
        });

        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->string('language')->nullable();
        });

        Schema::table('roleplay_sessions', function (Blueprint $table) {
            $table->string('language')->nullable();
        });
    }
};
