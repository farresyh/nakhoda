<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (docs/prd.md §8.3, docs/adr.md ADR-023 #7). One row per turn (both
 * the agent's question and the assistant's answer are their own row).
 *
 * The assistant-role row is write-ahead: created with response_status
 * `in_progress` and null content BEFORE streaming starts, then filled in
 * afterward (ADR-023 #7) — this is why `content` is nullable and
 * `response_status` exists as a distinct lifecycle field, not just a
 * side-effect of whether `content` is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            // Denormalized rather than reached only via conversation_id —
            // same reasoning as knowledge_versions.organization_id.
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->enum('role', ['agent', 'assistant']);
            $table->longText('content')->nullable();
            // Only meaningful for role=assistant. answered: normal
            // retrieval+LLM path; canned: gatekeeper layer 2 (greeting);
            // blocked: gatekeeper layer 1 (off-topic/injection); insufficient:
            // sufficiency gate said no, no LLM call made, an
            // unanswered_question record was created instead (Phase 5);
            // in_progress/sync_failed: reliability write-ahead lifecycle
            // (ADR-023 #7). gatekeeper_match (added by a later migration,
            // docs/adr.md ADR-032) is the gatekeeper layer 3 exact-match
            // short-circuit — zero LLM cost, was wrongly conflated with
            // 'answered' until that fix.
            $table->enum('response_status', [
                'answered', 'canned', 'blocked', 'insufficient', 'in_progress', 'sync_failed',
            ])->nullable();
            $table->timestamps();

            $table->index('conversation_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
