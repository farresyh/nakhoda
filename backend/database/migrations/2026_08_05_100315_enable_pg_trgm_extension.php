<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DOC-9 (docs/prd.md §8.8, docs/adr.md ADR-022 #4) — similarity() below needs
 * this. Was previously enabled by hand on the dev DB (never captured in a
 * migration, same gap as the `vector` extension) — a fresh clone's
 * `migrate --seed` didn't actually get it until now.
 */
return new class extends Migration
{
    public function up(): void
    {
        // sqlite in tests (phpunit.xml) doesn't have extensions — pgsql only
        // in production/dev (ADR-005), same guard pattern as
        // KnowledgeItemController's ilike/like split.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP EXTENSION IF EXISTS pg_trgm');
        }
    }
};
