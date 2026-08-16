<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-061 #7/#13 — Munasakhat child cases carry an
 * INHERITED_ENTITLEMENT asset: the parent snapshot's frozen amount for the
 * deceased heir X, auto-derived at child creation and protected against
 * manual edit/delete (enforced in the controller, not here).
 *
 * Widens faraid_assets.type from the ADR-050 list to include the new value.
 * Postgres implements Laravel's enum() as varchar + CHECK constraint — same
 * DROP/ADD workaround documented in the ADR-044/ADR-058 migrations (sqlite
 * tests compile enum() to a CHECK too but Laravel's native sqlite
 * column-alteration handles ->enum()->change() fine).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE faraid_assets DROP CONSTRAINT faraid_assets_type_check');
            DB::statement("ALTER TABLE faraid_assets ADD CONSTRAINT faraid_assets_type_check CHECK (type IN ('CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER', 'INHERITED_ENTITLEMENT'))");
        } else {
            Schema::table('faraid_assets', function (Blueprint $table) {
                $table->enum('type', ['CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER', 'INHERITED_ENTITLEMENT'])->change();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE faraid_assets DROP CONSTRAINT faraid_assets_type_check');
            DB::statement("ALTER TABLE faraid_assets ADD CONSTRAINT faraid_assets_type_check CHECK (type IN ('CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER'))");
        } else {
            Schema::table('faraid_assets', function (Blueprint $table) {
                $table->enum('type', ['CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER'])->change();
            });
        }
    }
};
