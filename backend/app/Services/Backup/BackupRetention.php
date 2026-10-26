<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;

/**
 * ADR-099 — retention as a pure decision over identified artifacts. It holds no I/O, so
 * "what may be deleted" can be tested without a fake disk, and the command cannot decide
 * it differently in a second place.
 */
final class BackupRetention
{
    /**
     * @param  array<int, array{key: string, bytes: int, storedAt: ?CarbonImmutable}>  $artifacts
     * @return array<int, string> keys to delete, oldest first
     */
    public function plan(array $artifacts, int $keep, ?string $protect = null): array
    {
        $identified = array_values(array_filter(
            $artifacts,
            fn (array $artifact) => ($artifact['storedAt'] ?? null) !== null && ($artifact['bytes'] ?? 0) > 0,
        ));

        usort(
            $identified,
            fn (array $a, array $b) => $a['storedAt']->getTimestamp() <=> $b['storedAt']->getTimestamp(),
        );

        $excess = count($identified) - max(0, $keep);

        if ($excess <= 0) {
            return [];
        }

        // The artifact written by this run is never a candidate, even if a clock step
        // made it look like the oldest one.
        $candidates = array_values(array_filter(
            $identified,
            fn (array $artifact) => $protect === null || $artifact['key'] !== $protect,
        ));

        return array_map(
            fn (array $artifact) => $artifact['key'],
            array_slice($candidates, 0, $excess),
        );
    }
}
