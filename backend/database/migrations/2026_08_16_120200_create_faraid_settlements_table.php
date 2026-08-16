<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-061 #14, PRD-faraid.md §30.7/§21.3. Takharuj settlement
 * storage — the consensual post-entitlement workflow. Separate from the
 * immutable snapshot (PRD §30.7: "Phase 2; separate from snapshot"): the
 * settlement rides on a snapshot but is its own record.
 *
 * Org-scoped (own organization_id + BelongsToOrganization trait — the
 * correction root AGENTS.md demands, ADR-049 #11's same rule). `case_id`
 * carries a FK to faraid_cases but owner scoping is NOT delegated to the case
 * alone because a settlement's lifecycle is case-independent enough to need
 * its own guard (ADR-061 #15/#22), and the global scope on the case is
 * tenant-isolation only — this table scopes to the requesting user's org the
 * same way every other org-scoped table does.
 *
 * status enum per ADR-061 #16: DRAFT -> CONSENT_PENDING -> AGREED | CANCELLED.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('case_id')->constrained('faraid_cases')->cascadeOnDelete();
            $table->foreignId('snapshot_id')->constrained('faraid_calculation_snapshots')->cascadeOnDelete();
            $table->string('settlement_number');
            // docs/adr.md ADR-061 #14 — type is an enum today but the field
            // exists so future settlement types (e.g. sulh) don't need a
            // schema change; enum is cheap and keeps the closed set honest.
            $table->enum('type', ['TAKHARUJ']);
            $table->enum('status', ['DRAFT', 'CONSENT_PENDING', 'AGREED', 'CANCELLED'])->default('DRAFT');
            // docs/adr.md ADR-061 #17/#18/#19 — the agent's recorded decisions:
            // method + compensation source + per-heir amounts + designated
            // fractions + contributions. Stored as JSON snapshots so an AGREED
            // settlement stays fully explainable even if the app later changes
            // its serialization shape.
            $table->json('method')->nullable();
            $table->json('compensation_source')->nullable();
            $table->json('participants')->nullable();
            $table->json('withdrawals')->nullable();
            $table->json('compensation')->nullable();
            $table->json('consent_records')->nullable();
            $table->json('result')->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'settlement_number']);
            $table->index(['case_id', 'snapshot_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_settlements');
    }
};
