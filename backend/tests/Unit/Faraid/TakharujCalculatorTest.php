<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\Rational;
use App\Faraid\Domain\Settlement\CompensationSource;
use App\Faraid\Domain\Settlement\SettlementMethod;
use App\Faraid\Domain\Settlement\TakharujCalculator;
use App\Faraid\Domain\Settlement\TakharujInput;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * docs/adr.md ADR-061 #17/#18/#19. Pure settlement math, no DB. Worked
 * examples cross-checked against docs/research/takharuj-verification.md
 * (Solusi Pusaka's four worked situations + MAIS/JMNS consent rules) and the
 * ADR's two conservation invariants.
 */
class TakharujCalculatorTest extends TestCase
{
    /**
     * Solusi Pusaka situation 1-equivalent: withdrawing heir's share released,
     * remaining heirs split per faraid ratio, estate ledger conserved (EXTERNAL).
     */
    public function test_full_withdrawal_equal_split_external_conserves_estate(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::EQUAL_SPLIT,
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // Released 40 (B's whole share) split equally: A +20, C +20.
        $this->assertSame(80, $result->finalAmountSen['A']);
        $this->assertSame(0, $result->finalAmountSen['B']);
        $this->assertSame(40, $result->finalAmountSen['C']);
        $this->assertSame(120, array_sum($result->finalAmountSen));
        $this->assertTrue($result->isConserved);
        $this->assertTrue($result->verifyConservation());
    }

    /**
     * docs/adr.md ADR-061 #17b — per-faraid-ratio redistribution of the
     * released share (Solusi Pusaka situation 4, 2:1 ta'sib flavour).
     */
    public function test_full_withdrawal_per_faraid_ratio_redistributes_proportionally(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::PER_FARAID_RATIO,
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // Released 40 split ∝ A:C = 1/2 : 1/6 = 3:1 → A +30, C +10.
        $this->assertSame(90, $result->finalAmountSen['A']);
        $this->assertSame(0, $result->finalAmountSen['B']);
        $this->assertSame(30, $result->finalAmountSen['C']);
        $this->assertSame(120, array_sum($result->finalAmountSen));
    }

    public function test_proportional_renormalize_math_equals_per_faraid_ratio(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::PROPORTIONAL_RENORMALIZE,
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        $this->assertSame(90, $result->finalAmountSen['A']);
        $this->assertSame(30, $result->finalAmountSen['C']);
    }

    public function test_designated_recipient_with_remainder_renormalised(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::DESIGNATED_RECIPIENT,
            designatedFractions: ['A' => Rational::of(1, 2)],
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // A designated 1/2 of released 40 = +20; remainder 20 renormalised
        // ∝ A:C = 3:1 → A +15, C +5. Final A = 60+20+15 = 95, C = 20+5 = 25.
        $this->assertSame(95, $result->finalAmountSen['A']);
        $this->assertSame(0, $result->finalAmountSen['B']);
        $this->assertSame(25, $result->finalAmountSen['C']);
        $this->assertSame(120, array_sum($result->finalAmountSen));
    }

    public function test_per_contribution_redistributes_by_contribution_amounts(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::PER_CONTRIBUTION,
            contributions: ['A' => 90, 'C' => 30],
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // Released 40 split ∝ contributions 3:1 → A +30, C +10.
        $this->assertSame(90, $result->finalAmountSen['A']);
        $this->assertSame(30, $result->finalAmountSen['C']);
    }

    /**
     * docs/adr.md ADR-061 #18b + MAIS point 6's economics — estate-funded
     * compensation shrinks the estate: sum(final) === net_estate − compensation.
     */
    public function test_estate_funded_compensation_shrinks_estate(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::ESTATE,
            method: SettlementMethod::EQUAL_SPLIT,
            compensationSen: ['B' => 30],
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // Compensation 30 comes out of the released 40; remaining 10 split
        // equally: A +5, C +5. Final A=65, C=25, sum=90 = 120 − 30.
        $this->assertSame(65, $result->finalAmountSen['A']);
        $this->assertSame(0, $result->finalAmountSen['B']);
        $this->assertSame(25, $result->finalAmountSen['C']);
        $this->assertSame(90, array_sum($result->finalAmountSen));
        $this->assertTrue($result->isConserved);
        $this->assertTrue($result->verifyConservation());
    }

    public function test_external_compensation_keeps_estate_ledger_unchanged(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::EQUAL_SPLIT,
            compensationSen: ['B' => 30],
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // External compensation doesn't touch the estate ledger — sum stays 120.
        $this->assertSame(80, $result->finalAmountSen['A']);
        $this->assertSame(40, $result->finalAmountSen['C']);
        $this->assertSame(120, array_sum($result->finalAmountSen));
        $this->assertSame(30, $result->totalCompensationSen);
    }

    /**
     * docs/adr.md ADR-061 #19 — partial withdrawal (MAIS "sebahagian atau
     * kesemuanya"). The releasing heir keeps the un-released portion but is
     * NOT a recipient of the released pool ("waris-waris yang lain", MAIS).
     */
    public function test_partial_withdrawal_releases_fraction_and_keeps_remainder(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::of(1, 2)],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::PER_FARAID_RATIO,
        );

        $result = TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);

        // B releases 20 (half of 40), keeps 20. Released 20 split ∝
        // A:C = 1/2 : 1/6 = 3:1 → A +15, C +5. B is not a recipient.
        $this->assertSame(75, $result->finalAmountSen['A']);
        $this->assertSame(20, $result->finalAmountSen['B']);
        $this->assertSame(25, $result->finalAmountSen['C']);
        $this->assertSame(120, array_sum($result->finalAmountSen));
        $this->assertTrue($result->isConserved);
    }

    public function test_estate_compensation_exceeding_released_pool_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::ESTATE,
            method: SettlementMethod::EQUAL_SPLIT,
            compensationSen: ['B' => 50], // released pool is only 40
        );

        TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);
    }

    public function test_full_withdrawal_without_remaining_heirs_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 2)],
            withdrawals: ['A' => Rational::one(), 'B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::EQUAL_SPLIT,
        );

        TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 60]);
    }

    public function test_missing_contribution_for_per_contribution_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::PER_CONTRIBUTION,
            contributions: ['A' => 90], // C missing
        );

        TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 40, 'C' => 20]);
    }

    public function test_invalid_withdrawal_fraction_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 2)],
            withdrawals: ['B' => Rational::of(3, 2)], // > 1
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::EQUAL_SPLIT,
        );

        TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 60]);
    }

    public function test_original_amounts_mismatch_estate_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 2)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::EQUAL_SPLIT,
        );

        TakharujCalculator::distribute($input, 120, ['A' => 60, 'B' => 50]); // sums to 110 ≠ 120
    }

    public function test_original_amounts_omitted_are_derived_via_money_allocator(): void
    {
        $input = new TakharujInput(
            shares: ['A' => Rational::of(1, 2), 'B' => Rational::of(1, 3), 'C' => Rational::of(1, 6)],
            withdrawals: ['B' => Rational::one()],
            compensationSource: CompensationSource::EXTERNAL,
            method: SettlementMethod::EQUAL_SPLIT,
        );

        $result = TakharujCalculator::distribute($input, 120);

        $this->assertSame(60, $result->originalAmountSen['A']);
        $this->assertSame(40, $result->originalAmountSen['B']);
        $this->assertSame(20, $result->originalAmountSen['C']);
        $this->assertSame(120, array_sum($result->finalAmountSen));
    }
}
