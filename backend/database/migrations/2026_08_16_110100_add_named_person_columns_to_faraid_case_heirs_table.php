<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-060 #6 — named-person mode widens faraid_case_heirs with
 * nullable person-fact columns, per PRD-faraid.md §30.2 ("For anonymous
 * quick cases, aggregate counts may be stored instead of person names").
 *
 * - quick rows: heir_type + count, all four new columns NULL (unchanged).
 * - named rows: count=1 + person_name + the three per-person fact columns
 *   (alive_at_death_status, religion_status, lineage_status). impediment
 *   columns (ADR-051/052) are shared by both — in named mode an impediment
 *   is declared on the person's own row.
 *
 * All plain strings (no DB enums) — the app-layer domain enums are the
 * authority, same reasoning as heir_type itself. Names are free text,
 * nullable (ADR-060 #3: name is optional).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faraid_case_heirs', function (Blueprint $table) {
            $table->string('person_name')->nullable()->after('heir_type');
            $table->string('alive_at_death_status')->nullable()->after('impediment_determination');
            $table->string('religion_status')->nullable()->after('alive_at_death_status');
            $table->string('lineage_status')->nullable()->after('religion_status');
        });
    }

    public function down(): void
    {
        Schema::table('faraid_case_heirs', function (Blueprint $table) {
            $table->dropColumn(['person_name', 'alive_at_death_status', 'religion_status', 'lineage_status']);
        });
    }
};
