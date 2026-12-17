<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPaymentEffect;
use App\Support\SubscriptionTierDefaults;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Record payments and apply their corresponding entitlement decision atomically.
 * All billing writes serialize on the organization row before touching a payment.
 */
class SubscriptionService
{
    public function __construct(
        private PaymentReceiptFiles $receiptFiles,
        private PaidSubscriptionAccess $paidAccess,
        private SubscriptionPeriodEntitlements $periods,
    ) {}

    public function setManualAccess(Organization $organization, bool $active, int $actor): Organization
    {
        return DB::transaction(function () use ($organization, $active, $actor) {
            $locked = $this->lockOrganization($organization->id);
            $this->paidAccess->setManuallyLocked($locked, $active, $actor);

            return $locked;
        }, 3);
    }

    public function reconcilePaidAccess(int $organizationId): ?string
    {
        if (! PaidSubscriptionAccess::enabled()) {
            return null;
        }

        return DB::transaction(function () use ($organizationId): ?string {
            try {
                // Never wait indefinitely on an operator. A skipped row
                // stays eligible for the next scheduled batch.
                $locked = $this->lockOrganization($organizationId, skipLocked: true);
            } catch (ModelNotFoundException) {
                return null;
            }

            return $this->paidAccess->reconcileLocked($locked);
        }, 3);
    }

    public function recordPayment(Organization $organization, array $data, int $recordedBy, bool $onboarding = false): SubscriptionPayment
    {
        if (! empty($data['receipt_path'])) {
            $expectedPrefix = sprintf('receipts/%d/', $organization->id);
            abort_unless(str_starts_with($data['receipt_path'], $expectedPrefix), 403, 'Invalid receipt reference.');
        }

        return DB::transaction(function () use ($organization, $data, $recordedBy, $onboarding) {
            $lockedOrganization = $this->lockOrganization($organization->id);
            $start = Carbon::parse($data['period_start'])->toDateString();
            $end = Carbon::parse($data['period_end'])->toDateString();
            $this->rejectDuplicatePeriod($lockedOrganization, $start, $end);

            $payment = SubscriptionPayment::create([
                'organization_id' => $lockedOrganization->id,
                'period_start' => $start,
                'period_end' => $end,
                'amount' => $data['amount'] ?? null,
                'receipt_path' => $data['receipt_path'] ?? null,
                'tier_at_payment' => $data['tier_at_payment'],
                'recorded_by' => $recordedBy,
            ]);

            if ($this->periods->enabledFor($lockedOrganization)) {
                $this->periods->record($lockedOrganization, $payment, $onboarding);
            } else {
                // Compatibility for agencies not enrolled in service-date billing.
                $lockedOrganization->update([
                    'tier' => $data['tier_at_payment'],
                    'subscription_status' => 'active',
                    ...SubscriptionTierDefaults::quotaFor($data['tier_at_payment']),
                ]);
            }

            $this->paidAccess->reconcileLocked($lockedOrganization, restoreOnly: true);

            // Paid-at-creation returns the same Organization instance supplied by its caller.
            $organization->setRawAttributes($lockedOrganization->getAttributes(), true);

            return $payment;
        }, 3);
    }

    /**
     * ADR-044 #8/#9: expire only unpaid trials. A paying customer's overdue
     * coverage and manually suspended access are not changed by this sweep.
     *
     * @return iterable<Organization> Organizations whose expiry committed
     */
    public function expireUnpaidTrials(DateTimeInterface $cutoff): iterable
    {
        // Candidates are only a hint; never accumulate or lock the whole list.
        foreach ($this->unpaidTrialsBefore($cutoff)->select('id')->lazyById(100) as $candidate) {
            $expired = DB::transaction(function () use ($candidate, $cutoff): ?Organization {
                try {
                    $organization = $this->lockOrganization($candidate->id);
                } catch (ModelNotFoundException) {
                    return null;
                }

                // Run a fresh query after acquiring the same lock as recordPayment.
                // A payment may have committed while this candidate was waiting.
                if (! $this->unpaidTrialsBefore($cutoff)->whereKey($organization->id)->exists()) {
                    return null;
                }

                $organization->update(['status' => 'inactive', 'subscription_status' => 'overdue']);

                return $organization;
            }, 3);

            if ($expired !== null) {
                yield $expired;
            }
        }
    }

    private function unpaidTrialsBefore(DateTimeInterface $cutoff): Builder
    {
        return Organization::query()->where('subscription_status', 'trial')
            ->where('trial_ends_at', '<', $cutoff)
            ->whereDoesntHave('subscriptionPayments'); // Any recorded row, even voided, is history.
    }

