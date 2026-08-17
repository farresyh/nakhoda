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

    // docs/adr.md ADR-059 — PRD §12.7 research scenario 3: exactly one
    // daughter present, son's daughter(s) collectively take the 1/6 that
    // completes the female-descendant group to the Qur'anic 2/3 ceiling.
    public const RULE_SONS_DAUGHTER_COMPLEMENT = 'FARD-SONS_DAUGHTER-COMPLEMENT-001';

    // docs/adr.md ADR-059 — PRD §12.7 research scenario 4: 2+ daughters
    // already consume the whole 2/3 ceiling, leaving son's daughter(s) zero.
    // MAIS classifies this as pendindingan-kurang (reduction) taken to its
    // floor — arithmetic exhaustion, NOT a hijab hirman rule. The engine
    // records the outcome as a BLOCKED entry (never hide blocked heirs, PRD
    // §28.5) but computes via the ordinary fard-pool (research §8).
    public const RULE_SONS_DAUGHTER_EXHAUSTED = 'FARD-SONS_DAUGHTER-EXHAUSTED-001';

    public const RULE_MATERNAL_SIBLING_SINGLE = 'FARD-MATERNAL_SIBLING-SINGLE-001';

    public const RULE_MATERNAL_SIBLING_MULTIPLE = 'FARD-MATERNAL_SIBLING-MULTIPLE-001';

    public const RULE_FULL_SISTER_SINGLE = 'FARD-FULL_SISTER-SINGLE-001';

    public const RULE_FULL_SISTER_MULTIPLE = 'FARD-FULL_SISTER-MULTIPLE-001';

    public const RULE_PATERNAL_SISTER_SINGLE = 'FARD-PATERNAL_SISTER-SINGLE-001';

    public const RULE_PATERNAL_SISTER_MULTIPLE = 'FARD-PATERNAL_SISTER-MULTIPLE-001';

    // docs/research/faraid-sibling-tier-conflict.md §2 — one full sister
    // (fard-only, no full brother to pair with) leaves 1/6 room under the
    // classical 2/3 female-sibling ceiling; paternal sister(s) collectively
    // complete it. Same mechanic as RULE_SONS_DAUGHTER_COMPLEMENT, one tier
    // over (full-sister/paternal-sister instead of daughter/son's-daughter).
    public const RULE_PATERNAL_SISTER_COMPLEMENT = 'FARD-PATERNAL_SISTER-COMPLEMENT-001';

    // docs/research/faraid-sibling-tier-conflict.md §3 — 2+ full sisters
    // already consume the whole 2/3 ceiling by themselves ("GUGUR" per
    // MAIS's own label) — arithmetic exhaustion, not a hijab rule, same
    // framing as RULE_SONS_DAUGHTER_EXHAUSTED.
    public const RULE_PATERNAL_SISTER_EXHAUSTED = 'FARD-PATERNAL_SISTER-EXHAUSTED-001';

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

        // ADR-055 slice 1 + ADR-059 slice 2, PRD §12.7. Fard only — with a
        // son's son present she'd be ASABAH_BI_AL_GHAIRI instead
        // (AsabahResolver), same split as DAUGHTER/SON above. The share
        // depends on the DAUGHTER count (research scenarios 1-4):
        //   daughterCount===0  → 1/2 (one) or 2/3 (collective)      [slice 1]
        //   daughterCount===1  → 1/6 complement pool (regardless of count)
        //   daughterCount>=2   → nothing (pool exhausted — engine records
        //                        her as BLOCKED via sonsDaughterPoolExhausted())
        // sonCount===0 keeps SON from reaching here (HijabResolver blocks
        // her outright in that case); also guarded at the engine level.
        if ($facts->sonsDaughterCount > 0 && $facts->sonsSonCount === 0 && $facts->sonCount === 0) {
            if ($facts->daughterCount === 0) {
                $shares[] = $facts->sonsDaughterCount === 1
                    ? new FardShare(HeirType::SONS_DAUGHTER, Rational::of(1, 2), self::RULE_SONS_DAUGHTER_SINGLE)
                    : new FardShare(HeirType::SONS_DAUGHTER, Rational::of(2, 3), self::RULE_SONS_DAUGHTER_MULTIPLE);
            } elseif ($facts->daughterCount === 1) {
                $shares[] = new FardShare(HeirType::SONS_DAUGHTER, Rational::of(1, 6), self::RULE_SONS_DAUGHTER_COMPLEMENT);
            }
        }

        array_push($shares, ...self::resolveMaternalSiblingShares($facts));

        $fullSisterShare = self::resolveSisterFardShare(
            HeirType::FULL_SISTER, $facts->fullSisterCount, $facts->fullBrotherCount, $facts,
            self::RULE_FULL_SISTER_SINGLE, self::RULE_FULL_SISTER_MULTIPLE,
        );
        if ($fullSisterShare !== null) {
            $shares[] = $fullSisterShare;
        }

        // docs/research/faraid-sibling-tier-conflict.md §2/§3 — full sister
        // + paternal sister, NEITHER tier has a brother, share the 2/3
        // ceiling as a complement pool instead of each independently rolling
        // her own 1/2-or-2/3 fard share (which would double-count/exceed the
        // Qur'anic ceiling). When a brother of either tier is present, the
        // ordinary resolveSisterFardShare/asabah-priority path below governs
        // instead (she's blocked or promoted to asabah, not fard at all).
        if ($facts->fullBrotherCount > 0) {
            // A full brother already occupies the asabah role entirely
            // (docs/research/faraid-sibling-tier-conflict.md §1/§5) —
            // paternal sister isn't fard-eligible at all here, regardless
            // of whether a full sister is also present. FaraidEngine
            // records her as BLOCKED (priority exhaustion), not this
            // resolver — no fard share to emit.
        } elseif (self::fullSisterCeilingSharingApplies($facts)) {
            if ($facts->fullSisterCount === 1) {
                $shares[] = new FardShare(HeirType::PATERNAL_SISTER, Rational::of(1, 6), self::RULE_PATERNAL_SISTER_COMPLEMENT);
            }
            // fullSisterCount >= 2: ceiling already exhausted by the full-
            // sister tier alone — paternal sister gets nothing here, recorded
            // as BLOCKED by FaraidEngine via paternalSisterPoolExhausted().
        } else {
            $paternalSisterShare = self::resolveSisterFardShare(
                HeirType::PATERNAL_SISTER, $facts->paternalSisterCount, $facts->paternalBrotherCount, $facts,
                self::RULE_PATERNAL_SISTER_SINGLE, self::RULE_PATERNAL_SISTER_MULTIPLE,
            );
            if ($paternalSisterShare !== null) {
                $shares[] = $paternalSisterShare;
            }
        }

        return $shares;
    }

    public static function isAgnaticSiblingBlocked(Facts $facts): bool
    {
        // A son's son is a nearer male-line descendant, same agnatic-
        // blocking effect as a real son (docs/research/faraid-efaraid-
        // comparison.md §4b/§6c).
        return $facts->hasFather || $facts->sonCount > 0 || $facts->sonsSonCount > 0;
    }

    public static function isMaternalSiblingBlocked(Facts $facts): bool
    {
        return $facts->hasFather || $facts->hasPaternalGrandfather || $facts->hasQualifyingDescendant();
    }

    /**
     * docs/adr.md ADR-059 — PRD §12.7 research scenario 4: 2+ daughters have
     * already consumed the Qur'anic 2/3 ceiling for female descendants, so
     * son's daughter(s) (with no son's son to convert them to asabah) have
     * no fardu share left — zero by arithmetic exhaustion, not by a hijab
     * rule. The engine records the outcome as a BLOCKED entry for display;
     * the computation itself stays the ordinary fard-pool (research §8: no
     * `hijab_by_daughter` branch).
     */
    public static function sonsDaughterPoolExhausted(Facts $facts): bool
    {
        return $facts->sonsDaughterCount > 0
            && $facts->sonsSonCount === 0
            && $facts->sonCount === 0
            && $facts->daughterCount >= 2;
    }

    /**
     * docs/research/faraid-sibling-tier-conflict.md §3 — mirrors
     * sonsDaughterPoolExhausted() one tier over: 2+ full sisters (no
     * brother in either tier) already consume the whole 2/3 ceiling
     * themselves, leaving paternal sister(s) nothing.
     */
    public static function paternalSisterPoolExhausted(Facts $facts): bool
    {
        return self::fullSisterCeilingSharingApplies($facts) && $facts->fullSisterCount >= 2;
    }

    private static function fullSisterCeilingSharingApplies(Facts $facts): bool
    {
        return $facts->paternalSisterCount > 0
            && $facts->fullSisterCount > 0
            && $facts->fullBrotherCount === 0
            && $facts->paternalBrotherCount === 0
            && ! self::isAgnaticSiblingBlocked($facts)
            // A qualifying female descendant promotes the full sister to
            // Asabah Ma'al Ghairi instead (docs/research/faraid-sibling-
            // tier-conflict.md §6) — she takes the ENTIRE residue herself,
            // no "1/6 room" left for the ceiling-sharing mechanic at all.
            && ! ($facts->sonCount === 0 && $facts->daughterCount > 0);
    }

    private static function resolveAscendantMale(HeirType $type, Facts $facts, string $ruleAsabah, string $ruleMaleDescendant, string $ruleFemaleDescendant): FardShare
    {
        if (! $facts->hasQualifyingDescendant()) {
            return new FardShare($type, Rational::zero(), $ruleAsabah, canTakeResidueAsAsabah: true);
        }

        if ($facts->sonCount > 0 || $facts->sonsSonCount > 0) {
            // A male descendant (own son, or a son's son one generation
            // down — docs/research/faraid-efaraid-comparison.md §4b/§6c) is
            // a nearer/stronger agnate — fixed-only, he absorbs the residue.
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
