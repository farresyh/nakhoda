<?php

namespace App\Faraid\Domain\ResiduePolicy;

use App\Faraid\Domain\HeirResult;
use App\Faraid\Domain\Rational;

/**
 * PRD §19.3 — residue handling must be a profile strategy, not embedded in
 * the core fard/asabah engine. This is ADR-049 #7's "ResiduePolicy seam":
 * built now so a future second profile doesn't require an engine rewrite,
 * even though only one implementation (Selangor Baitulmal) exists yet.
 */
interface ResiduePolicy
{
    /**
     * @param  HeirResult[]  $finalHeirs  already-resolved fard/asabah heirs — unused by Selangor's policy, but present for future policies (e.g. radd) that redistribute residue among existing heirs instead of routing it externally
     */
    public function allocate(Rational $residue, array $finalHeirs): ResidueAllocation;
}
