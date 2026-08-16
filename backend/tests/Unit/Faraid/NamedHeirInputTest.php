<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\AliveAtDeathStatus;
use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\HeirInput;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\ImpedimentDetermination;
use App\Faraid\Domain\ImpedimentType;
use App\Faraid\Domain\NamedHeirInput;
use App\Faraid\Domain\ReligionStatus;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * docs/adr.md ADR-060 — CalculationInput's named-person expansion layer
 * (#7): eligible named persons feed heirCounts exactly like clean aggregate
 * entries; disqualified ones are excluded by construction; input invariants
 * for alive-at-death and duplicate names (#9/#12).
 */
class NamedHeirInputTest extends TestCase
{
    public function test_eligible_named_persons_feed_heir_counts(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [
                new HeirInput(HeirType::SON, 1),
            ],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON),
                new NamedHeirInput(HeirType::DAUGHTER),
            ],
        );

        $this->assertSame(2, $input->countOf(HeirType::SON));
        $this->assertSame(1, $input->countOf(HeirType::DAUGHTER));
        $this->assertSame([], $input->validate());
    }

    public function test_default_facts_match_quick_mode_assumptions(): void
    {
        // A fully-defaulted named person (alive/Muslim/confirmed/no
        // impediment) is the same as one clean aggregate entry of the type.
        $named = new CalculationInput(
            DeceasedGender::MALE,
            [],
            null,
            [new NamedHeirInput(HeirType::WIFE)],
        );
        $quick = new CalculationInput(
            DeceasedGender::MALE,
            [new HeirInput(HeirType::WIFE, 1)],
        );

        $this->assertSame(1, $named->countOf(HeirType::WIFE));
        $this->assertSame($quick->heirCounts, $named->heirCounts);
    }

    public function test_non_muslim_named_person_is_excluded_from_heir_counts(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON, 'Ahmad', religionStatus: ReligionStatus::NON_MUSLIM),
            ],
        );

        $this->assertSame(0, $input->countOf(HeirType::SON));
        $this->assertCount(1, $input->namedHeirs);
    }

    public function test_named_person_with_confirmed_impediment_is_excluded(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(
                    HeirType::SON,
                    'Ahmad',
                    impedimentType: ImpedimentType::MURDER,
                    impedimentDetermination: ImpedimentDetermination::CONFIRMED_BY_AUTHORITY,
                ),
            ],
        );

        $this->assertSame(0, $input->countOf(HeirType::SON));
    }

    public function test_duplicate_name_same_type_is_invalid(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON, 'Ahmad'),
                new NamedHeirInput(HeirType::SON, 'Ahmad'),
            ],
        );

        $this->assertContains('NAMED_HEIR_DUPLICATE', $input->validate());
    }

    public function test_same_name_different_type_is_not_duplicate(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON, 'Ahmad'),
                new NamedHeirInput(HeirType::DAUGHTER, 'Ahmad'),
            ],
        );

        $this->assertNotContains('NAMED_HEIR_DUPLICATE', $input->validate());
    }

    public function test_unnamed_persons_same_type_are_distinct(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON),
                new NamedHeirInput(HeirType::SON),
            ],
        );

        $this->assertNotContains('NAMED_HEIR_DUPLICATE', $input->validate());
        $this->assertSame(2, $input->countOf(HeirType::SON));
    }

    public function test_person_dead_before_deceased_is_invalid(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON, 'Ahmad', aliveAtDeath: AliveAtDeathStatus::NO),
            ],
        );

        $this->assertContains('NAMED_HEIR_DEAD_BEFORE_DECEASED', $input->validate());
    }

    public function test_named_spouse_still_respects_deceased_gender_and_max_count(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [new NamedHeirInput(HeirType::HUSBAND)],
        );

        $this->assertContains('HUSBAND_INVALID_FOR_MALE_DECEASED', $input->validate());

        $twoHusbands = new CalculationInput(
            deceasedGender: DeceasedGender::FEMALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::HUSBAND),
                new NamedHeirInput(HeirType::HUSBAND),
            ],
        );

        $this->assertContains('HUSBAND_COUNT_EXCEEDS_MAX', $twoHusbands->validate());
    }

    public function test_impediment_type_without_determination_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new NamedHeirInput(HeirType::SON, 'Ahmad', impedimentType: ImpedimentType::MURDER, impedimentDetermination: null);
    }

    public function test_unnamed_persons_do_not_feed_duplicate_check(): void
    {
        $input = new CalculationInput(
            deceasedGender: DeceasedGender::MALE,
            heirs: [],
            namedHeirs: [
                new NamedHeirInput(HeirType::SON, null),
                new NamedHeirInput(HeirType::SON, null),
            ],
        );

        $this->assertSame([], $input->validate());
    }
}
