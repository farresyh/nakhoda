<?php

namespace App\Faraid\Domain;

/**
 * PRD §27 — one ordered, machine- and human-readable step of the
 * calculation trace.
 */
final readonly class TraceEntry
{
    /**
     * @param  array<string, mixed>  $data
     * @param  string[]  $sourceIds
     */
    public function __construct(
        public int $sequence,
        public string $stage,
        public string $messageKey,
        public ?string $ruleId = null,
        public array $data = [],
        public array $sourceIds = [],
    ) {}
}
