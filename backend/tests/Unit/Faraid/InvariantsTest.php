<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\CalculationResult;
use App\Faraid\Domain\CalculationStatus;
use App\Faraid\Domain\HeirResult;
use App\Faraid\Domain\HeirStatus;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Invariants;
use App\Faraid\Domain\Rational;
use App\Faraid\Domain\ShareMethod;
use PHPUnit\Framework\TestCase;

class InvariantsTest extends TestCase
{
    /**
     * FT-001: wife 1/8, son+daughter share the 7/8 residue 2:1.
     */
    public function test_valid_result_passes(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            heirs: [
                new HeirResult(HeirType::WIFE, HeirStatus::ELIGIBLE, ShareMethod::FARD, Rational::of(1, 8), Rational::of(1, 8)),
                new HeirResult(HeirType::SON, HeirStatus::ELIGIBLE, ShareMethod::ASABAH_BI_AL_NAFSI, null, Rational::of(7, 12)),
                new HeirResult(HeirType::DAUGHTER, HeirStatus::ELIGIBLE, ShareMethod::ASABAH_BI_AL_GHAIRI, null, Rational::of(7, 24)),
            ],
        );

        $this->assertSame([], Invariants::check($result));
    }

    public function test_shares_not_summing_to_one_is_flagged(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            heirs: [
                new HeirResult(HeirType::WIFE, HeirStatus::ELIGIBLE, ShareMethod::FARD, Rational::of(1, 8), Rational::of(1, 8)),
                new HeirResult(HeirType::SON, HeirStatus::ELIGIBLE, ShareMethod::ASABAH_BI_AL_NAFSI, null, Rational::of(1, 2)),
            ],
        );

        $violations = Invariants::check($result);
        $this->assertNotEmpty($violations);
        $this->assertStringContainsString('do not sum to 1', $violations[0]);
    }

    public function test_negative_share_is_flagged(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            heirs: [
                new HeirResult(HeirType::WIFE, HeirStatus::ELIGIBLE, ShareMethod::FARD, Rational::of(1, 8), Rational::of(-1, 8)),
            ],
        );

        $violations = Invariants::check($result);
        $this->assertNotEmpty($violations);
        $this->assertStringContainsString('negative', $violations[0]);
    }

    public function test_blocked_heir_with_nonzero_share_is_flagged(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            blockedHeirs: [
                new HeirResult(HeirType::FULL_BROTHER, HeirStatus::BLOCKED, null, null, Rational::of(1, 2), HeirType::SON),
            ],
        );

        $violations = Invariants::check($result);
        $this->assertNotEmpty($violations);
        $this->assertStringContainsString('expected zero', $violations[0]);
    }

    /**
     * FT-004: daughter-only under the Selangor profile, residue to Baitulmal.
     */
    public function test_residue_share_counts_toward_conservation(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            heirs: [
                new HeirResult(HeirType::DAUGHTER, HeirStatus::ELIGIBLE, ShareMethod::FARD, Rational::of(1, 2), Rational::of(1, 2)),
            ],
            residueRecipient: 'BAITULMAL',
            residueShare: Rational::of(1, 2),
        );

        $this->assertSame([], Invariants::check($result));
    }

    public function test_money_conservation_mismatch_is_flagged_when_amounts_present(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            heirs: [
                new HeirResult(HeirType::DAUGHTER, HeirStatus::ELIGIBLE, ShareMethod::FARD, Rational::of(1, 2), Rational::of(1, 2), amountSen: 250000),
            ],
            residueRecipient: 'BAITULMAL',
            residueShare: Rational::of(1, 2),
            residueAmountSen: 250001,
            netEstateSen: 500000,
        );

        $violations = Invariants::check($result);
        $this->assertNotEmpty($violations);
        $this->assertStringContainsString('does not equal net estate sen', implode(' ', $violations));
    }

    public function test_money_conservation_skipped_when_amounts_incomplete(): void
    {
        $result = new CalculationResult(
            status: CalculationStatus::CALCULATED,
            profile: 'MY_SELANGOR_MAIS_SYAFII_V1',
            profileVersion: '1.0.0',
            heirs: [
                new HeirResult(HeirType::DAUGHTER, HeirStatus::ELIGIBLE, ShareMethod::FARD, Rational::of(1, 2), Rational::of(1, 2)),
            ],
            residueRecipient: 'BAITULMAL',
            residueShare: Rational::of(1, 2),
            netEstateSen: 500000,
        );

        $this->assertSame([], Invariants::check($result));
    }
}
