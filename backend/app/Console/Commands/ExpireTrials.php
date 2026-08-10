<?php

namespace App\Console\Commands;

use App\Models\Organization;
use Illuminate\Console\Command;

/**
 * docs/adr.md ADR-044 #9 — the one deliberately automatic enforcement in
 * ADR-044: a trial (subscription_status=trial) that runs past
 * trial_ends_at with NO subscription_payments row ever recorded gets
 * auto-suspended. Different risk class from an existing paying client
 * lapsing (#8, flag-only, founder discretion) — a trial has no established
 * payment relationship to protect, and every extra day is unmetered LLM
 * cost exposure with no cap.
 */
class ExpireTrials extends Command
{
    protected $signature = 'platform:expire-trials';

    protected $description = 'Auto-suspend organizations whose trial period ended without a recorded payment';

    public function handle(): int
    {
        $expired = Organization::where('subscription_status', 'trial')
            ->where('trial_ends_at', '<', now())
            ->whereDoesntHave('subscriptionPayments')
            ->get();

        foreach ($expired as $organization) {
            $organization->update(['status' => 'inactive', 'subscription_status' => 'overdue']);
            $this->info("Suspended (trial expired, no payment recorded): {$organization->name} (id={$organization->id})");
        }

        if ($expired->isEmpty()) {
            $this->info('No expired trials found.');
        }

        return self::SUCCESS;
    }
}
