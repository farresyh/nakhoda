<?php

namespace App\Faraid\Domain;

final readonly class HeirResult
{
    /**
     * @param  string[]  $ruleIds
     * @param  string[]  $explanationKeys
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
    ) {}
}
