<?php

namespace App\Faraid\Domain;

/**
 * Structured engine output (PRD §26). `heirs` and `blockedHeirs` are kept
 * separate to match the JSON contract, but the split is presentational —
 * blocked heirs are never omitted (PRD's "never hide blocked heirs" rule).
 */
final readonly class CalculationResult
{
    /**
     * @param  HeirResult[]  $heirs
     * @param  HeirResult[]  $blockedHeirs
     * @param  string[]  $caseFlags
     * @param  string[]  $assumptions
     * @param  string[]  $warnings
     * @param  TraceEntry[]  $trace
     * @param  string[]  $sourceIds
     */
    public function __construct(
        public CalculationStatus $status,
        public string $profile,
        public string $profileVersion,
        public array $heirs = [],
        public array $blockedHeirs = [],
        public array $caseFlags = [],
        public array $assumptions = [],
        public array $warnings = [],
        public ?string $residueRecipient = null,
        public ?Rational $residueShare = null,
        public ?int $residueAmountSen = null,
        public ?int $netEstateSen = null,
        public array $trace = [],
        public array $sourceIds = [],
    ) {}
}
