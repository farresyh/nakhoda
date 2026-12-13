<?php

namespace App\Support;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;

/** One rule family: provider receipt at least N calendar days before expiry. */
final class RenewalReceiptDeadline
{
    public const MAX_DAYS = 366;

    public static function ruleText(int $days, string $language): string
    {
        return $language === 'en'
            ? "The provider must receive the renewal application at least {$days} calendar days before the policy expiry date. Timing alone does not confirm renewal."
            : "Penyedia mesti menerima permohonan pembaharuan sekurang-kurangnya {$days} hari kalendar sebelum tarikh tamat polisi. Syarat masa sahaja tidak mengesahkan pembaharuan.";
    }

    public static function dateIsValid(string $value): bool
    {
        return self::parseDate($value) !== null;
    }

    /** Dates are the agent's reported calendar dates, not independently verified facts. */
    public static function assess(int $minimumDays, ?string $received, ?string $expires): array
    {
        $receiptDate = self::parseDate($received);
        $expiryDate = self::parseDate($expires);
        $cutoff = $expiryDate?->sub(new DateInterval("P{$minimumDays}D"));
        $cutoffDate = $cutoff?->format('Y-m-d');
        if ($receiptDate === null || $expiryDate === null) {
            return [
                'status' => 'missing_dates',
                'latest_receipt_on' => $cutoffDate,
                'missing' => array_values(array_filter([
                    $receiptDate === null ? 'provider_received_on' : null,
                    $expiryDate === null ? 'policy_expires_on' : null,
                ])),
            ];
        }

        $actualDays = (int) $receiptDate->diff($expiryDate)->format('%r%a');

        return [
            'status' => $receiptDate <= $cutoff ? 'timing_met' : 'timing_not_met',
            'actual_days' => $actualDays,
            'latest_receipt_on' => $cutoffDate,
        ];
    }

    private static function parseDate(?string $value): ?DateTimeImmutable
    {
        if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)
            || $value < '1900-01-01' || $value > '2199-12-31') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
