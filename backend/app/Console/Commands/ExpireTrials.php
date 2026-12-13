<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Command;

class ExpireTrials extends Command
{
    protected $signature = 'platform:expire-trials';

    protected $description = 'Auto-suspend organizations whose trial period ended without a recorded payment';

    public function handle(SubscriptionService $subscriptions): int
    {
        $expired = 0;
        foreach ($subscriptions->expireUnpaidTrials(now()->toImmutable()) as $organization) {
            $this->info("Suspended (trial expired, no payment recorded): {$organization->name} (id={$organization->id})");
            $expired++;
        }

        if ($expired === 0) {
            $this->info('No expired trials found.');
        }

        return self::SUCCESS;
    }
}
