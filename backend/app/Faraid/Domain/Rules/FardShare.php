<?php

namespace App\Faraid\Domain\Rules;

use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Rational;

/**
 * Internal engine intermediate — a heir's fixed contribution to the fard
 * pool, plus whether they may additionally absorb leftover residue as
 * asabah (only ever true for FATHER in Gate 2's Main-heir-only scope).
 */
final readonly class FardShare
{
    public function __construct(
        public HeirType $heirType,
        public Rational $share,
        public string $ruleId,
        public bool $canTakeResidueAsAsabah = false,
    ) {}
}
