<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (docs/prd.md CHAT-10, docs/adr.md ADR-023 #6). Deliberately
 * references knowledge_version_id + chunk_source_field + chunk_index —
 * NOT knowledge_chunk_id, and no content snapshot column. A knowledge_version
 * row that was ever published+current is permanently immutable
 * (KnowledgeItemController::applyVersionEdit() never mutates it again, and
 * ADR-021 #3 forbids hard-deleting an item that was ever published), so it's
 * already a durable enough pointer on its own — unlike knowledge_chunks,
 * which are hard-deleted whenever a version stops being current (ADR-023 #5).
 * This keeps the audit trail (Traceability/Auditability NFR) intact even
 * after the chunk that was actually retrieved has long since been deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_sources', function (Blueprint $table) {
            $table->id();
            // Denormalized (reachable via message_id -> conversation_id
            // otherwise) so this table can be filtered directly without a
            // join — every org-scoped model in this codebase does this
            // (root AGENTS.md's tenant-isolation rule), even ones nested
            // under a parent that's already scoped.
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            // No cascade/null-on-delete: a published knowledge_version this
            // table points to is guaranteed to never be deleted (see class
            // docblock) — if that invariant is ever violated, this should
            // fail loudly rather than silently corrupt the audit trail.
            $table->foreignId('knowledge_version_id')->constrained();
            $table->enum('chunk_source_field', ['approved_content', 'question_variations', 'customer_response_example']);
            $table->unsignedInteger('chunk_index');
            $table->float('similarity_score');
            $table->timestamps();

            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_sources');
    }
};
