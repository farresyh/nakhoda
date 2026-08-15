<?php

namespace App\Faraid\Domain;

use App\Faraid\Domain\ResiduePolicy\ResiduePolicy;

final readonly class RuleProfile
{
    public function __construct(
        public string $key,
        public string $version,
        public ResiduePolicy $residuePolicy,
        public bool $akdariyyahEnabled = false,
    ) {}
}
