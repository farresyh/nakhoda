<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-060 #5 — named-person mode is per-case, chosen by the
 * agent at case creation, and frozen after the first lock (same discipline
 * as deceased_gender/heirs, ADR-050 #8). Default `quick` = zero behaviour
 * change for every existing case/agent. `mode` is a plain varchar+CHECK
 * (Laravel enum()) like the other faraid_cases status-ish columns — the
 * ADR-058 pgsql DROP/ADD workaround is only needed when WIDENING an
 * existing constraint, not when adding a fresh column with a default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->enum('mode', ['quick', 'named'])->default('quick')->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->dropColumn('mode');
        });
    }
};
