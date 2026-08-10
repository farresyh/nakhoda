<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-044 #11 — `tier=custom` is repurposed as the "Unlimited"
 * label; when chosen, these three columns are set to NULL rather than an
 * arbitrary large number (the pre-existing workaround — see
 * SeedDemoPresentation.php/SeedPerformanceScale.php's `agent_limit: 99999`,
 * left as-is, still functions the same either way). No CHECK constraint on
 * these (plain unsignedInteger, not enum), so a straightforward
 * ->nullable()->change() works on every driver, no pgsql/sqlite branching
 * needed unlike the two enum migrations earlier this session.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('agent_limit')->nullable()->default(5)->change();
            $table->unsignedInteger('monthly_message_quota')->nullable()->default(300)->change();
            $table->unsignedInteger('monthly_roleplay_quota')->nullable()->default(10)->change();
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('agent_limit')->nullable(false)->default(5)->change();
            $table->unsignedInteger('monthly_message_quota')->nullable(false)->default(300)->change();
            $table->unsignedInteger('monthly_roleplay_quota')->nullable(false)->default(10)->change();
        });
    }
};
