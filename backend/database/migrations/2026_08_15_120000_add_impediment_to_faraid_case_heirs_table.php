<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-051, PRD-faraid.md §13. Both nullable — omitted (null,
 * null) is "no impediment declared" (App\Faraid\Domain\HeirInput's own
 * default). A row must have both or neither set; enforced at the domain
 * layer (HeirInput's constructor) and again in FaraidController's request
 * validation, not as a DB-level constraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faraid_case_heirs', function (Blueprint $table) {
            $table->string('impediment_type')->nullable()->after('count');
            $table->string('impediment_determination')->nullable()->after('impediment_type');
        });
    }

    public function down(): void
    {
        Schema::table('faraid_case_heirs', function (Blueprint $table) {
            $table->dropColumn(['impediment_type', 'impediment_determination']);
        });
    }
};
