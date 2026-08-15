<?php

namespace App\Faraid\Domain;

use InvalidArgumentException;

final readonly class HeirInput
{
    /**
     * $impedimentType/$impedimentDetermination apply to this whole entry's
     * $count (PRD §13.1). Omitted (both null) means "no impediment
     * declared" — the quick-calculator default assumption (PRD §9). A
     * heir_type can appear in more than one HeirInput entry so a partial
     * sub-group (e.g. 1 of 3 daughters) can carry a different impediment
     * status than the rest — CalculationInput does not merge entries whose
     * impediment fields differ.
     */
    public function __construct(
        public HeirType $type,
        public int $count,
        public ?ImpedimentType $impedimentType = null,
        public ?ImpedimentDetermination $impedimentDetermination = null,
    ) {
        if ($count < 0) {
            throw new InvalidArgumentException("Heir count for {$type->value} cannot be negative.");
        }
        if (($impedimentType === null) !== ($impedimentDetermination === null)) {
            throw new InvalidArgumentException("impedimentType and impedimentDetermination must be set together for {$type->value}.");
        }
    }
}
