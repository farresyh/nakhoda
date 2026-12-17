<?php

namespace App\Services;

use App\Models\PaidSubscriptionAccessEvent;
use App\Models\User;

/** Explains a refusal; does not grant access or make billing decisions. */
final class OrganizationSignInNotice
{
    public function __construct(private readonly PaidSubscriptionEligibility $eligibility) {}

    /** @return array{title: string, body: string} */
    public function forBlockedMember(User $user): array
    {
        // Never call access "expired" just because a trial, a stale payment
        // date or an inactive flag exists. Reuse the reconciler's evidence,
        // including the latest ownership event and conflicting-ledger checks.
        if (($user->isLeader() || $user->isAgent()) && $user->organization?->status === 'inactive'
            && PaidSubscriptionAccess::enabled()) {
            $state = $this->eligibility->organization($user->organization_id, $this->eligibility->asOf());
            if ($state?->account_status === 'inactive' && $state->last_access_event === PaidSubscriptionAccessEvent::EXPIRED
                && $this->eligibility->isExpiredPaidCoverage($state)) {
                return [
                    'title' => 'Your agency’s subscription has expired.',
                    'body' => $user->isLeader()
                        ? 'Access to Nakhoda is paused. Contact Nakhoda Support to renew. Access will be restored once your renewal payment is recorded for the current period.'
                        : 'Access to Nakhoda is paused. Please contact your agency leader about renewing the subscription.',
                ];
            }
        }

        return [
            'title' => 'Your agency’s access has been suspended.',
            'body' => 'Contact Nakhoda Support for help.',
        ];
    }
}
