<?php

namespace App\Faraid\Domain;

/**
 * Result-shape invariants (PRD §32.2) — checked against a finished
 * CalculationResult regardless of which resolver produced it, so these can
 * be tested against hand-built fixtures before the fard/hijab/asabah engine
 * (Gate 2+) exists.
 */
final class Invariants
{
    /**
     * @return string[] violation descriptions; empty means valid
     */
    public static function check(CalculationResult $result): array
    {
        $violations = [
            ...self::checkEligibleShares($result),
            ...self::checkBlockedShares($result),
        ];

        if ($result->status === CalculationStatus::CALCULATED) {
            $violations = [
                ...$violations,
                ...self::checkShareConservation($result),
                ...self::checkMoneyConservation($result),
            ];
        }

        return $violations;
    }

    /** @return string[] */
    private static function checkEligibleShares(CalculationResult $result): array
    {
        $violations = [];

        foreach ($result->heirs as $heir) {
            if ($heir->finalShare === null) {
                $violations[] = "{$heir->heirType->value}: eligible heir missing finalShare";

                continue;
            }
            if ($heir->finalShare->isNegative()) {
                $violations[] = "{$heir->heirType->value}: finalShare is negative ({$heir->finalShare->toDisplayString()})";
            }
        }

        return $violations;
    }

    /** @return string[] */
    private static function checkBlockedShares(CalculationResult $result): array
    {
        $violations = [];

        foreach ($result->blockedHeirs as $heir) {
            if (! in_array($heir->status, [HeirStatus::BLOCKED, HeirStatus::DISQUALIFIED], true)) {
                $violations[] = "{$heir->heirType->value}: in blockedHeirs with status {$heir->status->value}";
            }
            if ($heir->finalShare !== null && ! $heir->finalShare->isZero()) {
                $violations[] = "{$heir->heirType->value}: blocked/disqualified but finalShare is {$heir->finalShare->toDisplayString()}, expected zero";
            }
        }

        return $violations;
    }

    /** @return string[] */
    private static function checkShareConservation(CalculationResult $result): array
    {
        $sum = Rational::zero();
        foreach ($result->heirs as $heir) {
            if ($heir->finalShare !== null) {
                $sum = $sum->add($heir->finalShare);
            }
        }
        if ($result->residueShare !== null) {
            $sum = $sum->add($result->residueShare);
        }

        return $sum->isOne() ? [] : ["shares do not sum to 1 (got {$sum->toDisplayString()})"];
    }

    /** @return string[] */
    private static function checkMoneyConservation(CalculationResult $result): array
    {
        if ($result->netEstateSen === null) {
            return [];
        }

        $complete = true;
        $totalSen = 0;

        foreach ($result->heirs as $heir) {
            if ($heir->amountSen !== null) {
                $totalSen += $heir->amountSen;
            } elseif ($heir->finalShare !== null && ! $heir->finalShare->isZero()) {
                $complete = false;
            }
        }

        if ($result->residueAmountSen !== null) {
            $totalSen += $result->residueAmountSen;
        } elseif ($result->residueShare !== null && ! $result->residueShare->isZero()) {
            $complete = false;
        }

        if ($complete && $totalSen !== $result->netEstateSen) {
            return ["distributed sen ({$totalSen}) does not equal net estate sen ({$result->netEstateSen})"];
        }

        return [];
    }
}
