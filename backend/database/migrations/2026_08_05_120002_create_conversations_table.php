<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 (docs/prd.md §8.4 CONV-1, docs/adr.md ADR-023 #2). One row per
 * chat thread, ChatGPT/Gemini-style — created only when the agent explicitly
 * starts "New Chat" (or sends their first-ever message with none active),
 * never on an idle-timeout. Stays "open" indefinitely otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users');
            // CONV-3 — auto-generated, nullable until the first exchange
            // gives the title-generation step something to summarize.
            $table->string('title')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
