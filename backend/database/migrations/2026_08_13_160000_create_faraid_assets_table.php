<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-050 #1, PRD-faraid.md §10.3. No organization_id of its
 * own — reached only through its owning FaraidCase (already org/owner-
 * scoped), same shape as FaraidCaseHeir under FaraidCase.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('faraid_cases')->cascadeOnDelete();
            $table->enum('type', ['CASH', 'BANK', 'PROPERTY', 'VEHICLE', 'INVESTMENT', 'KWSP', 'TAKAFUL', 'OTHER']);
            $table->string('description');
            $table->unsignedBigInteger('estimated_value_sen');
            $table->enum('estate_status', ['INCLUDED', 'EXCLUDED', 'PENDING_REVIEW'])->default('PENDING_REVIEW');
            // PRD's `ownership_fraction: Rational` — stored as two ints
            // rather than a computed/string column, same representation
            // convention as the domain layer's own Rational type.
            $table->unsignedInteger('ownership_numerator')->nullable();
            $table->unsignedInteger('ownership_denominator')->nullable();
            $table->string('source_reference')->nullable();
            $table->timestamps();

            $table->index('case_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_assets');
    }
};
