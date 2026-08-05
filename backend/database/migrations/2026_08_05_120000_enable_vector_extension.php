<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phase 4 RAG retrieval (docs/prd.md §10, docs/adr.md ADR-005/ADR-023 #1)
 * needs this. Was previously enabled by hand on the dev DB, never captured in
 * a migration — same gap `pg_trgm` had before Phase 3's
 * enable_pg_trgm_extension migration closed it.
 *
 * Deliberately NOT the pgvector/pgvector package's own bundled migration —
 * that one runs unconditionally and breaks every sqlite test (no guard).
 * Same guard pattern as enable_pg_trgm_extension and the ILIKE/LIKE split in
 * KnowledgeItemController — pgsql only in production/dev, sqlite in tests
 * (phpunit.xml) has no extensions at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('DROP EXTENSION IF EXISTS vector');
        }
    }
};
