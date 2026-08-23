<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-069 #4 extension — Knowledge Builder's 3 LLM call sites
 * (frontend/src/lib/ai/knowledgeBuilder.ts) previously wrote no
 * llm_usage_logs row at all, same driver-specific CHECK-constraint-swap
 * approach as 2026_08_07_150002_add_quota_exceeded_to_messages_response_status.php
 * (Postgres rejects an inline CHECK inside ALTER COLUMN TYPE; sqlite's
 * Blueprint ->change() already works fine).
 */
return new class extends Migration
{
    private const OLD_VALUES = ['chat', 'roleplay_turn', 'coaching', 'transcription_short', 'transcription_long'];

    private const NEW_VALUES = ['chat', 'roleplay_turn', 'coaching', 'transcription_short', 'transcription_long', 'knowledge_builder'];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE llm_usage_logs DROP CONSTRAINT llm_usage_logs_purpose_check');
            DB::statement($this->checkConstraintSql(self::NEW_VALUES));

            return;
        }

        Schema::table('llm_usage_logs', function (Blueprint $table) {
            $table->enum('purpose', self::NEW_VALUES)->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE llm_usage_logs DROP CONSTRAINT llm_usage_logs_purpose_check');
            DB::statement($this->checkConstraintSql(self::OLD_VALUES));

            return;
        }

        Schema::table('llm_usage_logs', function (Blueprint $table) {
            $table->enum('purpose', self::OLD_VALUES)->change();
        });
    }

    private function checkConstraintSql(array $values): string
    {
        $list = collect($values)->map(fn (string $value) => "'{$value}'")->implode(', ');

        return "ALTER TABLE llm_usage_logs ADD CONSTRAINT llm_usage_logs_purpose_check CHECK (purpose IN ({$list}))";
    }
};
