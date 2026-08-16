<?php

namespace App\Faraid\Domain\Settlement;

use App\Faraid\Domain\Rational;

/**
 * docs/adr.md ADR-061 #16/#18/#21.4. The full settlement math output, keyed
 * by the same heir keys as the input. Three views per PRD §21.4:
 *
 * - Original Faraid Entitlement (originalAmountSen)
 * - Settlement Adjustment (adjustmentSen — the delta per heir)
 * - Final Agreed Distribution (finalAmountSen)
 *
 * Conservation invariants (ADR-061 #18) hold by construction:
 * - EXTERNAL:  sum(finalAmountSen) === netEstateSen
 * - ESTATE:    sum(finalAmountSen) === netEstateSen - totalCompensationSen
 *
 * Pure PHP, zero framework/DB dependency — unit-testable in isolation.
 */
final readonly class TakharujResult
{
    /**
     * @param  array<string, int>  $originalAmountSen
     * @param  array<string, int>  $finalAmountSen
     * @param  array<string, int>  $adjustmentSen
     * @param  array<string, Rational>  $finalShare  heir key => the final share of the estate (for display/explainability)
     */
    public function __construct(
        public int $netEstateSen,
        public int $totalCompensationSen,
        public CompensationSource $compensationSource,
        public SettlementMethod $method,
        public array $originalAmountSen,
        public array $finalAmountSen,
        public array $adjustmentSen,
        public array $finalShare,
        public bool $isConserved,
        public string $invariantMessage,
    ) {}

    /**
     * ADR-061 #19 — "konservasi per-check". Re-verifies the conservation
     * invariant on the concrete sen amounts, not just the flag. Returns true
     * when every adjusted heir's amount was allocated (i.e. the sum of final
     * amounts matches the invariant exactly).
     */
    public function verifyConservation(): bool
    {
        $expected = $this->compensationSource === CompensationSource::EXTERNAL
            ? $this->netEstateSen
            : $this->netEstateSen - $this->totalCompensationSen;

        return array_sum($this->finalAmountSen) === $expected;
    }
}
