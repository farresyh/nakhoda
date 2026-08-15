<?php

namespace App\Faraid\Domain;

/**
 * V1 exposed heir taxonomy (PRD §8.1-§8.5). Deeper male-line descendant
 * generations beyond SONS_SON/SONS_DAUGHTER and remoter agnatic classes are
 * deliberately not modelled yet — ADR-049 #9 scoped Release 1A to the
 * aggregate-count types the V1 UI actually exposes, not the fully
 * generation-aware domain model the PRD names as a future architecture.
 */
enum HeirType: string
{
    // Main (WARIS_UTAMA)
    case HUSBAND = 'HUSBAND';
    case WIFE = 'WIFE';
    case FATHER = 'FATHER';
    case MOTHER = 'MOTHER';
    case SON = 'SON';
    case DAUGHTER = 'DAUGHTER';

    // Alternate (WARIS_GANTI)
    case PATERNAL_GRANDFATHER = 'PATERNAL_GRANDFATHER';
    case PATERNAL_GRANDMOTHER = 'PATERNAL_GRANDMOTHER';
    case MATERNAL_GRANDMOTHER = 'MATERNAL_GRANDMOTHER';
    case SONS_SON = 'SONS_SON';
    case SONS_DAUGHTER = 'SONS_DAUGHTER';

    // Secondary (WARIS_KEDUA)
    case FULL_BROTHER = 'FULL_BROTHER';
    case PATERNAL_BROTHER = 'PATERNAL_BROTHER';
    case MATERNAL_BROTHER = 'MATERNAL_BROTHER';
    case FULL_SISTER = 'FULL_SISTER';
    case PATERNAL_SISTER = 'PATERNAL_SISTER';
    case MATERNAL_SISTER = 'MATERNAL_SISTER';
    case FULL_BROTHERS_SON = 'FULL_BROTHERS_SON';
    case PATERNAL_BROTHERS_SON = 'PATERNAL_BROTHERS_SON';
    case FATHERS_FULL_BROTHER = 'FATHERS_FULL_BROTHER';
    case FATHERS_PATERNAL_BROTHER = 'FATHERS_PATERNAL_BROTHER';
    case FATHERS_FULL_BROTHERS_SON = 'FATHERS_FULL_BROTHERS_SON';
    case FATHERS_PATERNAL_BROTHERS_SON = 'FATHERS_PATERNAL_BROTHERS_SON';

    public function group(): HeirGroup
    {
        return match ($this) {
            self::HUSBAND, self::WIFE, self::FATHER, self::MOTHER, self::SON, self::DAUGHTER => HeirGroup::MAIN,
            self::PATERNAL_GRANDFATHER, self::PATERNAL_GRANDMOTHER, self::MATERNAL_GRANDMOTHER,
            self::SONS_SON, self::SONS_DAUGHTER => HeirGroup::ALTERNATE,
            default => HeirGroup::SECONDARY,
        };
    }

    public function sex(): Sex
    {
        return match ($this) {
            self::WIFE, self::MOTHER, self::DAUGHTER, self::PATERNAL_GRANDMOTHER, self::MATERNAL_GRANDMOTHER,
            self::SONS_DAUGHTER, self::FULL_SISTER, self::PATERNAL_SISTER, self::MATERNAL_SISTER => Sex::FEMALE,
            default => Sex::MALE,
        };
    }

    /**
     * PRD §8.5 input-cardinality table. Null means an unbounded 0+ counter
     * (children/siblings/agnatic-descendant rows); WIFE is deliberately
     * unbounded here too — the PRD's "reference UI exposes 0-4" is a UI
     * suggestion, not a domain-layer invariant.
     */
    public function maxCount(): ?int
    {
        return match ($this) {
            self::HUSBAND, self::FATHER, self::MOTHER,
            self::PATERNAL_GRANDFATHER, self::PATERNAL_GRANDMOTHER, self::MATERNAL_GRANDMOTHER => 1,
            default => null,
        };
    }
}
