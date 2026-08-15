<?php

namespace App\Faraid\Domain\Rules;

use App\Faraid\Domain\Facts;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Rational;

/**
 * PRD §12 fixed-share rules for heirs that can contribute a fixed amount to
 * the fard pool. SON and (unblocked) FULL_BROTHER/PATERNAL_BROTHER are
 * never returned here — they're always asabah (AsabahResolver). A sister
 * type is only returned here when she's genuinely a fard heir: no same-tier
 * brother present (else ASABAH_BI_AL_GHAIRI) and not ma-al-ghairi-eligible
 * (else ASABAH_MA_AL_GHAIRI) — both decided by the engine, since they
 * depend on residue, not a fixed amount.
 *
 * Blocking (hijab hirman) is re-derived here from Facts independently of
 * HijabResolver — both read the same Facts fields, so they can't disagree,
 * and it keeps each resolver a self-contained pure function (Gate 1/2
 * pattern).
 */
final class FardResolver
{
    public const RULE_HUSBAND_NORMAL = 'FARD-HUSBAND-NORMAL-001';

    public const RULE_HUSBAND_CHILD = 'FARD-HUSBAND-CHILD-001';

    public const RULE_WIFE_NORMAL = 'FARD-WIFE-NORMAL-001';

    public const RULE_WIFE_CHILD = 'FARD-WIFE-CHILD-001';

    public const RULE_MOTHER_NORMAL = 'FARD-MOTHER-NORMAL-001';

    public const RULE_MOTHER_REDUCED = 'FARD-MOTHER-REDUCED-001';

    public const RULE_FATHER_ASABAH = 'FARD-FATHER-ASABAH-001';

    public const RULE_FATHER_MALE_DESCENDANT = 'FARD-FATHER-MALE-DESCENDANT-001';

    public const RULE_FATHER_FEMALE_DESCENDANT = 'FARD-FATHER-FEMALE-DESCENDANT-001';

    public const RULE_GRANDFATHER_ASABAH = 'FARD-GRANDFATHER-ASABAH-001';

    public const RULE_GRANDFATHER_MALE_DESCENDANT = 'FARD-GRANDFATHER-MALE-DESCENDANT-001';

    public const RULE_GRANDFATHER_FEMALE_DESCENDANT = 'FARD-GRANDFATHER-FEMALE-DESCENDANT-001';

    public const RULE_GRANDMOTHER_ALONE = 'FARD-GRANDMOTHER-ALONE-001';

    public const RULE_GRANDMOTHER_SHARED = 'FARD-GRANDMOTHER-SHARED-001';

    public const RULE_DAUGHTER_SINGLE = 'FARD-DAUGHTER-SINGLE-001';

    public const RULE_DAUGHTER_MULTIPLE = 'FARD-DAUGHTER-MULTIPLE-001';

    public const RULE_SONS_DAUGHTER_SINGLE = 'FARD-SONS_DAUGHTER-SINGLE-001';

    public const RULE_SONS_DAUGHTER_MULTIPLE = 'FARD-SONS_DAUGHTER-MULTIPLE-001';

    public const RULE_MATERNAL_SIBLING_SINGLE = 'FARD-MATERNAL_SIBLING-SINGLE-001';

    public const RULE_MATERNAL_SIBLING_MULTIPLE = 'FARD-MATERNAL_SIBLING-MULTIPLE-001';

    public const RULE_FULL_SISTER_SINGLE = 'FARD-FULL_SISTER-SINGLE-001';

    public const RULE_FULL_SISTER_MULTIPLE = 'FARD-FULL_SISTER-MULTIPLE-001';

    public const RULE_PATERNAL_SISTER_SINGLE = 'FARD-PATERNAL_SISTER-SINGLE-001';

    public const RULE_PATERNAL_SISTER_MULTIPLE = 'FARD-PATERNAL_SISTER-MULTIPLE-001';

