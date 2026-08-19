<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-069 #4 — one row per LLM call, a dedicated log (pattern
 * like knowledge_audit_logs), not scattered columns on messages/
 * roleplay_messages — the cost report needs to span chat/roleplay/coaching/
 * transcription in one uniform query, and this is genuinely new state, not
 * derivable from an existing row.
 *
 * Two metric shapes on purpose, both nullable, `purpose` says which is
 * populated: token-based calls (chat/roleplay_turn/coaching) fill
 * prompt_tokens/cached_tokens/completion_tokens; duration-based calls
 * (transcription_short/transcription_long — DeepInfra bills per audio
 * minute, not per token) fill audio_seconds instead. cached_tokens is the
 * cache-hit subset of prompt_tokens (both DeepSeek and OpenAI expose this,
 * a 20x+ cost difference per ADR-069 Slice 2 research — worth its own
 * column rather than folding into a blended rate).
 *
 * Cost is deliberately NOT stored here (ADR-069 #5) — computed at
 * report-time from a rate table, so a provider price change never needs a
 * backfill migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llm_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider');
            $table->string('model');
            $table->enum('purpose', ['chat', 'roleplay_turn', 'coaching', 'transcription_short', 'transcription_long']);
            $table->unsignedInteger('prompt_tokens')->nullable();
            $table->unsignedInteger('cached_tokens')->nullable();
            $table->unsignedInteger('completion_tokens')->nullable();
            $table->unsignedInteger('audio_seconds')->nullable();
            $table->timestamps();

            // ADR-069's Usage Analytics page queries this by org + date
            // range, same shape as the existing UsageService COUNT queries.
            $table->index(['organization_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llm_usage_logs');
    }
};
