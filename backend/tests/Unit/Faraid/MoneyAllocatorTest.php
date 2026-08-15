<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\MoneyAllocator;
use App\Faraid\Domain\Rational;
use PHPUnit\Framework\TestCase;

class MoneyAllocatorTest extends TestCase
{
    public function test_exact_division_needs_no_remainder_allocation(): void
    {
        // FT-001 shares (wife 1/8, son 7/12, daughter 7/24) against RM600.00 —
        // every share divides the estate exactly, no leftover sen.
        $result = MoneyAllocator::allocate([
            'wife' => Rational::of(1, 8),
            'son' => Rational::of(7, 12),
            'daughter' => Rational::of(7, 24),
        ], 60_000);

        $this->assertSame(7_500, $result['wife']);
        $this->assertSame(35_000, $result['son']);
        $this->assertSame(17_500, $result['daughter']);
        $this->assertSame(60_000, array_sum($result));
    }

    public function test_three_way_equal_split_distributes_the_leftover_sen(): void
    {
        // 100 sen / 3 = 33.33... each — floor gives 33+33+33=99, one sen
        // leftover goes to the first key (all remainders tie at exactly 1/3).
        $result = MoneyAllocator::allocate([
            0 => Rational::of(1, 3),
            1 => Rational::of(1, 3),
            2 => Rational::of(1, 3),
        ], 100);

        $this->assertSame(34, $result[0]);
        $this->assertSame(33, $result[1]);
        $this->assertSame(33, $result[2]);
        $this->assertSame(100, array_sum($result));
    }

    public function test_largest_remainder_wins_over_smaller_remainder(): void
    {
        // 7/8 vs 1/8 of 99 sen: 7/8*99=86.625 (floor 86, remainder 5/8),
        // 1/8*99=12.375 (floor 12, remainder 3/8). Leftover=1 sen, goes to
        // the larger remainder (5/8 > 3/8) — heir A, not heir B.
        $result = MoneyAllocator::allocate([
            'a' => Rational::of(7, 8),
            'b' => Rational::of(1, 8),
        ], 99);

        $this->assertSame(87, $result['a']);
        $this->assertSame(12, $result['b']);
        $this->assertSame(99, array_sum($result));
    }

    public function test_single_full_share_gets_the_entire_estate(): void
    {
        $result = MoneyAllocator::allocate(['only' => Rational::one()], 123_456);

        $this->assertSame(123_456, $result['only']);
    }

    public function test_zero_net_estate_allocates_nothing(): void
    {
        $result = MoneyAllocator::allocate([
            'a' => Rational::of(1, 2),
            'b' => Rational::of(1, 2),
        ], 0);

        $this->assertSame(0, $result['a']);
        $this->assertSame(0, $result['b']);
    }

    public function test_a_zero_share_never_wins_leftover_sen_over_a_positive_remainder(): void
    {
        // 'zero' has no share at all; 'a'/'b' split the estate 1/2 each
        // against an odd sen amount so there IS a leftover to distribute —
        // it must never land on the zero-share key.
        $result = MoneyAllocator::allocate([
            'zero' => Rational::zero(),
            'a' => Rational::of(1, 2),
            'b' => Rational::of(1, 2),
        ], 101);

        $this->assertSame(0, $result['zero']);
        $this->assertSame(101, $result['a'] + $result['b']);
    }

    /**
     * Conservation property, exercised across many odd/awkward denominators
     * and estate sizes — the one guarantee this class exists to provide.
     */
    public function test_conservation_holds_across_many_denominators_and_estate_sizes(): void
    {
        $shareSets = [
            [Rational::of(9, 27), Rational::of(6, 27), Rational::of(8, 27), Rational::of(4, 27)], // Akdariyyah
            [Rational::of(1, 7), Rational::of(2, 7), Rational::of(4, 7)],
            [Rational::of(1, 24), Rational::of(23, 24)],
            [Rational::of(1, 5), Rational::of(1, 5), Rational::of(1, 5), Rational::of(1, 5), Rational::of(1, 5)],
        ];
        $estateSizes = [1, 7, 100, 6_000_000, 1_234_567, 99];

        foreach ($shareSets as $shares) {
            foreach ($estateSizes as $netEstateSen) {
                $result = MoneyAllocator::allocate($shares, $netEstateSen);
                $this->assertSame(
                    $netEstateSen,
                    array_sum($result),
                    "Conservation failed for netEstateSen={$netEstateSen}"
                );
                foreach ($result as $amount) {
                    $this->assertGreaterThanOrEqual(0, $amount);
                }
            }
        }
    }
}
