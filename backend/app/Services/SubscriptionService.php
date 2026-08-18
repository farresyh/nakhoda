<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\SubscriptionPayment;
use App\Support\SubscriptionTierDefaults;

/**
 * docs/adr.md ADR-065 #10 — the single source of truth for "record a paid
 * tier": create the SubscriptionPayment row AND set the org's tier + quota
 * + subscription_status='active' together, so the two never drift apart
 * (the ADR-044 #10/#11 rule SubscriptionTierDefaults upholds — same
 * no-two-sources-of-truth principle the codebase applies via ADR-021).
 * Both the standalone record-payment flow (SubscriptionPaymentController)
 * and the paid-at-org-creation branch (PlatformOrganizationController::store)
 * call this one service — not a re-implementation per call site.
 */
class SubscriptionService
{
    public function recordPayment(Organization $organization, array $data, int $recordedBy): SubscriptionPayment
    {
        if (! empty($data['receipt_path'])) {
            $expectedPrefix = sprintf('receipts/%d/', $organization->id);
            abort_unless(str_starts_with($data['receipt_path'], $expectedPrefix), 403, 'Invalid receipt reference.');
        }

        $payment = SubscriptionPayment::create([
            'organization_id' => $organization->id,
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'amount' => $data['amount'] ?? null,
            'receipt_path' => $data['receipt_path'] ?? null,
            'tier_at_payment' => $data['tier_at_payment'],
            'recorded_by' => $recordedBy,
        ]);

        // ADR-044 #10 — tier and its quota numbers are always set together,
        // never drift apart. Still editable after the fact (a direct update
        // to organizations.*_quota) — this just sets the default. `custom`
        // resolves to null quota columns (ADR-065 #12), not a sentinel.
        $organization->update([
            'tier' => $data['tier_at_payment'],
            'subscription_status' => 'active',
            ...SubscriptionTierDefaults::quotaFor($data['tier_at_payment']),
        ]);

        return $payment;
    }
}
