<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Laravel runs PostgreSQL DDL in a transaction. A busy table
        // must fail the release cleanly instead of queuing application writes.
        $this->limitPostgresLockWait();
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedInteger('credential_version')->default(0);
        });
    }

    public function down(): void
    {
        $this->limitPostgresLockWait();
        if (DB::getDriverName() === 'pgsql') {
            // Hold the same lock ALTER needs; no credential change may
            // commit between the safety check and the column removal.
            DB::statement('LOCK TABLE users IN ACCESS EXCLUSIVE MODE');
        }
        if (DB::table('users')->where('credential_version', '>', 0)->exists()) {
            throw new RuntimeException('Refusing to remove credential session-revocation state.');
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('credential_version');
        });
    }

    private function limitPostgresLockWait(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
