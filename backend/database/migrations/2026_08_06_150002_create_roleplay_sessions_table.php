<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 (docs/prd.md §8.5, docs/adr.md ADR-026). One row per role-play
 * attempt. scenario_title/training_type_name/product_id/customer_personality/
 * difficulty/language/situation_brief are a SNAPSHOT of roleplay_scenarios at
 * the moment the session was created (ADR-026 #9) — not a live read through
 * roleplay_scenario_id, which stays nullOnDelete and is a loose reference
 * only. If the scenario is later edited/deactivated, past sessions and their
 * coaching reports must still reflect what was actually used.
 *
 * status is deliberately just active/ended/abandoned — no paused (ADR-026
 * #2). An active row never times out, so leaving and returning to it already
 * satisfies pause/resume without a distinct state. abandoned = Restart
 * (ROLE-7): the old row is marked abandoned (no coaching report), a new
 * active row is created with the same snapshotted config. Repeat (ROLE-11)
 * is the same create-new-session mechanic, just triggered from history
 * instead of from an active session.
 *
 * coaching_* columns (ROLE-8/9) are filled in once, after status=ended, by
 * the synchronous End flow (ADR-026 #5) — no separate report table (ADR-026
 * #4), since the relationship is a strict 1:1 with no versioning need.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roleplay_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users');
            $table->foreignId('roleplay_scenario_id')->nullable()->constrained('roleplay_scenarios')->nullOnDelete();

            // Snapshot of the scenario at session-creation time (ADR-026 #9).
            $table->string('scenario_title');
            $table->string('training_type_name');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_personality');
            $table->enum('difficulty', ['easy', 'medium', 'hard']);
            $table->string('language');
            $table->text('situation_brief');

            $table->enum('status', ['active', 'ended', 'abandoned'])->default('active');

            // ROLE-8/9 coaching report, nullable until status=ended.
            $table->json('coaching_strengths')->nullable();
            $table->json('coaching_improvement_areas')->nullable();
            $table->json('coaching_missed_concerns')->nullable();
            $table->text('coaching_better_response_example')->nullable();
            $table->text('coaching_recommended_next_step')->nullable();
            $table->unsignedTinyInteger('coaching_score')->nullable();

            $table->timestamp('ended_at')->nullable();

            $table->timestamps();

            $table->index(['organization_id', 'agent_id']);
            $table->index(['organization_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roleplay_sessions');
    }
};
