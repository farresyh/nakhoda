<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentEffect as Effect;
use App\Support\SubscriptionTierDefaults;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Calendar policy for the Console ledger. Every mutation is called after the
 * organization lock, with the same MY day throughout an operation. Account
 * access (including manual suspension) remains owned by PaidSubscriptionAccess.
 */
final class SubscriptionPeriodEntitlements
{
    public function __construct(private readonly SubscriptionCoverageReport $calendar) {}

    public function enabledFor(Organization $org): bool
    {
        // Pausing enrollment must not break a renewal we already promised.
        return config('billing.service_period_enrollment') === true
            || $org->subscriptionPayments()->whereHas('effect')->exists();
    }

    public function today(): string
    {
        return $this->calendar->asOf()->toDateString();
    }

    /** @return array{tier: string, agent_limit: ?int, monthly_message_quota: ?int, monthly_roleplay_quota: ?int} */
    public function live(Organization $org): array
    {
        $values = ['tier' => $org->tier];
        foreach (array_keys(SubscriptionTierDefaults::quotaFor($org->tier)) as $key) {
            $v = $org->getAttribute($key);
            $values[$key] = $v === null ? null : (int) $v;
        }

        return $values;
    }

    public function record(Organization $org, SubscriptionPayment $p, bool $onboarding): void
    {
        $day = $this->today();
        $state = $this->timing($p, $day);
        $this->validatePeriod($org, $p, $day, $state, $onboarding);
        if ($state === Effect::APPLIED) {
            $this->activate($org, $p);
        }
        $this->setState($p, $state);
    }

    public function correct(Organization $org, SubscriptionPayment $before, SubscriptionPayment $after): bool
    {
        $day = $this->today();
        $state = $this->timing($after, $day);
        $wasCurrent = $this->timing($before, $day) === Effect::APPLIED
            && in_array($before->effect?->state, [null, Effect::APPLIED], true);
        // Don't silently keep an already granted plan active after moving its
        // only supporting service period, or infer a replacement from old receipts.
        if ($wasCurrent && $state !== Effect::APPLIED &&
            ! $this->coveringOthers($org, $after, $day)->where('tier_at_payment', $org->tier)->exists()) {
            $this->conflict('unsafe_current_period_move', 'This would remove the only period supporting the current plan. Review the active period before rescheduling it.');
        }
        $this->validatePeriod($org, $after, $day, $state, false);
        $changed = false;
        if ($state === Effect::APPLIED) {
            if ($wasCurrent && $before->tier_at_payment !== $org->tier && $after->tier_at_payment !== $org->tier) {
                $this->conflict('entitlement_conflict', 'The current plan was changed separately. Review it before changing this payment.');
            }
            if (! $wasCurrent && ! in_array($org->subscription_status, ['active', 'overdue'], true)) {
                $this->conflict('entitlement_conflict', 'Review the billing state before making this period effective.');
            }
            $changed = $wasCurrent ? $this->applyTier($org, $after) : $this->activate($org, $after);
        }
        // Unknown legacy historical grants are never relabelled as never-applied.
        if ($state !== Effect::HISTORY || $before->effect !== null) {
            $this->setState($after, $state);
        }

        return $changed;
    }

    public function assertSafeVoid(Organization $org, SubscriptionPayment $p): void
    {
        // Protect the last actually applied grant even after its end date:
        // deleting the only evidence of a lapse could suppress paid expiry.
        $active = SubscriptionPayment::query()->whereBelongsTo($org)->whereNull('voided_at');
        $applied = (clone $active)->join('subscription_payment_effects as e', 'e.payment_id', '=', 'subscription_payments.id')
            ->whereNotNull('e.last_applied_at')->orderByDesc('e.last_applied_at')->orderByDesc('subscription_payments.id')
            ->value('subscription_payments.id');
        $ownerId = $applied ?? (clone $active)->whereDoesntHave('effect')->orderByDesc('id')->value('id');
        $ownsGrant = (int) $ownerId === $p->id;

        $samePeriod = $this->others($org, $p)
            ->whereDate('period_start', $p->period_start->toDateString())
            ->whereDate('period_end', $p->period_end->toDateString());
        if (! $ownsGrant) {
            if ($this->timing($p, $this->today()) !== Effect::APPLIED) {
                return;
            }
            // An obsolete legacy duplicate is not the current entitlement.
            // Operators can remove an older mistaken tier while keeping the full
            // service window and the later receipt supporting the live tier.
            if ($p->effect === null && $p->tier_at_payment !== $org->tier &&
                (clone $samePeriod)->where('tier_at_payment', $org->tier)
                    ->where(fn ($q) => $q->where(fn ($q) => $q->whereDoesntHave('effect')->where('id', '>', $p->id))
                        ->orWhereHas('effect', fn ($q) => $q->where('state', Effect::APPLIED)))->exists()) {
                return;
            }
        }
        if (! $samePeriod->where('tier_at_payment', $p->tier_at_payment)->where('amount', $p->amount)->exists()) {
            $this->conflict('unsafe_current_payment_void', 'This payment may support the live plan and has no identical active replacement. Correct it instead.');
        }
    }

