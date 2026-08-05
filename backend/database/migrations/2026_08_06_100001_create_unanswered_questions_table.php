<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 (docs/prd.md §8.10, docs/adr.md ADR-024). Created from Next.js
 * (`completion.ts`) after `/api/retrieve` returns `sufficient=false` —
 * ADR-024 #2 — never by `/api/retrieve` itself.
 *
 * `question_text`/`scope`/`product_id`/`category_id` are a snapshot of the
 * turn that produced this row, not a live read through `message_id` —
 * `conversation_id`/`message_id` are nullable + nullOnDelete since an agent
 * can delete their own conversation (CONV-2) without that erasing the
 * leader-facing record of the gap in knowledge.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unanswered_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('message_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('agent_id')->constrained('users');
            $table->text('question_text');

            // Snapshot of the knowledge-scope selector (CHAT-4) at the
            // moment the question was asked, same fields /api/retrieve
            // accepts — not a live join, so a later product/category rename
            // or deactivation never rewrites what was actually asked.
            $table->enum('scope', ['all', 'general', 'product'])->nullable();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('category_id')->nullable()->constrained('knowledge_categories')->nullOnDelete();

            // UQ-4 — full 6-value enum modeled now (docs/adr.md ADR-024 #1),
            // though draft_prepared is only reachable once Phase 8's AI
            // Knowledge Builder ships.
            $table->enum('status', [
                'pending_review', 'in_review', 'draft_prepared',
                'published_as_knowledge', 'resolved_without_knowledge', 'rejected',
            ])->default('pending_review');

            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            // ADR-024 #3 — grouping suggestion, not silent auto-merge.
            // similar_question_count lives on the row a *newer* similar
            // question matched against (incremented, not self-counted);
            // best_match_id/best_match_similarity are this row's own
            // pointer to what it matched, for the leader's merge-suggestion
            // UI to read from either side.
            $table->unsignedInteger('similar_question_count')->default(0);
            $table->foreignId('best_match_id')->nullable()->constrained('unanswered_questions')->nullOnDelete();
            $table->float('best_match_similarity')->nullable();

            // ADR-024 #4 — merge marker, not a 7th status value.
            $table->foreignId('merged_into_id')->nullable()->constrained('unanswered_questions')->nullOnDelete();

            // Resolution (UQ-7/8/10) — exactly one of these two is set once
            // status moves to published_as_knowledge/resolved_without_knowledge.
            $table->foreignId('knowledge_item_id')->nullable()->constrained()->nullOnDelete();
            // ADR-014 — resolve-without-publishing path.
            $table->text('resolution_answer_text')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();

            $table->timestamps();

            $table->index(['organization_id', 'status']);
        });

        // pgvector's vector type has no sqlite equivalent — same guard
        // pattern as knowledge_chunks (docs/adr.md ADR-023 #1). Real
        // grouping similarity search only ever runs on pgsql (ADR-005).
        // Nullable — unlike knowledge_chunks, the embedding call here is
        // best-effort (ADR-024 #3, UQ-3 is Important not Mandatory): if it
        // fails, the question record itself (UQ-1, Mandatory) must still
        // be created, just without a grouping suggestion.
        if (DB::connection()->getDriverName() === 'pgsql') {
            Schema::table('unanswered_questions', function (Blueprint $table) {
                $table->vector('embedding', 1536)->nullable();
            });
        } else {
            Schema::table('unanswered_questions', function (Blueprint $table) {
                $table->text('embedding')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('unanswered_questions');
    }
};
