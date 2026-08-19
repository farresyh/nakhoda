<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-069 #7. One row per balance reading — history, never
 * overwritten (same pattern as subscription_payments), so a burn-rate
 * trend is possible later even though nothing reads it that way yet.
 * `provider` is one of 4 fixed strings (deepseek/openai_embedding/
 * openai_roleplay/deepinfra) — plain string, not an enum, matches this
 * codebase's `provider`/`purpose` convention on llm_usage_logs.
 *
 * DeepSeek's row can come from either the live-refresh action or a manual
 * entry (both write here identically, via `recorded_by`) — no `source`
 * column needed, the distinction isn't queried anywhere.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('llm_provider_balances', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->decimal('amount', 10, 4);
            $table->string('note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('llm_provider_balances');
    }
};
