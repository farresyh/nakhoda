<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-044 #4 — one row per period/renewal, not a single
 * overwritten status field, so the record survives once a real payment
 * gateway is eventually integrated (a separate future ADR, not this one).
 * `tier_at_payment` reuses `organizations.tier`'s own value set — recording
 * a payment is also the moment a platform admin explicitly (re)confirms the
 * org's tier (ADR-044 #21), independent of whatever tier a trial used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('amount', 10, 2)->nullable();
            // R2 object key (ADR-044 #5) — reuses the existing 'r2' disk
            // (config/filesystems.php, ADR-040) under a receipts/ prefix,
            // not a separate bucket, so no new external provisioning step.
            $table->string('receipt_path')->nullable();
            $table->enum('tier_at_payment', ['1', '2', '3', 'custom']);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');
    }
};
