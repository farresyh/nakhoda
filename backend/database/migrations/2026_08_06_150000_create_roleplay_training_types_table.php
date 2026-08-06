<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 (docs/prd.md §8.5 ROLE-2, docs/adr.md ADR-026 #6). Org-scoped
 * config table, same pattern as products/knowledge_categories — not a free
 * string on roleplay_scenarios, so labels stay leader-manageable and
 * typo/duplicate-free. Seeded with 6 defaults on organization creation, see
 * RoleplayTrainingType::seedDefaultsFor() and Organization::booted().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roleplay_training_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->enum('status', ['active', 'inactive'])->default('active');
            $table->timestamps();

            $table->unique(['organization_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roleplay_training_types');
    }
};
