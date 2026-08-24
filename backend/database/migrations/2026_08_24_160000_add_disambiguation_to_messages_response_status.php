<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-080 #2 — when the LLM re-ranker judges insufficient but at
 * least one chunk was retrieved, the assistant message now offers the agent
 * a disambiguation choice instead of escalating straight to the leader.
 * Same driver-specific approach as every other response_status addition
 * (ADR-032 #8's gatekeeper_match/quota_exceeded migrations).
 */
return new class extends Migration
{
    private const OLD_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'quota_exceeded', 'in_progress', 'sync_failed'];

    private const NEW_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'disambiguation', 'quota_exceeded', 'in_progress', 'sync_failed'];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT messages_response_status_check');
            DB::statement($this->checkConstraintSql(self::NEW_VALUES));

            return;
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->enum('response_status', self::NEW_VALUES)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT messages_response_status_check');
            DB::statement($this->checkConstraintSql(self::OLD_VALUES));

            return;
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->enum('response_status', self::OLD_VALUES)->nullable()->change();
        });
    }

    private function checkConstraintSql(array $values): string
    {
        $list = collect($values)->map(fn (string $value) => "'{$value}'")->implode(', ');

        return "ALTER TABLE messages ADD CONSTRAINT messages_response_status_check CHECK (response_status IN ({$list}))";
    }
};
