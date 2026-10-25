<?php

namespace App\Contracts;

use Carbon\CarbonImmutable;

/**
 * ADR-095 — the seam between "how chat turns are summarised" and "how that
 * summary is presented". The artisan command (and a future platform report
 * endpoint, which ADR-069 #2 already owns) depend on this, not on the concrete
 * service, so the aggregation stays testable without a database that is able to
 * express a vocabulary drift the enum forbids.
 */
interface ChatTurnSummarizer
{
    /**
     * @return array<string, mixed>
     */
    public function summarize(CarbonImmutable $from, CarbonImmutable $to, string $bucket = 'day', ?int $slowThresholdMs = null): array;
}
