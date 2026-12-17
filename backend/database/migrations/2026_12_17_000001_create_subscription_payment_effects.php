<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->boundLockWait();
        // Empty on upgrade. No legacy payment or organization is recalculated.
        Schema::create('subscription_payment_effects', function (Blueprint $table) {
            $table->foreignId('payment_id')->primary()->constrained('subscription_payments')->cascadeOnDelete();
            $table->enum('state', ['scheduled', 'applied', 'history', 'review']);
            $table->date('due_on')->nullable(); // Indexed work-set hint; service dates remain on the ledger.
            $table->timestamp('last_applied_at', precision: 6)->nullable();
            $table->timestamps();
            $table->index(['state', 'due_on', 'payment_id'], 'subscription_effects_due');
        });
    }

    public function down(): void
    {
        $this->boundLockWait();
        if (! Schema::hasTable('subscription_payment_effects')) {
            return;
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('LOCK TABLE subscription_payment_effects IN ACCESS EXCLUSIVE MODE');
        }
        if (DB::table('subscription_payment_effects')->exists()) {
            throw new LogicException('Cannot discard subscription service-period decisions. Pause enrollment instead.');
        }
        Schema::dropIfExists('subscription_payment_effects');
    }

    private function boundLockWait(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
