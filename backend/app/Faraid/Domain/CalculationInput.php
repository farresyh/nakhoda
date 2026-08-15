<?php

namespace App\Faraid\Domain;

use InvalidArgumentException;

/**
 * Normalized calculation input (PRD §23 pipeline steps 1-2). Aggregate-count
 * only for Release 1A (ADR-049 #9) — no named-person records.
 */
final readonly class CalculationInput
{
    /** @var array<string, int> HeirType::value => summed count, excluding entries with a declared impediment (PRD §13) */
    public array $heirCounts;

    /** @var HeirInput[] raw entries as supplied, including impediment-declared ones */
    public array $heirs;

    /**
     * @param  HeirInput[]  $heirs  duplicate entries for the same type are summed into heirCounts, not rejected —
     *                              unless they carry a declared impediment, in which case they are excluded from
     *                              heirCounts entirely and resolved separately (FaraidEngine::calculate() §13)
     */
    public function __construct(
        public DeceasedGender $deceasedGender,
        array $heirs,
        public ?int $netEstateSen = null,
    ) {
        $counts = [];
        foreach ($heirs as $heir) {
            if (! $heir instanceof HeirInput) {
                throw new InvalidArgumentException('Every heir entry must be a HeirInput.');
            }
            if ($heir->impedimentType === null) {
                $counts[$heir->type->value] = ($counts[$heir->type->value] ?? 0) + $heir->count;
            }
        }
        $this->heirCounts = $counts;
        $this->heirs = $heirs;
    }

    public function countOf(HeirType $type): int
    {
        return $this->heirCounts[$type->value] ?? 0;
    }

    /**
     * Structural input validation (PRD §32.1 / §28.1). An empty result means
     * the input is well-formed enough to proceed to the engine — it does not
     * mean the case is calculable; unsupported or disputed cases still route
     * to REVIEW_REQUIRED/UNSUPPORTED_CASE later in the pipeline.
     *
     * @return string[] violation codes
     */
    public function validate(): array
    {
        $violations = [];

        if ($this->netEstateSen !== null && $this->netEstateSen < 0) {
            $violations[] = 'NEGATIVE_NET_ESTATE';
        }

        if ($this->deceasedGender === DeceasedGender::MALE && $this->countOf(HeirType::HUSBAND) > 0) {
            $violations[] = 'HUSBAND_INVALID_FOR_MALE_DECEASED';
        }

        if ($this->deceasedGender === DeceasedGender::FEMALE && $this->countOf(HeirType::WIFE) > 0) {
            $violations[] = 'WIFE_INVALID_FOR_FEMALE_DECEASED';
        }

        foreach (HeirType::cases() as $type) {
            $max = $type->maxCount();
            if ($max !== null && $this->countOf($type) > $max) {
                $violations[] = "{$type->value}_COUNT_EXCEEDS_MAX";
            }
        }

        return $violations;
    }
}
