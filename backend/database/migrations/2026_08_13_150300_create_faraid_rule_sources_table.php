<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-049 Consequence, PRD-faraid.md §30.6. A platform-level
 * governance register (authority/citation list), NOT tenant data — no
 * organization_id, same reasoning as App\Support\FeatureModules being a
 * static registry rather than an org-owned row. Seed data is a Release 1A
 * "final QA" slice item (docs/progress.md), not this migration's job — this
 * migration only creates the shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_rule_sources', function (Blueprint $table) {
            $table->id();
            $table->string('authority');
            $table->string('title');
            $table->string('domain');
            $table->string('jurisdiction');
            $table->string('source_tier');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_rule_sources');
    }
};
