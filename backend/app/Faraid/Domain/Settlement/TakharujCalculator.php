<?php

namespace App\Faraid\Domain\Settlement;

use App\Faraid\Domain\MoneyAllocator;
use App\Faraid\Domain\Rational;
use InvalidArgumentException;

/**
 * docs/adr.md ADR-061 #17/#18/#19. Pure-PHP Takharuj settlement math, in the
 * same spirit as MoneyAllocator: no DB, no framework, exact Rational
 * arithmetic throughout, with a single MoneyAllocator pass at the end so the
 * conserved sen amounts are guaranteed exact.
 *
 * Model (see docs/research/takharuj-verification.md):
 * - Original faraid entitlement is the frozen snapshot (never recalculated —
 *   PRD §21.1).
 * - Each withdrawing heir releases a fraction f ∈ (0,1] of their share. The
 *   released pool is redistributed to the remaining heirs by the chosen
 *   method.
 * - Compensation source decides the conservation invariant:
 *   - EXTERNAL — estate ledger conserved: sum(final) === netEstateSen.
 *   - ESTATE — the released pool funds the compensation first, then only the
 *     remainder is redistributed: sum(final) === netEstateSen - compensation.
 *
 * The calculator throws InvalidArgumentException on an ill-formed input; the
 * controller turns those into 422s with BM messages.
 */
final class TakharujCalculator
{
    /**
     * @param  array<string, int>|null  $originalAmountSen  optional — the frozen
     *                                                      snapshot's per-heir sen amounts. When omitted,
     *                                                      derived via MoneyAllocator from the shares (used
     *                                                      by unit tests; the controller always passes the
     *                                                      snapshot's own amounts so the Original view is
     *                                                      byte-identical to what was locked).
     */
    public static function distribute(TakharujInput $input, int $netEstateSen, ?array $originalAmountSen = null): TakharujResult
    {
        $violations = $input->validate();
        if ($violations !== []) {
            throw new InvalidArgumentException('Takharuj input is invalid: '.implode('; ', $violations));
        }
        if ($netEstateSen < 0) {
            throw new InvalidArgumentException('Net estate cannot be negative.');
        }

        $shares = $input->shares;
        $keys = array_keys($shares);
        $withdrawals = $input->withdrawals;
        $totalCompensationSen = array_sum($input->compensationSen);

        if ($originalAmountSen === null) {
            $originalAmountSen = MoneyAllocator::allocate($shares, $netEstateSen);
        } else {
            // The caller's snapshot amounts must account for every key and
            // conserve the estate, exactly like the shares.
            $missing = array_diff($keys, array_keys($originalAmountSen));
            $extra = array_diff(array_keys($originalAmountSen), $keys);
            if ($missing !== [] || $extra !== []) {
                throw new InvalidArgumentException('Original amounts must cover exactly the same heirs as the shares.');
            }
            if (array_sum($originalAmountSen) !== $netEstateSen) {
                throw new InvalidArgumentException('Original amounts must sum to the net estate.');
            }
        }

        $estateShare = Rational::of($netEstateSen, 1);
        $compensationShare = $netEstateSen > 0
            ? Rational::of($totalCompensationSen, $netEstateSen)
            : Rational::zero();

        // Remaining heirs = the redistribution recipients: heirs who did NOT
        // withdraw at all. A partial withdrawer keeps their un-released
        // portion but is NOT a recipient of the released pool — the released
        // share goes to "waris-waris yang lain" (MAIS), never back to the
        // heir who released it (that would be circular).
        $remaining = array_values(array_filter($keys, fn (string $k) => ! isset($withdrawals[$k])));

        $keptShare = [];
        foreach ($keys as $key) {
            // Default fraction released = 0 for non-withdrawing heirs — a
            // non-withdrawer keeps their whole share.
            $fraction = $withdrawals[$key] ?? Rational::zero();
            // keep (1 - f) of the original share
            $keptShare[$key] = Rational::one()->subtract($fraction)->multiply($shares[$key]);
        }

        $releasedPoolShare = array_reduce(
            array_keys($withdrawals),
            fn (Rational $carry, string $key) => $carry->add($withdrawals[$key]->multiply($shares[$key])),
            Rational::zero()
        );

        // docs/adr.md ADR-061 #18b — estate-funded compensation comes out of
        // the released pool before redistribution, so the estate "shrinks".
        $redistributedPoolShare = $releasedPoolShare;
        if ($input->compensationSource === CompensationSource::ESTATE) {
            $redistributedPoolShare = $releasedPoolShare->subtract($compensationShare);
            if ($redistributedPoolShare->isNegative()) {
                throw new InvalidArgumentException(
                    'Compensation from the estate cannot exceed the total released share value.'
                );
            }
        }

        $ratios = self::redistributionRatios($input, $remaining, $shares);

        // Final share of the estate per heir:
        // - a redistribution recipient (non-withdrawer): kept + redistributed
        //   share of the released pool;
        // - a partial withdrawer: kept only (they are NOT a recipient — the
        //   released share goes to "waris-waris yang lain", MAIS);
        // - a fully-withdrawing heir: zero from the estate.
        $finalShare = [];
        foreach ($keys as $key) {
            $withdrawn = isset($withdrawals[$key]) && ! $withdrawals[$key]->isZero();
            $finalShare[$key] = $withdrawn
                ? $keptShare[$key]
                : $keptShare[$key]->add($redistributedPoolShare->multiply($ratios[$key]));
        }

        $totalFinal = array_reduce($finalShare, fn (Rational $c, Rational $s) => $c->add($s), Rational::zero());
        if (! $totalFinal->isPositive()) {
            throw new InvalidArgumentException('Settlement leaves nothing to distribute.');
        }

        // Normalize to sum-to-one for MoneyAllocator, then allocate the pool.
        $normalized = [];
        foreach ($finalShare as $key => $share) {
            $normalized[$key] = $share->divide($totalFinal);
        }

        $poolSen = $input->compensationSource === CompensationSource::ESTATE
            ? $netEstateSen - $totalCompensationSen
            : $netEstateSen;

        $finalAmountSen = MoneyAllocator::allocate($normalized, $poolSen);

        // Fully-withdrawn heirs have no entry from MoneyAllocator (they are
        // not in $remaining) — surface them explicitly as zero so the result
        // covers every heir key, matching the Original view's key set.
        foreach ($keys as $key) {
            $finalAmountSen[$key] ??= 0;
        }
        ksort($finalAmountSen);

        $adjustmentSen = [];
        foreach ($keys as $key) {
            $final = $finalAmountSen[$key] ?? 0;
            $adjustmentSen[$key] = $final - $originalAmountSen[$key];
        }

        $invariant = $input->compensationSource === CompensationSource::EXTERNAL
            ? 'sum(final) === net_estate_sen'
            : 'sum(final) === net_estate_sen - compensation';

        return new TakharujResult(
            netEstateSen: $netEstateSen,
            totalCompensationSen: $totalCompensationSen,
            compensationSource: $input->compensationSource,
            method: $input->method,
            originalAmountSen: $originalAmountSen,
            finalAmountSen: $finalAmountSen,
            adjustmentSen: $adjustmentSen,
            finalShare: $normalized,
            isConserved: true,
            invariantMessage: $invariant,
        );
    }