    /** @return array{SubscriptionPayment, bool} */
    public function correctPayment(
        Organization $organization,
        SubscriptionPayment $payment,
        array $data,
        int $actor,
    ): array {
        return DB::transaction(function () use ($organization, $payment, $data, $actor) {
            $lockedOrganization = $this->lockOrganization($organization->id);
            $payment = $this->lockEditablePayment($lockedOrganization, $payment, (int) $data['expected_revision']);
            $changes = [
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'tier_at_payment' => (string) $data['tier_at_payment'],
            ];
            $before = $this->snapshot($payment);

            $datesChanged = $changes['period_start'] !== $before['period_start']
                || $changes['period_end'] !== $before['period_end'];
            $tierChanged = $changes['tier_at_payment'] !== $before['tier_at_payment'];

            if (! $datesChanged && ! $tierChanged) {
                throw ValidationException::withMessages(['subscription_payment' => 'No payment fields changed.']);
            }

            if ($datesChanged) {
                $this->rejectDuplicatePeriod(
                    $lockedOrganization, $changes['period_start'], $changes['period_end'], $payment->id,
                );
            }

            $previousPayment = clone $payment;
            $oldEntitlement = $this->periods->live($lockedOrganization);
            $payment->fill($changes);
            $payment->revision++;
            $payment->save();
            $entitlementUpdated = $this->periods->enabledFor($lockedOrganization)
                ? $this->periods->correct($lockedOrganization, $previousPayment, $payment)
                : $this->correctLegacyTier($lockedOrganization, $previousPayment, $payment, $oldEntitlement);
            if ($entitlementUpdated) {
                $before['organization_entitlement'] = $oldEntitlement;
            }
            $after = $this->snapshot($payment);
            if ($entitlementUpdated) {
                $after['organization_entitlement'] = $this->periods->live($lockedOrganization);
            }
            $this->recordAudit($payment, $actor, 'corrected', $data['reason'], $before, $after);
            $this->paidAccess->reconcileLocked($lockedOrganization, restoreOnly: true);

            return [$payment, $entitlementUpdated];
        }, 3);
    }

    /** Unenrolled agencies retain the historical latest-recorded-payment contract (ADR-103). */
    private function correctLegacyTier(Organization $org, SubscriptionPayment $before, SubscriptionPayment $after, array $live): bool
    {
        if ($before->tier_at_payment === $after->tier_at_payment || $org->tier === $after->tier_at_payment
            || $this->latestActivePayment($org)?->id !== $after->id) {
            return false;
        }
        if ($live !== ['tier' => $before->tier_at_payment, ...SubscriptionTierDefaults::quotaFor($before->tier_at_payment)]) {
            $this->conflict('entitlement_conflict', 'The organization tier or quotas were changed separately. Review those settings before correcting this tier.');
        }
        // Do not reactivate access or overwrite fair-use overrides.
        $org->update(['tier' => $after->tier_at_payment, ...SubscriptionTierDefaults::quotaFor($after->tier_at_payment)]);

        return true;
    }

    public function voidPayment(
        Organization $organization,
        SubscriptionPayment $payment,
        array $data,
        int $actor,
    ): SubscriptionPayment {
        return DB::transaction(function () use ($organization, $payment, $data, $actor) {
            $lockedOrganization = $this->lockOrganization($organization->id);
            $payment = $this->lockEditablePayment($lockedOrganization, $payment, (int) $data['expected_revision']);
            $before = $this->snapshot($payment);

            if ($this->periods->enabledFor($lockedOrganization)) {
                $this->periods->assertSafeVoid($lockedOrganization, $payment);
                $payment->effect()->whereNotNull('due_on')->update(['due_on' => null]);
            } elseif ($this->latestActivePayment($lockedOrganization)?->id === $payment->id) {
                $replacement = $this->latestActivePayment($lockedOrganization, $payment->id);

                // An arbitrary prior payment could shorten coverage or imply a
                // different tier. Only a like-for-like preceding record is safe.
                if ($replacement === null
                    || $replacement->period_start->toDateString() !== $before['period_start']
                    || $replacement->period_end->toDateString() !== $before['period_end']
                    || $replacement->tier_at_payment !== $payment->tier_at_payment
                    || $replacement->amount !== $payment->amount
                ) {
                    $this->conflict(
                        'unsafe_current_payment_void',
                        'This is the latest recorded payment and has no identical active replacement. Correct the record instead; it was not voided.',
                    );
                }
            }

            $payment->voided_at = now();
            $payment->voided_by = $actor;
            $payment->revision++;
            $payment->save();
            $this->recordAudit($payment, $actor, 'voided', $data['reason'], $before, $this->snapshot($payment));
            $this->paidAccess->reconcileLocked($lockedOrganization, restoreOnly: true);

            return $payment;
        }, 3);
    }

    public function assertReceiptMissing(SubscriptionPayment $payment, int $expectedRevision): void
    {
        $this->assertEditable($payment, $expectedRevision);
        $this->requireEmptyReceipt($payment);
    }

    private function requireEmptyReceipt(SubscriptionPayment $payment): void
    {
        if ($payment->receipt_path !== null) {
            $this->conflict('receipt_already_attached', 'This payment already has a receipt. It cannot be replaced.');
        }
    }

