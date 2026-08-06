<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 (docs/prd.md §8.5 ROLE-4/12, docs/adr.md ADR-017, ADR-026 #7/#8).
 * created_by is the ownership-hybrid switch (ADR-026 #7): null = shared,
 * leader-authored scenario visible to every agent in the org (ADR-017's
 * original CRUD); set = private, visible only to that one agent, leader
 * sees it for audit only. cascadeOnDelete on created_by is safe precisely
 * because a shared scenario always has created_by=null — deleting an agent
 * never touches the shared library, only that agent's own private rows.
 *
 * situation_brief (ADR-026 #8) is the concrete backstory the system prompt
 * needs — customer_personality/difficulty alone are labels, not enough for
 * the AI to roleplay a specific situation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roleplay_scenarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('training_type_id')->constrained('roleplay_training_types');
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('customer_personality');
            $table->enum('difficulty', ['easy', 'medium', 'hard']);
            $table->string('language');
            $table->text('situation_brief');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->index(['organization_id', 'created_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roleplay_scenarios');
    }
};
