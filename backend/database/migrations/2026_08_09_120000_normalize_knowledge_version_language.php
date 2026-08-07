<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * docs/adr.md ADR-037 Slice 1 follow-up — normalizes knowledge_versions.language
 * to en/ms only. Backfills non-standard values (mixed/bm/null/etc.) to 'ms'.
 * The column stays nullable + unconstrained at the DB level (no check constraint
 * added) — the application-level validation (Rule::in(['en','ms'])) is the
 * enforcement layer, matching the rest of the codebase's convention.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('knowledge_versions')
            ->whereNotIn('language', ['en', 'ms'])
            ->orWhereNull('language')
            ->update(['language' => 'ms']);
    }

    public function down(): void
    {
        // No reverse — the old values are lost. A restore would need to
        // re-seed or manually set language to the intended value.
    }
};
