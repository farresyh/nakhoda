<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4, pulled forward from Phase 7 per docs/adr.md ADR-023 #9 — PRD's
 * own implementation table describes Phase 7 as "reuse of Phase 4's
 * answer_feedback", so the capture mechanism (CONV-4/5/6) belongs here.
 * An `incorrect` report doubles as the leader review-item mechanism
 * (CONV-6/DASH-5) — review_status=pending on creation, no separate table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('answer_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users');
            $table->enum('feedback_type', ['helpful', 'not_helpful', 'incorrect']);
            // CONV-5 — "optionally with a reason", only meaningful for incorrect.
            $table->text('reason')->nullable();
            $table->enum('review_status', ['pending', 'reviewed'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'feedback_type', 'review_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answer_feedback');
    }
};
