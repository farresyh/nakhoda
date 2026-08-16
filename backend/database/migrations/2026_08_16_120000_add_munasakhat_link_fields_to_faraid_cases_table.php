<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-061 #3/#10 — Munasakhat linked cases (PRD-faraid.md §20.2).
 * Adds the chain-linking fields to faraid_cases: parent_case_id (self-FK),
 * origin_entitlement_id (which named heir row in the parent is X — the person
 * who died before the earlier estate was distributed), origin_snapshot_id
 * (which immutable snapshot the child's INHERITED_ENTITLEMENT was snapped
 * from, ADR-061 #8), and death_sequence (1 = no parent; parent+1 per link).
 *
 * Unique (parent_case_id, origin_entitlement_id) enforces ADR-061 #11 — one
 * entitlement can only ever become one child's inherited asset (no "value
 * duplicated" — FT-025's exact guard).
 *
 * All columns nullable / defaulted so every existing case (and every case
 * created before Release 2) stays valid — backward compatible, ADR-061
 * Consequence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->foreignId('parent_case_id')->nullable()->after('id')->constrained('faraid_cases')->nullOnDelete();
            $table->unsignedBigInteger('origin_entitlement_id')->nullable()->after('parent_case_id');
            $table->foreignId('origin_snapshot_id')->nullable()->after('origin_entitlement_id')->constrained('faraid_calculation_snapshots')->nullOnDelete();
            $table->unsignedInteger('death_sequence')->default(1)->after('origin_snapshot_id');

            // docs/adr.md ADR-061 #11 — one entitlement -> at most one child.
            $table->unique(['parent_case_id', 'origin_entitlement_id'], 'faraid_cases_parent_origin_unique');
        });
    }

    public function down(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->dropUnique('faraid_cases_parent_origin_unique');
            $table->dropConstrainedForeignId('origin_snapshot_id');
            $table->dropColumn(['origin_entitlement_id', 'death_sequence']);
            $table->dropConstrainedForeignId('parent_case_id');
        });
    }
};
