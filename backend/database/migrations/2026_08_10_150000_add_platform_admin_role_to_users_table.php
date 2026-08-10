<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-044 #1. `organization_id` on `users` has been nullable
 * since the very first migration specifically to leave room for this —
 * a platform-level admin with no organization, reusing the same table/guard
 * rather than a second auth system.
 *
 * Postgres implements Laravel's enum() as varchar + CHECK constraint, not a
 * native enum type — same situation the ADR-039 migration
 * (2026_08_08_170001_roleplay_drop_evaluation_method_and_nullable.php)
 * already documented and worked around. Widening the constraint needs a
 * raw DROP/ADD on pgsql — Schema::table()->enum()->change() generates
 * invalid SQL there. sqlite (tests) also compiles enum() to a CHECK
 * constraint (confirmed by a failing test run, not assumed), but Laravel 13
 * ships native column-alteration for sqlite (table-recreate under the hood,
 * no doctrine/dbal needed — that dependency was dropped in Laravel 11), so
 * plain ->enum()->change() is the correct/only path there.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('leader', 'agent', 'platform_admin'))");

            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['leader', 'agent', 'platform_admin'])->default('agent')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_check');
            DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('leader', 'agent'))");

            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['leader', 'agent'])->default('agent')->change();
        });
    }
};
