<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\DeceasedGender;
use App\Faraid\Domain\FactsBuilder;
use App\Faraid\Domain\HeirInput;
use App\Faraid\Domain\HeirType;
use PHPUnit\Framework\TestCase;

class FactsBuilderTest extends TestCase
{
    public function test_qualifying_descendant_detected_from_son(): void
    {
        $facts = FactsBuilder::build(new CalculationInput(
            DeceasedGender::MALE,
            [new HeirInput(HeirType::SON, 1)],
        ));

        $this->assertTrue($facts->hasQualifyingDescendant());
    }

    public function test_no_qualifying_descendant_when_no_descendants_present(): void
    {
        $facts = FactsBuilder::build(new CalculationInput(
            DeceasedGender::MALE,
            [new HeirInput(HeirType::FULL_BROTHER, 1)],
        ));

        $this->assertFalse($facts->hasQualifyingDescendant());
    }

    /**
     * PRD §12.3 / FT-020: sibling presence for the mother's fraction must be
     * a raw count, independent of whether those siblings are later blocked
     * by a stronger heir (e.g. a son) elsewhere in the pipeline.
     */
    public function test_sibling_presence_for_mother_is_raw_and_unaffected_by_other_heirs(): void
    {
        $facts = FactsBuilder::build(new CalculationInput(
            DeceasedGender::MALE,
            [
                new HeirInput(HeirType::SON, 1),
                new HeirInput(HeirType::FULL_BROTHER, 2),
            ],
        ));

        $this->assertSame(2, $facts->siblingPresenceCountForMother());
    }

    public function test_sibling_presence_counts_across_all_six_sibling_types(): void
    {
        $facts = FactsBuilder::build(new CalculationInput(
            DeceasedGender::MALE,
            [
                new HeirInput(HeirType::FULL_BROTHER, 1),
                new HeirInput(HeirType::PATERNAL_BROTHER, 1),
                new HeirInput(HeirType::MATERNAL_BROTHER, 1),
                new HeirInput(HeirType::FULL_SISTER, 1),
                new HeirInput(HeirType::PATERNAL_SISTER, 1),
                new HeirInput(HeirType::MATERNAL_SISTER, 1),
            ],
        ));

        $this->assertSame(6, $facts->siblingPresenceCountForMother());
    }
}
