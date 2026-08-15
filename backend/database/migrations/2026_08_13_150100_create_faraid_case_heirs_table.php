<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-049 #9/Consequence. Aggregate-count only (heir_type +
 * count) — no named-person columns, matching Release 1A's input model.
 * heir_type is a plain string (not a DB enum) since App\Faraid\Domain\
 * HeirType has 23 cases today and may grow — validated at the app layer
 * (Rule::enum) instead of a DB check constraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_case_heirs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('faraid_cases')->cascadeOnDelete();
            $table->string('heir_type');
            $table->unsignedInteger('count');
            $table->timestamps();

            $table->index('case_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_case_heirs');
    }
};
