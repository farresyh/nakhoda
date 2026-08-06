<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 (docs/prd.md §8.5, docs/adr.md ADR-026 #1/#3). One row per turn,
 * fully separate from Phase 4's messages table — role is agent/
 * simulated_customer (never "assistant"), since the AI explicitly plays the
 * customer, not a coach or knowledge assistant. No response_status/gatekeeper
 * fields — Phase 4's gatekeeper does not apply here (ADR-026 #3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roleplay_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('roleplay_session_id')->constrained('roleplay_sessions')->cascadeOnDelete();
            $table->enum('role', ['agent', 'simulated_customer']);
            $table->longText('content');
            $table->timestamps();

            $table->index('roleplay_session_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roleplay_messages');
    }
};
