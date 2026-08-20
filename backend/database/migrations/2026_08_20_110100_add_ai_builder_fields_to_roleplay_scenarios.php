<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-071 #5 — mirrors knowledge_versions' creation_method/
 * source_conversation_id pattern exactly (2026_08_05_060003 +
 * 2026_08_08_160003), so AI-generated scenarios carry the same audit trail
 * knowledge items already have. `creation_method` defaults 'manual' so
 * every existing row (and every non-AI create path) is unaffected;
 * RoleplayScenarioController::store() decides `status` from this value,
 * not this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->enum('creation_method', ['manual', 'ai_scenario_builder'])
                ->default('manual')->after('status');
            $table->foreignId('source_conversation_id')->nullable()->after('creation_method')
                ->constrained('conversations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('roleplay_scenarios', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_conversation_id');
            $table->dropColumn('creation_method');
        });
    }
};
