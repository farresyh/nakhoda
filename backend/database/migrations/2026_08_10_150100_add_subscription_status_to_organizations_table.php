<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * docs/adr.md ADR-044 #7/#9/#12. Deliberately separate from `status`
 * (active/inactive, ADR-001-era column) — that one stays the operational
 * access switch a platform admin toggles via "Suspend Account" (#6/#8);
 * this one is the billing-state label, computed/set from `subscription_payments`
 * history (ADR-044 #4) plus the trial-expiry sweep (#9). A client can be
 * `subscription_status=overdue` while `status` stays `active` (grace period,
 * founder discretion, #8) — the two must never collapse into one column.
 *
 * `trial_ends_at` backs #12/#19's per-org 7-or-14-day trial window; the
 * expiry sweep (#9) checks this against `subscription_payments` existing
 * for the org, not against `subscription_status` alone, since this column
 * is set once at creation and never touched again after conversion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->enum('subscription_status', ['trial', 'active', 'overdue', 'cancelled'])
                ->default('trial')
                ->after('tier');
            $table->timestamp('trial_ends_at')->nullable()->after('subscription_status');
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['subscription_status', 'trial_ends_at']);
        });
    }
};
