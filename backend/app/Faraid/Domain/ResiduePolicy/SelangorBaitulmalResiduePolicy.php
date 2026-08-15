<?php

namespace App\Faraid\Domain\ResiduePolicy;

use App\Faraid\Domain\Rational;

/**
 * PRD §19 — MAIS Selangor profile: unclaimed residue routes to Baitulmal,
 * never auto-radd'ed back to existing fard heirs (PRD constraint #8).
 */
final class SelangorBaitulmalResiduePolicy implements ResiduePolicy
{
    public const RULE_ID = 'RESIDUE-SELANGOR-BAITULMAL-001';

    public function allocate(Rational $residue, array $finalHeirs): ResidueAllocation
    {
        return new ResidueAllocation(
            $residue->isZero() ? null : 'BAITULMAL',
            $residue,
        );
    }
}
