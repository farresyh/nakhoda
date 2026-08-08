<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-028 #7 — decision text says "optional internal note →
 * Mark Reviewed" but the ADR's own Consequence section said no schema
 * change, so this was never built (open item recorded in docs/progress.md).
 * Closing that gap now: nullable, leader-authored, never shown to the agent
 * whose message was flagged — same "leader-only annotation" spirit as
 * knowledge_audit_logs.metadata, just a plain text column since there's no
 * structured shape to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('answer_feedback', function (Blueprint $table) {
            $table->text('internal_note')->nullable()->after('review_status');
        });
    }

    public function down(): void
    {
        Schema::table('answer_feedback', function (Blueprint $table) {
            $table->dropColumn('internal_note');
        });
    }
};
