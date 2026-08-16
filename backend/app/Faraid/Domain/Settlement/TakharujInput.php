<?php

namespace App\Faraid\Domain\Settlement;

use App\Faraid\Domain\Rational;

/**
 * docs/adr.md ADR-061 #17/#18/#19. Pure-PHP value object capturing the
 * agent's Takharuj decisions for one settlement — no DB, no framework.
 * TakharujCalculator::distribute() turns this into a TakharujResult.
 *
 * Model (research-backed, see docs/research/takharuj-verification.md):
 * - Original faraid entitlement is computed first (never recalculated — PRD
 *   §21.1 "never recalculate history as if the withdrawing heir did not
 *   exist"); this input carries the original shares only.
 * - Withdrawing heir(s) release part or all of their share (fraction f ∈ (0,1]).
 * - The released share is redistributed to the remaining heirs by one of the
 *   five sanctioned methods (SettlementMethod).
 * - Compensation may come from outside the estate (EXTERNAL — estate ledger
 *   conserved) or from the estate itself (ESTATE — estate shrinks, all heirs
 *   must consent, enforced at the controller transition gate, ADR-061 #20).
 */
final readonly class TakharujInput
{
    /**
     * @param  array<string, Rational>  $shares  heir key => original share of the estate (must sum to 1)
     * @param  array<string, Rational>  $withdrawals  heir key => fraction of that heir's share released, in (0, 1]
     * @param  CompensationSource  $compensationSource  where the compensation comes from
     * @param  array<string, int>  $compensationSen  heir key => compensation amount in sen (only withdrawing heirs, >= 0)
     * @param  array<string, int>  $contributions  heir key => contribution amount in sen (only for PER_CONTRIBUTION)
     * @param  array<string, Rational>  $designatedFractions  heir key => fraction of the released pool (only for DESIGNATED_RECIPIENT; sum <= 1, remainder renormalised)
     */
    public function __construct(
        public array $shares,
        public array $withdrawals,
        public CompensationSource $compensationSource,
        public SettlementMethod $method,
        public array $compensationSen = [],
        public array $contributions = [],
        public array $designatedFractions = [],
    ) {}

    /**
     * @return string[] violation codes — empty means well-formed
     */
    public function validate(): array
    {
        $violations = [];

        if ($this->shares === []) {
            $violations[] = 'EMPTY_SHARES';
        }

        $total = array_reduce($this->shares, fn (Rational $c, Rational $s) => $c->add($s), Rational::zero());
        if (! $total->isOne()) {
            $violations[] = 'SHARES_NOT_CONSERVED';
        }

        if ($this->withdrawals === []) {
            $violations[] = 'EMPTY_WITHDRAWALS';
        }

        foreach ($this->withdrawals as $key => $fraction) {
            if (! isset($this->shares[$key])) {
                $violations[] = "UNKNOWN_WITHDRAWING_HEIR:{$key}";
            }
            if (! $fraction->isPositive() || $fraction->compare(Rational::one()) > 0) {
                $violations[] = "INVALID_WITHDRAWAL_FRACTION:{$key}";
            }
        }

        // At least one heir must remain a recipient (somebody who did not
        // fully withdraw). Full withdrawal is fraction === 1.
        $recipients = array_keys($this->shares);
        foreach ($this->withdrawals as $key => $fraction) {
            if ($fraction->isOne()) {
                $recipients = array_values(array_filter($recipients, fn ($k) => $k !== $key));
            }
        }
        if ($recipients === []) {
            $violations[] = 'NO_REMAINING_HEIRS';
        }

        foreach ($this->compensationSen as $key => $sen) {
            if (! isset($this->withdrawals[$key])) {
                $violations[] = "COMPENSATION_FOR_NON_WITHDRAWING_HEIR:{$key}";
            }
            if ($sen < 0) {
                $violations[] = "NEGATIVE_COMPENSATION:{$key}";
            }
        }

        if ($this->method === SettlementMethod::PER_CONTRIBUTION) {
            foreach ($recipients as $key) {
                if (! isset($this->contributions[$key]) || $this->contributions[$key] <= 0) {
                    $violations[] = "MISSING_CONTRIBUTION:{$key}";
                }
            }
        }

        if ($this->method === SettlementMethod::DESIGNATED_RECIPIENT) {
            if ($this->designatedFractions === []) {
                $violations[] = 'EMPTY_DESIGNATED_RECIPIENTS';
            }
            $totalDesignated = array_reduce(
                $this->designatedFractions,
                fn (Rational $c, Rational $f) => $c->add($f),
                Rational::zero()
            );
            foreach ($this->designatedFractions as $key => $fraction) {
                if (! isset($this->shares[$key]) || isset($this->withdrawals[$key]) && $this->withdrawals[$key]->isOne()) {
                    $violations[] = "UNKNOWN_DESIGNATED_RECIPIENT:{$key}";
                }
                if (! $fraction->isPositive()) {
                    $violations[] = "INVALID_DESIGNATED_FRACTION:{$key}";
                }
            }
            if ($totalDesignated->compare(Rational::one()) > 0) {
                $violations[] = 'DESIGNATED_FRACTIONS_EXCEED_ONE';
            }
        }

        return $violations;
    }
}
