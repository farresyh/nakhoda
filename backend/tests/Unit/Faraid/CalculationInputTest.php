<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\HeirInput;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\ImpedimentDetermination;
use App\Faraid\Domain\ImpedimentType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class CalculationInputTest extends TestCase
{
    public function test_valid_input_has_no_violations(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [
                new HeirInput(HeirType::WIFE, 1),
                new HeirInput(HeirType::SON, 1),
                new HeirInput(HeirType::DAUGHTER, 1),
            ],
        );

        $this->assertSame([], $input->validate());
        $this->assertSame(1, $input->countOf(HeirType::WIFE));
    }

    public function test_husband_for_male_deceased_is_invalid(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [new HeirInput(HeirType::HUSBAND, 1)],
        );

        $this->assertContains('HUSBAND_INVALID_FOR_MALE_DECEASED', $input->validate());
    }

    public function test_wife_for_female_deceased_is_invalid(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::FEMALE,
            heirs: [new HeirInput(HeirType::WIFE, 1)],
        );

        $this->assertContains('WIFE_INVALID_FOR_FEMALE_DECEASED', $input->validate());
    }

    public function test_husband_count_above_one_is_invalid(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::FEMALE,
            heirs: [new HeirInput(HeirType::HUSBAND, 2)],
        );

        $this->assertContains('HUSBAND_COUNT_EXCEEDS_MAX', $input->validate());
    }

    public function test_negative_heir_count_throws_at_construction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new HeirInput(HeirType::SON, -1);
    }

    public function test_duplicate_heir_entries_of_same_type_are_summed(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [
                new HeirInput(HeirType::SON, 1),
                new HeirInput(HeirType::SON, 2),
            ],
        );

        $this->assertSame(3, $input->countOf(HeirType::SON));
    }

    public function test_negative_net_estate_is_invalid(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            netEstateSen: -1,
        );

        $this->assertContains('NEGATIVE_NET_ESTATE', $input->validate());
    }

    public function test_impediment_type_without_determination_throws_at_construction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new HeirInput(HeirType::SON, 1, ImpedimentType::MURDER, null);
    }

    public function test_impediment_determination_without_type_throws_at_construction(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new HeirInput(HeirType::SON, 1, null, ImpedimentDetermination::DISPUTED);
    }

    /**
     * PRD §13 — a declared-impediment entry must not silently inflate the
     * normal heirCounts the rest of the engine reasons about (FT-021).
     */
    public function test_impediment_declared_entry_is_excluded_from_heir_counts(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [
                new HeirInput(HeirType::SON, 1, ImpedimentType::DIFFERENT_RELIGION, ImpedimentDetermination::CONFIRMED_BY_AUTHORITY),
                new HeirInput(HeirType::SON, 1),
            ],
        );

        $this->assertSame(1, $input->countOf(HeirType::SON));
        $this->assertCount(2, $input->heirs);
    }
}
