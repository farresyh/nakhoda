<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-050 #1, PRD-faraid.md §10.4/§10.5. Funeral expenses fold
 * into this table as type=FUNERAL rather than a separate table — see
 * ADR-050 #1's rationale (same "deduction from estate with a status" shape
 * as a debt, and ADR-049's own Consequence only ever named two tables here).
 * No organization_id of its own, same reasoning as faraid_assets.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faraid_obligations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('case_id')->constrained('faraid_cases')->cascadeOnDelete();
            $table->enum('type', ['FUNERAL', 'BANK', 'PERSONAL', 'ZAKAT', 'NAZAR', 'OTHER']);
            $table->unsignedBigInteger('amount_sen');
            $table->enum('status', ['CONFIRMED', 'DISPUTED', 'PENDING'])->default('PENDING');
            $table->string('reference')->nullable();
            $table->timestamps();

            $table->index('case_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faraid_obligations');
    }
};