    public function attachReceipt(
        Organization $organization, SubscriptionPayment $payment, int $expectedRevision, int $actor, string $uploadKey,
    ): SubscriptionPayment {
        $this->assertReceiptMissing($payment, $expectedRevision);
        // All remote I/O is outside the billing lock. Recheck AFTER sealing.
        $files = $this->receiptFiles;
        $path = $files->seal($payment, $actor, $uploadKey);
        try {
            $result = DB::transaction(function () use ($organization, $payment, $expectedRevision, $actor, $path) {
                $org = $this->lockOrganization($organization->id);
                $locked = $this->lockEditablePayment($org, $payment, $expectedRevision);
                $this->requireEmptyReceipt($locked);
                $before = $this->snapshot($locked) + ['has_receipt' => false];
                $locked->receipt_path = $path;
                $locked->revision++;
                $locked->save();
                $this->recordAudit($locked, $actor, 'receipt_attached', 'Added a missing receipt.', $before,
                    $this->snapshot($locked) + ['has_receipt' => true]);

                return $locked;
            }, 3);
        } catch (HttpResponseException|ModelNotFoundException $e) {
            // Only definite pre-commit conflicts. On unknown DB commit outcome,
            // never delete a private copy that might already be referenced.
            $files->discard($path);
            throw $e;
        } catch (Throwable $e) {
            // An unavailable database cannot prove whether the transaction
            // committed. Keep the copy for reconciliation; never delete evidence.
            Log::error('payment_receipt.commit_unconfirmed', ['payment_id' => $payment->id]);
            throw $e;
        }
        $files->discard($uploadKey);

        return $result;
    }

    public function applyDuePeriod(int $organizationId, int $paymentId, bool $retryReview = false): ?string
    {
        return DB::transaction(function () use ($organizationId, $paymentId, $retryReview) {
            try {
                $org = $this->lockOrganization($organizationId, skipLocked: true);
            } catch (ModelNotFoundException) {
                return null;
            }
            // Candidates and the service date can change before this lock.
            $payment = SubscriptionPayment::query()->whereBelongsTo($org)->lockForUpdate()->find($paymentId);
            if (! $payment) {
                return null;
            }
            $state = $this->periods->settle($org, $payment, $retryReview);
            if ($state === SubscriptionPaymentEffect::APPLIED) {
                $this->paidAccess->reconcileLocked($org, restoreOnly: true);
            }

            return $state;
        }, 3);
    }

    private function lockOrganization(int $id, bool $skipLocked = false): Organization
    {
        $query = Organization::query();

        return ($skipLocked ? $query->lock('for update skip locked') : $query->lockForUpdate())->findOrFail($id);
    }

    private function lockEditablePayment(
        Organization $organization,
        SubscriptionPayment $payment,
        int $expectedRevision,
    ): SubscriptionPayment {
        $locked = SubscriptionPayment::query()
            ->whereBelongsTo($organization)->lockForUpdate()->findOrFail($payment->id);

        $this->assertEditable($locked, $expectedRevision);

        return $locked;
    }

    private function assertEditable(SubscriptionPayment $payment, int $expectedRevision): void
    {
        if ($payment->revision !== $expectedRevision) {
            $this->conflict('payment_revision_conflict', 'Another operator changed this payment. Refresh the payment history and try again.');
        }
        if ($payment->voided_at !== null) {
            $this->conflict('payment_voided', 'This payment was already voided and cannot be changed.');
        }
    }

    private function activePayments(Organization $organization): Builder
    {
        return SubscriptionPayment::query()->whereBelongsTo($organization)->whereNull('voided_at');
    }

    private function latestActivePayment(Organization $organization, ?int $exclude = null): ?SubscriptionPayment
    {
        $active = $this->activePayments($organization);
        if ($exclude !== null) {
            $active->whereKeyNot($exclude);
        }

        return $active->orderByDesc('id')->lockForUpdate()->first();
    }

    private function rejectDuplicatePeriod(Organization $organization, string $start, string $end, ?int $exclude = null): void
    {
        $active = $this->activePayments($organization)
            ->whereDate('period_start', $start)->whereDate('period_end', $end);

        if ($exclude !== null) {
            $active->whereKeyNot($exclude);
        }
        if ($active->exists()) {
            $this->conflict('payment_period_conflict', 'This organization already has a payment for these exact dates. Correct the existing payment instead.');
        }
    }

    private function snapshot(SubscriptionPayment $payment): array
    {
        return [
            'period_start' => $payment->period_start->toDateString(),
            'period_end' => $payment->period_end->toDateString(),
            'tier_at_payment' => $payment->tier_at_payment,
            'revision' => $payment->revision,
            'voided_at' => $payment->voided_at?->toISOString(),
            'voided_by' => $payment->voided_by,
        ];
    }

    private function recordAudit(
        SubscriptionPayment $payment,
        int $actor,
        string $action,
        string $reason,
        array $before,
        array $after,
    ): void {
        $payment->auditEvents()->create([
            'payment_revision' => $payment->revision,
            'actor_id' => $actor,
            'action' => $action,
            'reason' => $reason,
            'before' => $before,
            'after' => $after,
        ]);
    }

    private function conflict(string $code, string $message): never
    {
        abort(response()->json(['code' => $code, 'message' => $message], 409));
    }
}
