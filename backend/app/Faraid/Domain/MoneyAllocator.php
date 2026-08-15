<?php

namespace App\Faraid\Domain;

/**
 * docs/adr.md ADR-050 #3, PRD-faraid.md §25.2. Largest-remainder (Hamilton
 * apportionment) method — floor every share's exact sen amount, then hand
 * the leftover whole-sen units (lost to flooring) one at a time to whichever
 * shares have the largest fractional remainder, largest first. Guarantees
 * the sum of every returned amount is EXACTLY $netEstateSen, never off by
 * even one sen — this is the one property this class exists to provide,
 * since plain per-share floor division (1A's own FaraidController::
 * deriveAmountSen(), still used there for the no-estate-module fraction-only
 * display case) does not.
 *
 * Pure PHP, zero framework/DB dependency, same as every other class in
 * App\Faraid\Domain — unit-testable in isolation.
 */
final class MoneyAllocator
{
    /**
     * @param  array<int|string, Rational>  $shares  must sum to exactly Rational::one() — not re-verified here, that's Invariants::checkShareConservation()'s job upstream
     * @return array<int|string, int> same keys as $shares, values in sen, summing to exactly $netEstateSen
     */
    public static function allocate(array $shares, int $netEstateSen): array
    {
        $floors = [];
        $remainders = [];
        $sumFloors = 0;

        foreach ($shares as $key => $share) {
            $exactNumerator = $share->numerator * $netEstateSen;
            $floor = intdiv($exactNumerator, $share->denominator);
            $remainderNumerator = $exactNumerator - ($floor * $share->denominator);

            $floors[$key] = $floor;
            $remainders[$key] = new Rational($remainderNumerator, $share->denominator);
            $sumFloors += $floor;
        }

        $leftoverSen = $netEstateSen - $sumFloors;

        $keysByRemainderDesc = array_keys($shares);
        usort($keysByRemainderDesc, function ($a, $b) use ($remainders) {
            $cmp = $remainders[$b]->compare($remainders[$a]);

            return $cmp !== 0 ? $cmp : self::stableTieBreak($a, $b);
        });

        for ($i = 0; $i < $leftoverSen; $i++) {
            $floors[$keysByRemainderDesc[$i]]++;
        }

        return $floors;
    }

    /**
     * Deterministic tie-break for equal remainders — array key order (which
     * for the caller's real use is the engine's own stable heir order), not
     * arbitrary sort-algorithm behaviour.
     */
    private static function stableTieBreak(int|string $a, int|string $b): int
    {
        return $a <=> $b;
    }
}
