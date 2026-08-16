<?php

namespace App\Faraid\Domain;

final readonly class HeirResult
{
    /**
     * @param  string[]  $ruleIds
     * @param  string[]  $explanationKeys
     * @param  string|null  $name  docs/adr.md ADR-060 #11 — the named
     *                             individual this result represents. Null for aggregate-count
     *                             (quick) mode results, which stay grouped by type.
     */
    public function __construct(
        public HeirType $heirType,
        public HeirStatus $status,
        public ?ShareMethod $method = null,
        public ?Rational $originalShare = null,
        public ?Rational $finalShare = null,
        public ?HeirType $blockedBy = null,
        public array $ruleIds = [],
        public array $explanationKeys = [],
        public ?int $amountSen = null,
        public ?string $name = null,
    ) {}
}