    /**
     * @return FardShare[]
     */
    public static function resolve(Facts $facts): array
    {
        $shares = [];

        if ($facts->hasHusband) {
            $shares[] = $facts->hasQualifyingDescendant()
                ? new FardShare(HeirType::HUSBAND, Rational::of(1, 4), self::RULE_HUSBAND_CHILD)
                : new FardShare(HeirType::HUSBAND, Rational::of(1, 2), self::RULE_HUSBAND_NORMAL);
        }

        if ($facts->wifeCount > 0) {
            $shares[] = $facts->hasQualifyingDescendant()
                ? new FardShare(HeirType::WIFE, Rational::of(1, 8), self::RULE_WIFE_CHILD)
                : new FardShare(HeirType::WIFE, Rational::of(1, 4), self::RULE_WIFE_NORMAL);
        }

        if ($facts->hasMother) {
            $motherReduced = $facts->hasQualifyingDescendant() || $facts->siblingPresenceCountForMother() >= 2;
            $shares[] = $motherReduced
                ? new FardShare(HeirType::MOTHER, Rational::of(1, 6), self::RULE_MOTHER_REDUCED)
                : new FardShare(HeirType::MOTHER, Rational::of(1, 3), self::RULE_MOTHER_NORMAL);
        }

        if ($facts->hasFather) {
            $shares[] = self::resolveAscendantMale(HeirType::FATHER, $facts, self::RULE_FATHER_ASABAH, self::RULE_FATHER_MALE_DESCENDANT, self::RULE_FATHER_FEMALE_DESCENDANT);
        } elseif ($facts->hasPaternalGrandfather) {
            // Blocking via a coexisting full/paternal sibling (Section 15's Zayd
            // engine) is guarded at the FaraidEngine level before this runs.
            $shares[] = self::resolveAscendantMale(HeirType::PATERNAL_GRANDFATHER, $facts, self::RULE_GRANDFATHER_ASABAH, self::RULE_GRANDFATHER_MALE_DESCENDANT, self::RULE_GRANDFATHER_FEMALE_DESCENDANT);
        }

        array_push($shares, ...self::resolveGrandmotherPool($facts));

        // Daughters without a son are fard heirs; with a son they become
        // ASABAH_BI_AL_GHAIRI instead (AsabahResolver), so no entry here.
        if ($facts->daughterCount > 0 && $facts->sonCount === 0) {
            $shares[] = $facts->daughterCount === 1
                ? new FardShare(HeirType::DAUGHTER, Rational::of(1, 2), self::RULE_DAUGHTER_SINGLE)
                : new FardShare(HeirType::DAUGHTER, Rational::of(2, 3), self::RULE_DAUGHTER_MULTIPLE);
        }

        // ADR-055 slice 1, PRD §12.7 research scenarios 1-2 (Tier A). Fard
        // only — with a son's son present she'd be ASABAH_BI_AL_GHAIRI
        // instead (AsabahResolver), same split as DAUGHTER/SON above. The
        // sonCount===0/daughterCount===0 conditions are this slice's own
        // verified boundary (research scenarios 3/4/8, the "1/6 complement"
        // interaction, aren't golden-tested yet) — also guarded at the
        // engine level (FaraidEngine::hasSonsChildScopeConflict) so this
        // condition is belt-and-suspenders, not the only gate.
        if ($facts->sonsDaughterCount > 0 && $facts->sonsSonCount === 0 && $facts->sonCount === 0 && $facts->daughterCount === 0) {
            $shares[] = $facts->sonsDaughterCount === 1
                ? new FardShare(HeirType::SONS_DAUGHTER, Rational::of(1, 2), self::RULE_SONS_DAUGHTER_SINGLE)
                : new FardShare(HeirType::SONS_DAUGHTER, Rational::of(2, 3), self::RULE_SONS_DAUGHTER_MULTIPLE);
        }

        array_push($shares, ...self::resolveMaternalSiblingShares($facts));

        $fullSisterShare = self::resolveSisterFardShare(
            HeirType::FULL_SISTER, $facts->fullSisterCount, $facts->fullBrotherCount, $facts,
            self::RULE_FULL_SISTER_SINGLE, self::RULE_FULL_SISTER_MULTIPLE,
        );
        if ($fullSisterShare !== null) {
            $shares[] = $fullSisterShare;
        }

        $paternalSisterShare = self::resolveSisterFardShare(
            HeirType::PATERNAL_SISTER, $facts->paternalSisterCount, $facts->paternalBrotherCount, $facts,
            self::RULE_PATERNAL_SISTER_SINGLE, self::RULE_PATERNAL_SISTER_MULTIPLE,
        );
        if ($paternalSisterShare !== null) {
            $shares[] = $paternalSisterShare;
        }

        return $shares;
    }

    public static function isAgnaticSiblingBlocked(Facts $facts): bool
    {
        return $facts->hasFather || $facts->sonCount > 0;
    }

