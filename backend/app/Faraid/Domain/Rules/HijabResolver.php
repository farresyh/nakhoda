<?php

namespace App\Faraid\Domain\Rules;

use App\Faraid\Domain\CalculationInput;
use App\Faraid\Domain\Facts;
use App\Faraid\Domain\HeirResult;
use App\Faraid\Domain\HeirStatus;
use App\Faraid\Domain\HeirType;
use App\Faraid\Domain\Rational;

/**
 * Hijab Hirman (full block) for the Gate 3 secondary heirs. A present-but-
 * blocked heir is always recorded here — "never hide blocked heirs"
 * (PRD §28.5) — never silently dropped. Blocking conditions are re-derived
 * from Facts independently of FardResolver (both read the same fields, so
 * they can't disagree).
 */
final class HijabResolver
{
    public const RULE_GRANDFATHER_BLOCKED_BY_FATHER = 'HIJAB-ASCENDANT-GRANDFATHER-FATHER-001';

    public const RULE_GRANDMOTHER_BLOCKED_BY_MOTHER = 'HIJAB-GRANDMOTHER-MOTHER-001';

    public const RULE_PATERNAL_GRANDMOTHER_BLOCKED_BY_FATHER = 'HIJAB-GRANDMOTHER-FATHER-001';

    public const RULE_SIBLING_BLOCKED_BY_FATHER = 'HIJAB-SIBLING-FATHER-001';

    public const RULE_SIBLING_BLOCKED_BY_SON = 'HIJAB-AGNATE-SON-FULLBROTHER-001';

    // docs/research/faraid-efaraid-comparison.md §4b/§6c — a son's son is a
    // nearer male-line descendant, same full hijab effect on full/paternal
    // siblings as a real son. Deliberately NOT mirrored for a son's daughter
    // (female descendant) below — same asymmetry as a real DAUGHTER, who
    // also never blocks siblings.
    public const RULE_SIBLING_BLOCKED_BY_SONS_SON = 'HIJAB-AGNATE-SONSSON-FULLBROTHER-001';

    public const RULE_MATERNAL_SIBLING_BLOCKED = 'HIJAB-SIBLING-MATERNAL-001';

    public const RULE_SONS_CHILD_BLOCKED_BY_SON = 'HIJAB-DESCENDANT-SONSCHILD-SON-001';

    /**
     * @return HeirResult[]
     */
    public static function resolve(CalculationInput $input, Facts $facts): array
    {
        $blocked = [];

        if ($input->countOf(HeirType::PATERNAL_GRANDFATHER) > 0 && $facts->hasFather) {
            $blocked[] = self::block(HeirType::PATERNAL_GRANDFATHER, HeirType::FATHER, self::RULE_GRANDFATHER_BLOCKED_BY_FATHER);
        }

        if ($input->countOf(HeirType::PATERNAL_GRANDMOTHER) > 0 && ($facts->hasMother || $facts->hasFather)) {
            $blocked[] = self::block(
                HeirType::PATERNAL_GRANDMOTHER,
                $facts->hasMother ? HeirType::MOTHER : HeirType::FATHER,
                $facts->hasMother ? self::RULE_GRANDMOTHER_BLOCKED_BY_MOTHER : self::RULE_PATERNAL_GRANDMOTHER_BLOCKED_BY_FATHER,
            );
        }

        if ($input->countOf(HeirType::MATERNAL_GRANDMOTHER) > 0 && $facts->hasMother) {
            $blocked[] = self::block(HeirType::MATERNAL_GRANDMOTHER, HeirType::MOTHER, self::RULE_GRANDMOTHER_BLOCKED_BY_MOTHER);
        }

        foreach ([HeirType::FULL_BROTHER, HeirType::FULL_SISTER, HeirType::PATERNAL_BROTHER, HeirType::PATERNAL_SISTER] as $type) {
            if ($input->countOf($type) === 0) {
                continue;
            }
            if ($facts->hasFather) {
                $blocked[] = self::block($type, HeirType::FATHER, self::RULE_SIBLING_BLOCKED_BY_FATHER);
            } elseif ($facts->sonCount > 0) {
                $blocked[] = self::block($type, HeirType::SON, self::RULE_SIBLING_BLOCKED_BY_SON);
            } elseif ($facts->sonsSonCount > 0) {
                $blocked[] = self::block($type, HeirType::SONS_SON, self::RULE_SIBLING_BLOCKED_BY_SONS_SON);
            }
        }

        // PRD §12.7/§8.2, ADR-055 slice 1, research scenario 7 (Tier A,
        // docs/research/faraid-sons-daughter-verification.md) — a nearer
        // male descendant (the deceased's own son) blocks his own children
        // entirely, same "nearer of the same branch blocks a more remote
        // one" principle as the sibling blocks above.
        foreach ([HeirType::SONS_SON, HeirType::SONS_DAUGHTER] as $type) {
            if ($input->countOf($type) > 0 && $facts->sonCount > 0) {
                $blocked[] = self::block($type, HeirType::SON, self::RULE_SONS_CHILD_BLOCKED_BY_SON);
            }
        }

        foreach ([HeirType::MATERNAL_BROTHER, HeirType::MATERNAL_SISTER] as $type) {
            if ($input->countOf($type) === 0) {
                continue;
            }
            if ($facts->hasFather) {
                $blocked[] = self::block($type, HeirType::FATHER, self::RULE_MATERNAL_SIBLING_BLOCKED);
            } elseif ($facts->hasPaternalGrandfather) {
                $blocked[] = self::block($type, HeirType::PATERNAL_GRANDFATHER, self::RULE_MATERNAL_SIBLING_BLOCKED);
            } elseif ($facts->sonCount > 0) {
                $blocked[] = self::block($type, HeirType::SON, self::RULE_MATERNAL_SIBLING_BLOCKED);
            } elseif ($facts->sonsSonCount > 0) {
                // Any descendant, of any generation and either sex, blocks
                // maternal siblings (same principle as real DAUGHTER below —
                // FardResolver::isMaternalSiblingBlocked() already reflects
                // this via hasQualifyingDescendant(); this branch keeps the
                // attribution here in sync so the heir is never silently
                // dropped instead of recorded BLOCKED, PRD §28.5).
                $blocked[] = self::block($type, HeirType::SONS_SON, self::RULE_MATERNAL_SIBLING_BLOCKED);
            } elseif ($facts->daughterCount > 0) {
                $blocked[] = self::block($type, HeirType::DAUGHTER, self::RULE_MATERNAL_SIBLING_BLOCKED);
            } elseif ($facts->sonsDaughterCount > 0) {
                $blocked[] = self::block($type, HeirType::SONS_DAUGHTER, self::RULE_MATERNAL_SIBLING_BLOCKED);
            }
        }

        return $blocked;
    }

    private static function block(HeirType $type, HeirType $blockedBy, string $ruleId): HeirResult
    {
        return new HeirResult(
            heirType: $type,
            status: HeirStatus::BLOCKED,
            finalShare: Rational::zero(),
            blockedBy: $blockedBy,
            ruleIds: [$ruleId],
        );
    }
}
