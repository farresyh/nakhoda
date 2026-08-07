<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-032 #8/slice 2 — the chat-quota hard-block outcome gets its own
 * response_status, same reasoning and same driver-specific approach as the
 * gatekeeper_match migration right before this one (Postgres rejects an
 * inline CHECK inside ALTER COLUMN TYPE; sqlite's Blueprint ->change()
 * already works fine).
 */
return new class extends Migration
{
    private const OLD_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'in_progress', 'sync_failed'];

    private const NEW_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'quota_exceeded', 'in_progress', 'sync_failed'];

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