    public static function isMaternalSiblingBlocked(Facts $facts): bool
    {
        return $facts->hasFather || $facts->hasPaternalGrandfather || $facts->hasQualifyingDescendant();
    }

    private static function resolveAscendantMale(HeirType $type, Facts $facts, string $ruleAsabah, string $ruleMaleDescendant, string $ruleFemaleDescendant): FardShare
    {
        if (! $facts->hasQualifyingDescendant()) {
            return new FardShare($type, Rational::zero(), $ruleAsabah, canTakeResidueAsAsabah: true);
        }

        if ($facts->sonCount > 0) {
            // A male descendant is a nearer/stronger agnate — fixed-only, son absorbs the residue.
            return new FardShare($type, Rational::of(1, 6), $ruleMaleDescendant);
        }

        // Female-descendant-only: no nearer agnate competing, so the fixed 1/6 plus any leftover residue.
        return new FardShare($type, Rational::of(1, 6), $ruleFemaleDescendant, canTakeResidueAsAsabah: true);
    }

    /**
     * @return FardShare[] zero, one, or two entries (both grandmothers split 1/12 each when both qualify)
     */
    private static function resolveGrandmotherPool(Facts $facts): array
    {
        if ($facts->hasMother) {
            return [];
        }

        $paternalQualifies = $facts->hasPaternalGrandmother && ! $facts->hasFather;
        $maternalQualifies = $facts->hasMaternalGrandmother;

        if ($paternalQualifies && $maternalQualifies) {
            return [
                new FardShare(HeirType::PATERNAL_GRANDMOTHER, Rational::of(1, 12), self::RULE_GRANDMOTHER_SHARED),
                new FardShare(HeirType::MATERNAL_GRANDMOTHER, Rational::of(1, 12), self::RULE_GRANDMOTHER_SHARED),
            ];
        }

        if ($paternalQualifies) {
            return [new FardShare(HeirType::PATERNAL_GRANDMOTHER, Rational::of(1, 6), self::RULE_GRANDMOTHER_ALONE)];
        }

        if ($maternalQualifies) {
            return [new FardShare(HeirType::MATERNAL_GRANDMOTHER, Rational::of(1, 6), self::RULE_GRANDMOTHER_ALONE)];
        }

        return [];
    }

    /**
     * Equal per-person split (not 2:1) within the maternal-sibling pool,
     * represented as up to two collective entries (brothers, sisters) sized
     * proportionally to headcount (PRD §12.10 / FT-014).
     *
     * @return FardShare[]
     */
    private static function resolveMaternalSiblingShares(Facts $facts): array
    {
        $count = $facts->maternalBrotherCount + $facts->maternalSisterCount;
        if ($count === 0 || self::isMaternalSiblingBlocked($facts)) {
            return [];
        }

        $pool = $count === 1 ? Rational::of(1, 6) : Rational::of(1, 3);
        $rule = $count === 1 ? self::RULE_MATERNAL_SIBLING_SINGLE : self::RULE_MATERNAL_SIBLING_MULTIPLE;
        $perPerson = $pool->divide(Rational::of($count, 1));

        $shares = [];
        if ($facts->maternalBrotherCount > 0) {
            $shares[] = new FardShare(HeirType::MATERNAL_BROTHER, $perPerson->multiply(Rational::of($facts->maternalBrotherCount, 1)), $rule);
        }
        if ($facts->maternalSisterCount > 0) {
            $shares[] = new FardShare(HeirType::MATERNAL_SISTER, $perPerson->multiply(Rational::of($facts->maternalSisterCount, 1)), $rule);
        }

        return $shares;
    }

    private static function resolveSisterFardShare(
        HeirType $sisterType,
        int $sisterCount,
        int $brotherCount,
        Facts $facts,
        string $ruleSingle,
        string $ruleMultiple,
    ): ?FardShare {
        if ($sisterCount === 0 || $brotherCount > 0 || self::isAgnaticSiblingBlocked($facts)) {
            return null;
        }

        $maAlGhairiEligible = $facts->sonCount === 0 && $facts->daughterCount > 0;
        if ($maAlGhairiEligible) {
            return null; // asabah, not fard — engine handles this in the residue stage
        }

        return $sisterCount === 1
            ? new FardShare($sisterType, Rational::of(1, 2), $ruleSingle)
            : new FardShare($sisterType, Rational::of(2, 3), $ruleMultiple);
    }
}
