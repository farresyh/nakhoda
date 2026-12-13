<?php

namespace App\Console\Commands;

use App\Services\PaidSubscriptionAccess;
use App\Services\PaidSubscriptionEligibility;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;

final class ReconcilePaidSubscriptions extends Command
{
    protected $signature = 'platform:reconcile-paid-subscriptions {--apply : Apply transitions when paid expiry is enabled}';

    protected $description = 'Preview or reconcile paid subscription access from recorded Malaysia-date coverage';

    public function handle(PaidSubscriptionAccess $access, SubscriptionService $subscriptions): int
    {
        $apply = (bool) $this->option('apply');
        if ($apply && ! PaidSubscriptionAccess::enabled()) {
            $this->error('Paid subscription expiry is disabled. No changes applied.');

            return self::FAILURE;
        }

        $batch = $access->nextBatch();
        $suspended = $restored = $skipped = 0;
        foreach ($batch as $candidate) {
            $action = $apply ? $subscriptions->reconcilePaidAccess((int) $candidate->id) : $candidate->access_action;

            match ($action) {
                PaidSubscriptionEligibility::SUSPEND => $suspended++,
                PaidSubscriptionEligibility::RESTORE => $restored++,
                default => $skipped++,
            };
        }

        $mode = $apply ? 'Applied: suspended' : 'Dry run (no changes): would suspend';
        $resumed = $apply ? 'restored' : 'would restore';
        $this->info("{$mode} {$suspended}, {$resumed} {$restored}, skipped {$skipped}.");
        if (count($batch) === PaidSubscriptionAccess::BATCH_SIZE) {
            $this->line('Batch limit reached; additional transitions may remain.');
        }

        return self::SUCCESS;
    }
}
