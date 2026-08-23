<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-038 follow-up #52. One row per reRankChunks() call
 * (frontend/src/lib/chat/reRanker.ts) — sufficient AND insufficient verdicts
 * both logged, unlike unanswered_questions (insufficient only) and
 * message_sources (the chosen chunks of a sufficient verdict only). Neither
 * existing table captures the raw verdict+reasoning+similarity on every
 * call, which is exactly what the #52 investigation had to reconstruct by
 * hand via a live `tinker` session against real production data — this
 * table exists so that never has to happen again.
 *
 * chunk_similarity_scores stores the pgvector similarity_score for every
 * retrieved chunk (not just the relevant ones) so a future investigation can
 * cross-check the re-ranker's verdict against the raw retrieval scores
 * without a second query.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('re_ranker_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->text('question_text');
            $table->string('model');
            $table->boolean('sufficient');
            $table->json('relevant_chunk_indices');
            $table->text('reasoning');
            $table->json('chunk_similarity_scores');
            $table->timestamps();

            $table->index(['organization_id', 'created_at']);
            $table->index('message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('re_ranker_logs');
    }
};
