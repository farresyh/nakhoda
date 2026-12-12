<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('voided_at')->nullable();
            // Keep attribution even if the platform account is later removed.
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->index(['organization_id', 'voided_at', 'period_end'], 'subscription_payments_coverage_index');
        });

        Schema::create('subscription_payment_audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_payment_id');
            $table->foreign('subscription_payment_id', 'subscription_payment_audit_payment_fk')
                ->references('id')->on('subscription_payments')->restrictOnDelete();
            $table->unsignedInteger('payment_revision');
            // Deliberately not a cascading FK: the immutable ledger retains the actor ID.
            $table->unsignedBigInteger('actor_id');
            $table->enum('action', ['corrected', 'voided']);
            $table->string('reason', 500);
            $table->json('before');
            $table->json('after');
            $table->timestamp('created_at');
            $table->unique(['subscription_payment_id', 'payment_revision'], 'subscription_payment_audit_revision_unique');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('subscription_payment_audit_events')
            && DB::table('subscription_payment_audit_events')->exists()
        ) {
            throw new RuntimeException('Cannot drop a payment audit ledger with events. Roll back only the application code.');
        }

        Schema::dropIfExists('subscription_payment_audit_events');

        Schema::table('subscription_payments', function (Blueprint $table) {
            $table->dropIndex('subscription_payments_coverage_index');
            $table->dropColumn(['revision', 'voided_at', 'voided_by']);
        });
    }
};
