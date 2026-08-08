<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-040 #10/#17 — "Analyze a Recording" (On-the-Spot Coach
 * only). Fully private to the uploading agent, zero leader access, no
 * exception — every query against this table must filter agent_id, not just
 * organization_id (see RecordingAnalysisController's docblock).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recording_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->string('label')->nullable();
            // R2 object key — cleared once the audio is deleted post-
            // transcription (ADR-040 #9); null from the start for rows that
            // never got a successful upload confirmed.
            $table->string('object_key')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            // uploaded: presigned upload confirmed, not yet processed;
            // transcribing: chunk+Groq job running; ready_for_review: agent
            // can read/edit the transcript before analysis runs (ADR-040 #7);
            // analyzing: GPT-4o call in flight; completed/failed: terminal.
            $table->enum('status', ['uploaded', 'transcribing', 'ready_for_review', 'analyzing', 'completed', 'failed'])
                ->default('uploaded');
            $table->text('transcript')->nullable();
            $table->text('analysis_summary')->nullable();
            $table->json('analysis_moments')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'agent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recording_analyses');
    }
};
