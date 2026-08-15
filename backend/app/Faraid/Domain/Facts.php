<?php

namespace App\Faraid\Domain;

/**
 * Raw structural facts derived from input, independent of hijab/eligibility
 * (PRD §23 pipeline steps 3-4). Some facts here matter even for heirs who
 * are later blocked — e.g. siblingPresenceCountForMother must use raw
 * sibling counts, not post-hijab sibling entitlement (PRD §12.3, FT-020).
 */
final readonly class Facts
{
    public function __construct(
        public bool $hasHusband,
        public int $wifeCount,
        public bool $hasFather,
        public bool $hasMother,
        public int $sonCount,
        public int $daughterCount,
        public int $sonsSonCount,
        public int $sonsDaughterCount,
        public bool $hasPaternalGrandfather,
        public bool $hasPaternalGrandmother,
        public bool $hasMaternalGrandmother,
        public int $fullBrotherCount,
        public int $paternalBrotherCount,
        public int $maternalBrotherCount,
        public int $fullSisterCount,
        public int $paternalSisterCount,
        public int $maternalSisterCount,
    ) {}

    public function hasQualifyingDescendant(): bool
    {
        return $this->sonCount > 0
            || $this->daughterCount > 0
            || $this->sonsSonCount > 0
            || $this->sonsDaughterCount > 0;
    }

    public function siblingPresenceCountForMother(): int
    {
        return $this->fullBrotherCount
            + $this->paternalBrotherCount
            + $this->maternalBrotherCount
            + $this->fullSisterCount
            + $this->paternalSisterCount
            + $this->maternalSisterCount;
    }
}
