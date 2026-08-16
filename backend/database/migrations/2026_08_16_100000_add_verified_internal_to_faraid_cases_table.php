<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-058 — VERIFIED_INTERNAL reviewer workflow, PRD-faraid.md
 * §4.1's last "Case governance" status. Widens faraid_cases.status from
 * (draft|calculated|review_required) to include verified_internal, and adds
 * the review audit columns (reviewed_by/reviewed_at/review_note).
 *
 * Postgres implements Laravel's enum() as varchar + CHECK constraint, not a
 * native enum type — same workaround the ADR-044 migration
 * (2026_08_10_150000_add_platform_admin_role_to_users_table.php) documented:
 * widening needs a raw DROP/ADD on pgsql (Schema::table()->enum()->change()
 * generates invalid SQL there); sqlite (tests) compiles enum() to a CHECK
 * too but Laravel's native sqlite column-alteration handles ->enum()->change()
 * fine.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE faraid_cases DROP CONSTRAINT faraid_cases_status_check');
            DB::statement("ALTER TABLE faraid_cases ADD CONSTRAINT faraid_cases_status_check CHECK (status IN ('draft', 'calculated', 'review_required', 'verified_internal'))");
        } else {
            Schema::table('faraid_cases', function (Blueprint $table) {
                $table->enum('status', ['draft', 'calculated', 'review_required', 'verified_internal'])->default('draft')->change();
            });
        }

        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['reviewed_at', 'review_note']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE faraid_cases DROP CONSTRAINT faraid_cases_status_check');
            DB::statement("ALTER TABLE faraid_cases ADD CONSTRAINT faraid_cases_status_check CHECK (status IN ('draft', 'calculated', 'review_required'))");
        } else {
            Schema::table('faraid_cases', function (Blueprint $table) {
                $table->enum('status', ['draft', 'calculated', 'review_required'])->default('draft')->change();
            });
        }
    }
};
