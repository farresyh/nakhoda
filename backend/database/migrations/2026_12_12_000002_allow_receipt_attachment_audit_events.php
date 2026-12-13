<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'subscription_payment_audit_events';

    public function up(): void
    {
        $this->actions(['corrected', 'voided', 'receipt_attached']);
    }

    public function down(): void
    {
        if (DB::table(self::TABLE)->where('action', 'receipt_attached')->exists()) {
            throw new RuntimeException('Receipt history exists. Roll back only the application code.');
        }
        $this->actions(['corrected', 'voided']);
    }

    private function actions(array $values): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // Laravel's PostgreSQL enum is VARCHAR + CHECK, not a native enum.
            // Swap only that constraint, inside PostgreSQL's migration transaction.
            $check = 'subscription_payment_audit_events_action_check';
            DB::statement('ALTER TABLE '.self::TABLE.' DROP CONSTRAINT '.$check);
            DB::statement('ALTER TABLE '.self::TABLE.' ADD CONSTRAINT '.$check." CHECK (action IN ('".implode("','", $values)."'))");

            return;
        }
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->enum('action', $values)->change());
    }
};
