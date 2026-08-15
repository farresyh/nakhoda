<?php

namespace App\Faraid\Domain;

use InvalidArgumentException;

final readonly class HeirInput
{
    public function __construct(
        public HeirType $type,
        public int $count,
    ) {
        if ($count < 0) {
            throw new InvalidArgumentException("Heir count for {$type->value} cannot be negative.");
        }
    }
}
