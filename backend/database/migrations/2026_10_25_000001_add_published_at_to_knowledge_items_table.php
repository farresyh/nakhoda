<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-094 — "was this item ever shared" is a durable fact, not a current status.
 *
 * `status` can go published → draft (unpublish) or archived → draft (restore), so
 * a draft today may be a document a sibling legitimately retrieved a moment ago.
 * published_at records the first publication and is never cleared, which lets
 * source visibility accept that in-flight case while still rejecting a document
 * that was never published at all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->timestamp('published_at')->nullable()->after('status');
        });

        // Backfill from observable state: published and archived items have both
        // been public at least once. Items sitting in draft are left null — we
        // cannot prove they were ever published, and guessing would reopen the hole
        // this column exists to close.
        DB::table('knowledge_items')
            ->whereIn('status', ['published', 'archived'])
            ->whereNull('published_at')
            ->update(['published_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('knowledge_items', function (Blueprint $table) {
            $table->dropColumn('published_at');
        });
    }
};
