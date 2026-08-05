<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimal, deliberately incomplete (docs/adr.md ADR-023 #11) — pulled
 * forward from Phase 8 only far enough to satisfy CHAT-14 (org-configurable
 * compliance reminder near the chat input, Mandatory). Phase 8's Settings UI
 * (AUDIT-4 — welcome message, enabled languages, LLM mode/BYOK, etc.) will
 * ALTER TABLE this same table rather than replace it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // Null means "not customized" — the app falls back to a shared
            // generic reminder string, not a DB default, so the fallback
            // copy can change without a migration.
            $table->text('compliance_reminder_text')->nullable();
            $table->timestamps();

            // One row per organization — fluent ->unique() chained off
            // constrained()->cascadeOnDelete() doesn't reliably register
            // (verified empirically against real pgsql), table-level call does.
            $table->unique('organization_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
    }
};
