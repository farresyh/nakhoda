<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-035 #5 — satisfies BUILD-4's "leader notes" via a link
 * back to the AI Knowledge Builder conversation transcript itself, rather
 * than a separate free-text notes column. Exact same pattern as
 * knowledge_items.source_document_id (Phase 3, ADR-022, DOC-7) —
 * nullOnDelete, since losing the source conversation must never take the
 * knowledge version down with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_versions', function (Blueprint $table) {
            $table->foreignId('source_conversation_id')->nullable()->after('creation_method')
                ->constrained('conversations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_conversation_id');
        });
    }
};
