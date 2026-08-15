<?php

use App\Faraid\Profiles\SelangorMaisSyafiiV1;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-049 Consequence. Owner-scoped (like Conversation/
 * RoleplaySession), not org-wide — a case holds a real family's inheritance
 * detail, the same "belongs to exactly the creating user" privacy bar as
 * those two tables, stricter than plain org-scoping.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->string('case_number');
            // draft: reserved for a future incremental-input flow, not
            // produced by this slice (POST /api/faraid/calculate always
            // persists straight to calculated/review_required — ADR-049's
            // Consequence names no separate "create draft" step).
            $table->enum('status', ['draft', 'calculated', 'review_required'])->default('draft');
            $table->enum('deceased_gender', ['MALE', 'FEMALE']);
            $table->string('rule_profile_key')->default(SelangorMaisSyafiiV1::KEY);
            $table->unsignedBigInteger('net_estate_sen')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'case_number']);
            $table->index(['organization_id', 'owner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_cases');
    }
};
