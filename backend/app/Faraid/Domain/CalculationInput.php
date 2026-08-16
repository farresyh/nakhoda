<?php

namespace App\Faraid\Domain;

use InvalidArgumentException;

/**
 * Normalized calculation input (PRD §23 pipeline steps 1-2). Two input
 * shapes feed one engine:
 *
 * - aggregate-count (Release 1A, ADR-049 #9): HeirInput{type, count} — the
 *   quick mode, still the default and behaviourally unchanged.
 * - named-person (ADR-060): NamedHeirInput — one per individual, carrying
 *   person-level facts (alive/religion/lineage + optional impediment).
 *
 * The expansion layer: eligible named persons (alive + Muslim + confirmed
 * lineage + no impediment) are summed into the same count-based heirCounts
 * the Facts/resolvers reason about, so the whole engine pipeline runs
 * unchanged. Confirmed disqualifying named persons (NON_MUSLIM or a
 * confirmed impediment) are excluded from heirCounts by construction and
 * resolved to DISQUALIFIED HeirResults separately (FaraidEngine, same
 * pathway as an entry-level impediment — ADR-060 #7/#8).
 */
final readonly class CalculationInput
{
    /** @var array<string, int> HeirType::value => summed count, excluding entries with a declared impediment (PRD §13) */
    public array $heirCounts;

    /** @var HeirInput[] raw aggregate entries as supplied, including impediment-declared ones */
    public array $heirs;

    /** @var NamedHeirInput[] raw named-person entries as supplied (ADR-060) */
    public array $namedHeirs;

    /**
     * @param  HeirInput[]  $heirs  duplicate entries for the same type are summed into heirCounts, not rejected —
     *                              unless they carry a declared impediment, in which case they are excluded from
     *                              heirCounts entirely and resolved separately (FaraidEngine::calculate() §13)
     * @param  NamedHeirInput[]  $namedHeirs  one per individual (ADR-060); eligible ones feed heirCounts the
     *                                        same way clean HeirInput entries do, so the engine sees exactly the same
     *                                        count-based facts either way
     */
    public function __construct(
        public DeceasedGender $deceasedGender,
        array $heirs,
        public ?int $netEstateSen = null,
        array $namedHeirs = [],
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
        foreach ($namedHeirs as $named) {
            if (! $named instanceof NamedHeirInput) {
                throw new InvalidArgumentException('Every named heir entry must be a NamedHeirInput.');
            }
            if (self::isEligibleNamedPerson($named)) {
                $counts[$named->type->value] = ($counts[$named->type->value] ?? 0) + 1;
            }
        }
        $this->heirCounts = $counts;
        $this->heirs = $heirs;
        $this->namedHeirs = $namedHeirs;
    }

    /**
     * ADR-060 #7 — the expansion gate: a named person counts toward
     * heirCounts only when every fact is the safe default (alive, Muslim,
     * confirmed lineage, no impediment). Everything else is handled by the
     * engine before the count-based pipeline runs: NON_MUSLIM or a confirmed
     * impediment → DISQUALIFIED; any DISPUTED/UNKNOWN fact → whole-case
     * REVIEW_REQUIRED; alive=NO → INPUT_ERROR (validate()).
     */
    public static function isEligibleNamedPerson(NamedHeirInput $named): bool
    {
        return $named->aliveAtDeath === AliveAtDeathStatus::YES
            && $named->religionStatus === ReligionStatus::MUSLIM
            && $named->lineageStatus === LineageStatus::CONFIRMED
            && $named->impedimentDetermination === null;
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

        foreach ($this->namedHeirs as $named) {
            // PRD §32.1 — "person marked dead before deceased cannot be
            // counted as direct heir". An explicit NO is an input error, not
            // a silent drop (ADR-060 #9) — the agent must correct the list.
            if ($named->aliveAtDeath === AliveAtDeathStatus::NO) {
                $violations[] = 'NAMED_HEIR_DEAD_BEFORE_DECEASED';
            }
        }

        // PRD §32.1 — "same named person cannot appear twice". Defined as
        // same heir_type + same non-null name (ADR-060 #12): unnamed
        // persons of the same type are indistinguishable, so they are
        // treated as distinct individuals (equivalent to a count).
        $seen = [];
        foreach ($this->namedHeirs as $named) {
            if ($named->name === null) {
                continue;
            }
            $key = $named->type->value.'|'.$named->name;
            if (isset($seen[$key])) {
                $violations[] = 'NAMED_HEIR_DUPLICATE';
            }
            $seen[$key] = true;
        }

        return $violations;
    }
}
