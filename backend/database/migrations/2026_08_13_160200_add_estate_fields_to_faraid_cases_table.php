<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-050 #2/#6, PRD-faraid.md §10.2/§10.6. Wasiat and harta
 * sepencarian are singular-per-case concepts (unlike assets/obligations,
 * which are naturally multi-row) — columns directly on faraid_cases, same
 * pattern as net_estate_sen already added in ADR-049. net_estate_status is
 * deliberately independent from the existing `status` column (which stays
 * about heir-calculation outcome only, untouched by this migration).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->unsignedBigInteger('wasiat_amount_sen')->nullable()->after('net_estate_sen');
            $table->enum('wasiat_validation_status', ['NONE', 'VALIDATED', 'PENDING', 'DISPUTED'])->default('NONE')->after('wasiat_amount_sen');
            $table->enum('wasiat_beneficiary_is_heir', ['YES', 'NO', 'UNKNOWN'])->default('UNKNOWN')->after('wasiat_validation_status');
            $table->enum('wasiat_heirs_consented', ['YES', 'NO', 'NOT_APPLICABLE', 'UNKNOWN'])->default('UNKNOWN')->after('wasiat_beneficiary_is_heir');
            $table->enum('harta_sepencarian_claim_status', ['NONE', 'PENDING', 'CONFIRMED', 'REJECTED'])->default('NONE')->after('wasiat_heirs_consented');
            $table->unsignedBigInteger('harta_sepencarian_confirmed_amount_sen')->nullable()->after('harta_sepencarian_claim_status');
            $table->text('harta_sepencarian_reference')->nullable()->after('harta_sepencarian_confirmed_amount_sen');
            // ADR-050 #6 — independent from `status` (heir-calculation
            // outcome). unresolved: any financial fact still PENDING/
            // DISPUTED/PENDING_REVIEW at lock time. final: all confirmed.
            $table->enum('net_estate_status', ['unresolved', 'final'])->default('unresolved')->after('harta_sepencarian_reference');
        });
    }

    public function down(): void
    {
        Schema::table('faraid_cases', function (Blueprint $table) {
            $table->dropColumn([
                'wasiat_amount_sen', 'wasiat_validation_status', 'wasiat_beneficiary_is_heir', 'wasiat_heirs_consented',
                'harta_sepencarian_claim_status', 'harta_sepencarian_confirmed_amount_sen', 'harta_sepencarian_reference',
                'net_estate_status',
            ]);
        });
    }
};