    /** A small indexed work set; an expired missed period is processed as history, never replayed as a grant. */
    public function due(int $limit): array
    {
        return SubscriptionPayment::query()->join('subscription_payment_effects as e', 'e.payment_id', '=', 'subscription_payments.id')
            ->where('e.state', Effect::SCHEDULED)->whereNull('voided_at')
            ->where('e.due_on', '<=', $this->today())
            ->orderBy('e.due_on')->orderBy('e.payment_id')->limit($limit)
            ->get(['subscription_payments.id', 'organization_id'])->all();
    }

    public function settle(Organization $org, SubscriptionPayment $p, bool $retryReview): ?string
    {
        if ($p->voided_at || ! in_array($p->effect?->state, $retryReview ? [Effect::SCHEDULED, Effect::REVIEW] : [Effect::SCHEDULED], true)) {
            return null;
        }
        $day = $this->today();
        $state = $this->timing($p, $day);
        if ($state === Effect::SCHEDULED) {
            return null;
        }
        if ($state === Effect::APPLIED) {
            if (! in_array($org->subscription_status, ['overdue', 'active'], true)
                || $this->conflictingTiers($org, $p)->exists()
                || ! $this->canApply($org, $p)) {
                $this->setState($p, Effect::REVIEW);
                Log::warning('subscription_period.review_required', ['payment_id' => $p->id]);

                return Effect::REVIEW;
            }
            $this->activate($org, $p);
        }
        $this->setState($p, $state);

        return $state;
    }

    private function validatePeriod(Organization $org, SubscriptionPayment $p, string $day, string $state, bool $onboarding): void
    {
        $outsideToday = $state !== Effect::APPLIED;
        $firstPaidPeriod = $onboarding || $org->subscription_status === 'trial';
        $advanceWithoutPaidHistory = $state === Effect::SCHEDULED && (
            ! in_array($org->subscription_status, ['active', 'overdue'], true)
            || ! $this->others($org, $p)->whereDate('period_start', '<=', $day)->exists()
        );
        if (($outsideToday && $firstPaidPeriod) || $advanceWithoutPaidHistory) {
            throw ValidationException::withMessages(['period_start' => 'The first paid period must include today in Malaysia. Only an existing paid subscription can renew in advance.']);
        }
        if ($this->conflictingTiers($org, $p)->exists()) {
            $this->conflict('payment_tier_overlap', 'Different tiers cannot cover the same Malaysia service day. Review the overlapping dates.');
        }
        // Don't confirm a scheduled change already known to require manual review.
        if ($state === Effect::SCHEDULED && ! $this->canApply($org, $p)) {
            $this->conflict('entitlement_conflict', 'The organization has custom limits. Review them before scheduling a different tier.');
        }
    }

    private function timing(SubscriptionPayment $p, string $day): string
    {
        return match (true) {
            $p->period_start->toDateString() > $day => Effect::SCHEDULED,
            $p->period_end->toDateString() < $day => Effect::HISTORY,
            default => Effect::APPLIED,
        };
    }

    private function canApply(Organization $org, SubscriptionPayment $p): bool
    {
        return $org->tier === $p->tier_at_payment ||
            $this->live($org) === ['tier' => $org->tier, ...SubscriptionTierDefaults::quotaFor($org->tier)];
    }

    private function activate(Organization $org, SubscriptionPayment $p): bool
    {
        $changed = $this->applyTier($org, $p);
        $org->update(['subscription_status' => 'active']);

        return $changed;
    }

    private function applyTier(Organization $org, SubscriptionPayment $p): bool
    {
        if ($org->tier === $p->tier_at_payment) {
            return false; // Same-tier renewal preserves deliberate quota overrides.
        }
        if (! $this->canApply($org, $p)) {
            $this->conflict('entitlement_conflict', 'Custom quotas would be overwritten. Review the organization before applying a different tier.');
        }
        $org->update(['tier' => $p->tier_at_payment, ...SubscriptionTierDefaults::quotaFor($p->tier_at_payment)]);

        return true;
    }

    private function setState(SubscriptionPayment $payment, string $state): void
    {
        $values = ['state' => $state, 'due_on' => $state === Effect::SCHEDULED ? $payment->period_start->toDateString() : null];
        if ($state === Effect::APPLIED) {
            $values['last_applied_at'] = now()->utc()->format('Y-m-d H:i:s.u');
        }
        $payment->effect()->updateOrCreate([], $values);
    }

    private function others(Organization $org, SubscriptionPayment $p): Builder
    {
        return SubscriptionPayment::query()->whereBelongsTo($org)->whereNull('voided_at')->whereKeyNot($p->id);
    }

    private function coveringOthers(Organization $org, SubscriptionPayment $p, string $day): Builder
    {
        return $this->others($org, $p)->whereDate('period_start', '<=', $day)->whereDate('period_end', '>=', $day);
    }

    private function conflictingTiers(Organization $org, SubscriptionPayment $p): Builder
    {
        return $this->others($org, $p)->where('tier_at_payment', '!=', $p->tier_at_payment)
            ->whereDate('period_start', '<=', $p->period_end->toDateString())
            ->whereDate('period_end', '>=', $p->period_start->toDateString());
    }

    private function conflict(string $code, string $message): never
    {
        abort(response()->json(['code' => $code, 'message' => $message], 409));
    }
}