    /**
     * docs/adr.md ADR-061 #17 — deterministic redistribution ratios over the
     * remaining heirs, per the sanctioned method. Each ratio is a Rational
     * fraction of the released pool; the ratios sum to 1 over $remaining.
     *
     * @param  string[]  $remaining
     * @param  array<string, Rational>  $shares
     * @return array<string, Rational>
     */
    private static function redistributionRatios(TakharujInput $input, array $remaining, array $shares): array
    {
        $count = count($remaining);

        switch ($input->method) {
            case SettlementMethod::EQUAL_SPLIT:
                $ratio = Rational::of(1, $count);
                $ratios = [];
                foreach ($remaining as $key) {
                    $ratios[$key] = $ratio;
                }

                return $ratios;

            case SettlementMethod::PER_FARAID_RATIO:
            case SettlementMethod::PROPORTIONAL_RENORMALIZE:
                // Both redistribute the released pool proportional to the
                // remaining heirs' original faraid shares — "as if the
                // withdrawing heir never existed" (MAIS Form 2). The two
                // enum values keep distinct labels/sources but share this
                // exact math (research: Solusi Pusaka situation 1 vs 4).
                $denominator = array_reduce(
                    $remaining,
                    fn (Rational $c, string $key) => $c->add($shares[$key]),
                    Rational::zero()
                );
                $ratios = [];
                foreach ($remaining as $key) {
                    $ratios[$key] = $shares[$key]->divide($denominator);
                }

                return $ratios;

            case SettlementMethod::PER_CONTRIBUTION:
                $total = array_reduce(
                    $remaining,
                    fn (int $c, string $key) => $c + $input->contributions[$key],
                    0
                );
                $ratios = [];
                foreach ($remaining as $key) {
                    $ratios[$key] = Rational::of($input->contributions[$key], $total);
                }

                return $ratios;

            case SettlementMethod::DESIGNATED_RECIPIENT:
                // Designated fractions take first claim on the released pool;
                // any remainder (1 - sum(designated)) is renormalised across
                // all remaining heirs proportional to their shares.
                $designatedTotal = array_reduce(
                    array_values($input->designatedFractions),
                    fn (Rational $c, Rational $f) => $c->add($f),
                    Rational::zero()
                );
                $remainder = Rational::one()->subtract($designatedTotal);
                $denominator = array_reduce(
                    $remaining,
                    fn (Rational $c, string $key) => $c->add($shares[$key]),
                    Rational::zero()
                );
                $ratios = [];
                foreach ($remaining as $key) {
                    $designated = $input->designatedFractions[$key] ?? Rational::zero();
                    $renormalized = $remainder->multiply($shares[$key]->divide($denominator));
                    $ratios[$key] = $designated->add($renormalized);
                }

                return $ratios;
        }

        throw new InvalidArgumentException('Unknown settlement method.');
    }
}
