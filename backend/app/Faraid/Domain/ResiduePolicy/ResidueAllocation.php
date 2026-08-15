<?php

namespace App\Faraid\Domain\ResiduePolicy;

use App\Faraid\Domain\Rational;

final readonly class ResidueAllocation
{
    public function __construct(
        public ?string $recipient,
        public Rational $share,
    ) {}
}
