<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\HeirGroup;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Sex;
use PHPUnit\Framework\TestCase;

class HeirTypeTest extends TestCase
{
    public function test_every_case_has_a_group_and_sex(): void
    {
        foreach (HeirType::cases() as $type) {
            $this->assertInstanceOf(HeirGroup::class, $type->group());
            $this->assertInstanceOf(Sex::class, $type->sex());
        }
    }

    public function test_main_group_matches_prd_section_8_1(): void
    {
        $main = array_values(array_map(
            fn (HeirType $t) => $t->value,
            array_filter(HeirType::cases(), fn (HeirType $t) => $t->group() === HeirGroup::MAIN),
        ));

        $this->assertSame(['HUSBAND', 'WIFE', 'FATHER', 'MOTHER', 'SON', 'DAUGHTER'], $main);
    }

    public function test_single_selection_max_counts(): void
    {
        foreach ([
            HeirType::HUSBAND,
            HeirType::FATHER,
            HeirType::MOTHER,
            HeirType::PATERNAL_GRANDFATHER,
            HeirType::PATERNAL_GRANDMOTHER,
            HeirType::MATERNAL_GRANDMOTHER,
        ] as $type) {
            $this->assertSame(1, $type->maxCount(), "{$type->value} should be single-selection");
        }
    }

    public function test_wife_and_counters_are_unbounded(): void
    {
        $this->assertNull(HeirType::WIFE->maxCount());
        $this->assertNull(HeirType::SON->maxCount());
        $this->assertNull(HeirType::FULL_BROTHER->maxCount());
    }

    public function test_son_and_daughter_sexes(): void
    {
        $this->assertSame(Sex::MALE, HeirType::SON->sex());
        $this->assertSame(Sex::FEMALE, HeirType::DAUGHTER->sex());
    }
}
