<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The new foreign keys briefly lock their parent tables. Do not
        // queue writes behind a deployment waiting indefinitely for them.
        $this->limitPostgresLockWait();

        Schema::create('paid_subscription_access_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->enum('action', ['paid_expiry_suspended', 'paid_renewal_restored', 'manual_suspended', 'manual_restored']);
            $table->date('as_of');
            $table->date('paid_through')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->index(['organization_id', 'id'], 'paid_subscription_access_latest');
        });
    }

    public function down(): void
    {
        $this->limitPostgresLockWait();
        if (! Schema::hasTable('paid_subscription_access_events')) {
            return;
        }
        if (DB::getDriverName() === 'pgsql') {
            // Laravel runs this migration in a PostgreSQL transaction.
            // Do not allow an append between the check and the drop.
            DB::statement('LOCK TABLE paid_subscription_access_events IN ACCESS EXCLUSIVE MODE');
        }
        if (DB::table('paid_subscription_access_events')->exists()) {
            throw new LogicException('Cannot drop paid subscription access provenance.');
        }

        Schema::dropIfExists('paid_subscription_access_events');
    }

    private function limitPostgresLockWait(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("SET LOCAL lock_timeout = '5s'");
        }
    }
};
