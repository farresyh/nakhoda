<?php

namespace App\Console\Commands;

use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentEffect as Effect;
use App\Services\SubscriptionPeriodEntitlements;
use App\Services\SubscriptionService;
use Illuminate\Console\Command;

final class ApplySubscriptionPeriods extends Command
{
    protected $signature = 'platform:apply-subscription-periods {--apply : Commit due transitions} {--retry-payment= : Recheck one payment after operator review}';

    protected $description = 'Apply previously scheduled tiers for the current Malaysia service day';

    public function handle(SubscriptionPeriodEntitlements $periods, SubscriptionService $subscriptions): int
    {
        $retry = $this->option('retry-payment');
        if ($retry !== null && (! ctype_digit((string) $retry) || (int) $retry < 1)) {
            $this->error('A positive payment ID is required.');

            return self::INVALID;
        }
        $payments = $retry === null ? $periods->due(100) :
            SubscriptionPayment::query()->whereKey((int) $retry)->whereNull('voided_at')
                ->whereHas('effect', fn ($q) => $q->where('state', Effect::REVIEW))->get(['id', 'organization_id'])->all();
        if (! $this->option('apply')) {
            $this->info('Dry run: '.count($payments).' candidate(s). No changes made.');

            return self::SUCCESS;
        }
        $counts = ['applied' => 0, 'history' => 0, 'review' => 0, 'skipped' => 0];
        foreach ($payments as $p) {
            $result = $subscriptions->applyDuePeriod($p->organization_id, $p->id, $retry !== null);
            $counts[$result ?? 'skipped']++;
        }
        $this->info(sprintf('Applied %d; elapsed %d; review %d; skipped %d.', ...array_values($counts)));

        return $counts['review'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
