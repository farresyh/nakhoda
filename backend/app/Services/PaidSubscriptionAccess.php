<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\PaidSubscriptionAccessEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

/** All writers here require the organization lock owned by SubscriptionService. */
final class PaidSubscriptionAccess
{
    public const BATCH_SIZE = 100;

    public function __construct(private readonly PaidSubscriptionEligibility $eligibility) {}

    public static function enabled(): bool
    {
        return config('billing.paid_subscription_expiry_enabled') === true;
    }

    public function nextBatch(): array
    {
        return $this->eligibility->nextBatch(self::BATCH_SIZE);
    }

    public function reconcileLocked(Organization $organization, bool $restoreOnly = false): ?string
    {
        if (! self::enabled() || ($restoreOnly && $organization->status !== 'inactive')) {
            return null;
        }
        $this->requireTransaction();
        // Re-read both the calendar and the ledger after locking. A renewal,
        // operator action or the next MY day may have won since selection.
        $asOf = $this->eligibility->asOf();
        $assessment = $this->eligibility->organization($organization->id, $asOf);

        return match ($assessment?->access_action) {
            PaidSubscriptionEligibility::SUSPEND => $restoreOnly ? null : $this->transition(
                $organization, 'inactive', PaidSubscriptionAccessEvent::EXPIRED, $asOf, $assessment->paid_through,
            ),
            PaidSubscriptionEligibility::RESTORE => $this->transition(
                $organization, 'active', PaidSubscriptionAccessEvent::RENEWED, $asOf, $assessment->paid_through,
            ),
            default => null,
        };
    }

    public function setManuallyLocked(Organization $organization, bool $active, int $actor): void
    {
        $this->requireTransaction();
        $newStatus = $active ? 'active' : 'inactive';
        // No new provenance for ordinary manual actions with the flag off.
        // A previously tracked organization still obeys an operator override
        // when automation is turned off or back on later.
        $tracked = PaidSubscriptionAccessEvent::query()->where('organization_id', $organization->id)->exists();
        if (! $tracked && (! self::enabled() || ! $active)) {
            $organization->update(['status' => $newStatus]);

            return;
        }

        $asOf = $this->eligibility->asOf();
        $assessment = $this->eligibility->organization($organization->id, $asOf);
        $action = $active ? PaidSubscriptionAccessEvent::MANUAL_RESTORED : PaidSubscriptionAccessEvent::MANUAL_SUSPENDED;
        $override = $active && $assessment !== null && $this->eligibility->isExpiredPaidCoverage($assessment)
            ? $assessment->paid_through : null;

        // If newer records are contradictory, the original system expiry
        // still identifies the lapse that the operator deliberately restores.
        if ($active && $assessment?->last_access_event === PaidSubscriptionAccessEvent::EXPIRED
            && $assessment->recorded_reason !== 'coverage_current') {
            $override ??= $assessment->last_access_paid_through;
        }

        if (($assessment?->last_access_event !== null || $override !== null)
            && ($organization->status !== $newStatus || $assessment->last_access_event !== $action
                || $assessment->last_access_paid_through !== $override)) {
            $this->record($organization, $action, $asOf, $override, $actor);
        }

        $organization->update(['status' => $newStatus]);
    }

    private function transition(
        Organization $organization, string $status, string $action, CarbonImmutable $asOf, string $paidThrough,
    ): string {
        $organization->update(['status' => $status]);
        $this->record($organization, $action, $asOf, $paidThrough, null);

        return $status === 'inactive' ? PaidSubscriptionEligibility::SUSPEND : PaidSubscriptionEligibility::RESTORE;
    }

    private function record(
        Organization $organization, string $action, CarbonImmutable $asOf, ?string $paidThrough, ?int $actor,
    ): void {
        PaidSubscriptionAccessEvent::query()->create([
            'organization_id' => $organization->id,
            'action' => $action,
            'as_of' => $asOf->toDateString(),
            'paid_through' => $paidThrough,
            'actor_id' => $actor,
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Paid access transitions require the organization billing transaction.');
        }
    }
}
