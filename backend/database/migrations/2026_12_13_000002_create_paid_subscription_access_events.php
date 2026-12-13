<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
        if (DB::table('paid_subscription_access_events')->exists()) {
            throw new LogicException('Cannot drop paid subscription access provenance.');
        }

        Schema::dropIfExists('paid_subscription_access_events');
    }
};
