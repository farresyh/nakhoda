<?php

namespace App\Faraid\Domain;

use InvalidArgumentException;

/**
 * docs/adr.md ADR-060 — one named heir (PRD-faraid.md §9), the person-level
 * counterpart of HeirInput. Each instance is exactly ONE person (count is
 * implied = 1, not carried — same cardinality guarantee PRD §30.2's
 * person-name schema expresses by replacing the aggregate count with
 * person_name). Defaults mirror the quick-mode assumptions (PRD §9): alive
 * at death, Muslim, confirmed lineage, no impediment — so a fully-defaulted
 * named list computes identically to its aggregate-count equivalent.
 *
 * Only CONFIRMED facts may automatically change entitlement; any DISPUTED
 * or UNKNOWN high-impact fact (alive/religion/lineage/impediment) routes
 * the whole case to REVIEW_REQUIRED (ADR-060 #4).
 */
final readonly class NamedHeirInput
{
    public function __construct(
        public HeirType $type,
        public ?string $name = null,
        public AliveAtDeathStatus $aliveAtDeath = AliveAtDeathStatus::YES,
        public ReligionStatus $religionStatus = ReligionStatus::MUSLIM,
        public LineageStatus $lineageStatus = LineageStatus::CONFIRMED,
        public ?ImpedimentType $impedimentType = null,
        public ?ImpedimentDetermination $impedimentDetermination = null,
    ) {
        if (($impedimentType === null) !== ($impedimentDetermination === null)) {
            throw new InvalidArgumentException("impedimentType and impedimentDetermination must be set together for {$type->value}.");
        }
    }
}
