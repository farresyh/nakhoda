<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * docs/adr.md ADR-044 #10/#11. Canonical source for tier -> quota numbers —
 * every place that sets `organizations.tier` (trial creation, recording a
 * payment) applies these together, so `tier` and the quota columns never
 * drift apart. Numbers are docs/progress.md's documented pricing tiers
 * (explicitly flagged there as unvalidated starting guesses, expected to
 * change after JW's first 1-3 months of real usage) — `custom` = the
 * "Unlimited" label, ADR-044 #11: null columns, not an arbitrary large
 * number.
 */
class SubscriptionTierDefaults
{
    private const QUOTAS = [
        '1' => ['agent_limit' => 5, 'monthly_message_quota' => 300, 'monthly_roleplay_quota' => 10],
        '2' => ['agent_limit' => 10, 'monthly_message_quota' => 400, 'monthly_roleplay_quota' => 13],
        '3' => ['agent_limit' => 20, 'monthly_message_quota' => 500, 'monthly_roleplay_quota' => 15],
        'custom' => ['agent_limit' => null, 'monthly_message_quota' => null, 'monthly_roleplay_quota' => null],
    ];

    /**
     * @return array{agent_limit: int|null, monthly_message_quota: int|null, monthly_roleplay_quota: int|null}
     */
    public static function quotaFor(string $tier): array
    {
        return self::QUOTAS[$tier] ?? throw new InvalidArgumentException("Unknown tier: {$tier}");
    }
}
