<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-087 — adds web_search_answered response_status and
 * web_search_sources JSON column to messages table.
 */
return new class extends Migration
{
    private const OLD_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'disambiguation', 'quota_exceeded', 'in_progress', 'sync_failed'];

    private const NEW_VALUES = ['answered', 'gatekeeper_match', 'canned', 'blocked', 'insufficient', 'disambiguation', 'web_search_answered', 'quota_exceeded', 'in_progress', 'sync_failed'];

    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT messages_response_status_check');
            DB::statement($this->checkConstraintSql(self::NEW_VALUES));
        } else {
            Schema::table('messages', function (Blueprint $table) {
                $table->enum('response_status', self::NEW_VALUES)->nullable()->change();
            });
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->json('web_search_sources')->nullable()->after('disambiguation_options');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn('web_search_sources');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE messages DROP CONSTRAINT messages_response_status_check');
            DB::statement($this->checkConstraintSql(self::OLD_VALUES));
        } else {
            Schema::table('messages', function (Blueprint $table) {
                $table->enum('response_status', self::OLD_VALUES)->nullable()->change();
            });
        }
    }

    private function checkConstraintSql(array $values): string
    {
        $list = collect($values)->map(fn (string $value) => "'{$value}'")->implode(', ');

        return "ALTER TABLE messages ADD CONSTRAINT messages_response_status_check CHECK (response_status IN ({$list}))";
    }
};

