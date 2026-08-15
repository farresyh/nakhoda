<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-049 #2/Consequence. Immutable — PRD §39.3's "user cannot
 * edit a fraction after it's calculated". No update route is ever wired to
 * this table; a recalculation creates a new case, never rewrites a snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_calculation_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('faraid_cases')->cascadeOnDelete();
            $table->string('engine_version');
            $table->string('rule_profile_version');
            $table->string('input_hash');
            $table->json('input_json');
            $table->json('result_json');
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index('case_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_calculation_snapshots');
    }
};
