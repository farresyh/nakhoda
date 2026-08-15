<?php

namespace App\Faraid\Domain\Rules;

use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Rational;

/**
 * Residue allocation for the agnatic-pair pattern (son+daughter,
 * full-brother+full-sister, paternal-brother+paternal-sister — always 2:1,
 * or the male alone taking 100%). Full priority across remote agnates
 * (uncles, nephews) and the grandfather-vs-sibling muqasamah comparison
 * stay out of scope — Gate 3 covers only the direct child/sibling tiers.
 */
final class AsabahResolver
{
    public const RULE_SON_ALONE = 'ASABAH-NAFSI-SON-001';

    public const RULE_SON_DAUGHTER = 'ASABAH-BILGHAIRI-SON-DAUGHTER-001';

    /**
     * ADR-055 slice 1, PRD §12.7 research scenarios 5-6 (Tier A) — same
     * asabah bi al-nafsi/bi al-ghairi mechanic as SON+DAUGHTER, one
     * generation down. allocateAgnaticPair() below is already generic
     * enough to serve both pairs without changes.
     */
    public const RULE_SONS_SON_ALONE = 'ASABAH-NAFSI-SONSSON-001';

    public const RULE_SONS_SON_DAUGHTER = 'ASABAH-BILGHAIRI-SONSSON-SONSDAUGHTER-001';

    public const RULE_FULL_BROTHER_ALONE = 'ASABAH-NAFSI-FULLBROTHER-001';

    public const RULE_FULL_SIBLING_PAIR = 'ASABAH-BILGHAIRI-FULL-SIBLING-001';

    public const RULE_PATERNAL_BROTHER_ALONE = 'ASABAH-NAFSI-PATERNALBROTHER-001';

    public const RULE_PATERNAL_SIBLING_PAIR = 'ASABAH-BILGHAIRI-PATERNAL-SIBLING-001';

    public const RULE_FULL_SISTER_MA_AL_GHAIRI = 'ASABAH-MAALGHAIRI-FULLSISTER-001';

    public const RULE_PATERNAL_SISTER_MA_AL_GHAIRI = 'ASABAH-MAALGHAIRI-PATERNALSISTER-001';

    /**
     * @return array<string, Rational> HeirType::value => residue portion; empty when the male count is zero
     */
    public static function allocateAgnaticPair(HeirType $maleType, int $maleCount, HeirType $femaleType, int $femaleCount, Rational $residue): array
    {
        if ($maleCount === 0) {
            return [];
        }

        if ($femaleCount === 0) {
            return [$maleType->value => $residue];
        }

        $totalWeight = $maleCount * 2 + $femaleCount;

        return [
            $maleType->value => $residue->multiply(Rational::of($maleCount * 2, $totalWeight)),
            $femaleType->value => $residue->multiply(Rational::of($femaleCount, $totalWeight)),
        ];
    }
}
