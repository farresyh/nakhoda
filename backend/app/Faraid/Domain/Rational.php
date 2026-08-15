<?php

namespace App\Faraid\Domain;

use InvalidArgumentException;

/**
 * Exact rational arithmetic — the only authoritative representation for
 * faraid shares (PRD §25.1, principle P-02). Never use float here.
 *
 * Backed by plain int (64-bit), not bigint — faraid asal masalah/denominators
 * stay small (max observed in the PRD's golden tests is 27) so this is safe
 * for share arithmetic. Money conversion (PRD §25.2) is a separate later
 * concern, not handled by this type.
 */
final class Rational
{
    public readonly int $numerator;

    public readonly int $denominator;

    public function __construct(int $numerator, int $denominator)
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Rational denominator cannot be zero.');
        }

        if ($denominator < 0) {
            $numerator = -$numerator;
            $denominator = -$denominator;
        }

        $divisor = self::gcd(abs($numerator), $denominator);

        $this->numerator = intdiv($numerator, $divisor);
        $this->denominator = intdiv($denominator, $divisor);
    }

    public static function of(int $numerator, int $denominator): self
    {
        return new self($numerator, $denominator);
    }

    public static function zero(): self
    {
        return new self(0, 1);
    }

    public static function one(): self
    {
        return new self(1, 1);
    }

    public function add(self $other): self
    {
        return new self(
            $this->numerator * $other->denominator + $other->numerator * $this->denominator,
            $this->denominator * $other->denominator,
        );
    }

    public function subtract(self $other): self
    {
        return new self(
            $this->numerator * $other->denominator - $other->numerator * $this->denominator,
            $this->denominator * $other->denominator,
        );
    }

    public function multiply(self $other): self
    {
        return new self(
            $this->numerator * $other->numerator,
            $this->denominator * $other->denominator,
        );
    }

    public function divide(self $other): self
    {
        if ($other->numerator === 0) {
            throw new InvalidArgumentException('Cannot divide by a zero Rational.');
        }

        return new self(
            $this->numerator * $other->denominator,
            $this->denominator * $other->numerator,
        );
    }

    public function compare(self $other): int
    {
        return ($this->numerator * $other->denominator) <=> ($other->numerator * $this->denominator);
    }

    public function equals(self $other): bool
    {
        return $this->compare($other) === 0;
    }

    public function min(self $other): self
    {
        return $this->compare($other) <= 0 ? $this : $other;
    }

    public function max(self $other): self
    {
        return $this->compare($other) >= 0 ? $this : $other;
    }

    public function isZero(): bool
    {
        return $this->numerator === 0;
    }

    public function isOne(): bool
    {
        return $this->numerator === $this->denominator;
    }

    public function isPositive(): bool
    {
        return $this->numerator > 0;
    }

    public function isNegative(): bool
    {
        return $this->numerator < 0;
    }

    public function toDisplayString(): string
    {
        return $this->denominator === 1
            ? (string) $this->numerator
            : "{$this->numerator}/{$this->denominator}";
    }

    private static function gcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
    }
}
