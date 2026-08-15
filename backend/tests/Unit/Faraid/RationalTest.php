<?php

namespace Tests\Unit\Faraid;

use App\Faraid\Domain\Rational;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RationalTest extends TestCase
{
    public function test_normalizes_to_lowest_terms(): void
    {
        $r = new Rational(4, 8);

        $this->assertSame(1, $r->numerator);
        $this->assertSame(2, $r->denominator);
    }

    public function test_negative_denominator_normalizes_sign_to_numerator(): void
    {
        $r = new Rational(1, -2);

        $this->assertSame(-1, $r->numerator);
        $this->assertSame(2, $r->denominator);
    }

    public function test_zero_denominator_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Rational(1, 0);
    }

    public function test_add(): void
    {
        $result = Rational::of(1, 2)->add(Rational::of(1, 3));

        $this->assertTrue($result->equals(Rational::of(5, 6)));
    }

    public function test_subtract(): void
    {
        $result = Rational::of(1, 1)->subtract(Rational::of(7, 8));

        $this->assertTrue($result->equals(Rational::of(1, 8)));
    }

    public function test_multiply(): void
    {
        $result = Rational::of(2, 3)->multiply(Rational::of(3, 4));

        $this->assertTrue($result->equals(Rational::of(1, 2)));
    }

    public function test_divide(): void
    {
        $result = Rational::of(1, 2)->divide(Rational::of(1, 4));

        $this->assertTrue($result->equals(Rational::of(2, 1)));
    }

    public function test_divide_by_zero_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Rational::of(1, 2)->divide(Rational::zero());
    }

    public function test_compare(): void
    {
        $this->assertLessThan(0, Rational::of(1, 3)->compare(Rational::of(1, 2)));
        $this->assertGreaterThan(0, Rational::of(2, 3)->compare(Rational::of(1, 2)));
        $this->assertSame(0, Rational::of(2, 4)->compare(Rational::of(1, 2)));
    }

    public function test_min_max(): void
    {
        $a = Rational::of(1, 3);
        $b = Rational::of(1, 2);

        $this->assertTrue($a->min($b)->equals($a));
        $this->assertTrue($a->max($b)->equals($b));
    }

    public function test_is_zero_one_positive_negative(): void
    {
        $this->assertTrue(Rational::zero()->isZero());
        $this->assertTrue(Rational::one()->isOne());
        $this->assertTrue(Rational::of(1, 2)->isPositive());
        $this->assertTrue(Rational::of(-1, 2)->isNegative());
    }

    /**
     * FT-007: 2 daughters (2/3) + husband (1/4) + father (1/6) + mother (1/6)
     * over asal masalah 12 sums to 5/4 — the trigger for 'Aul.
     */
    public function test_aul_trigger_sum_exceeds_one(): void
    {
        $sum = Rational::of(2, 3)
            ->add(Rational::of(1, 4))
            ->add(Rational::of(1, 6))
            ->add(Rational::of(1, 6));

        $this->assertTrue($sum->equals(Rational::of(5, 4)));
        $this->assertTrue($sum->compare(Rational::one()) > 0);
    }

    public function test_to_display_string(): void
    {
        $this->assertSame('1/2', Rational::of(1, 2)->toDisplayString());
        $this->assertSame('3', Rational::of(6, 2)->toDisplayString());
    }
}
