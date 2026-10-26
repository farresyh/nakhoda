<?php

namespace App\Services\Backup;

use Carbon\CarbonImmutable;

/**
 * ADR-099 — the one owner of an artifact's identity: its namespace and the grammar of
 * its key. Retention parses with the same grammar the writer mints with, so a manifest,
 * a legacy object or any future sidecar can never be mistaken for a scheduled artifact
 * that is safe to delete.
 */
final class BackupPath
{
    /** Pruned by the weekly run, counted against the retention window. */
    public const SCHEDULED = 'backups/scheduled';

    /** Operator checkpoints: never counted, never pruned by the scheduled run. */
    public const MANUAL = 'backups/manual';

    /** The only shape a prunable scheduled artifact may take. */
    private const DATED_NAME = '/^nakhoda-(\d{8})-(\d{6})\.dump$/';

    public function key(string $namespace, CarbonImmutable $at): string
    {
        return $namespace.'/nakhoda-'.$at->format('Ymd-His').'.dump';
    }

    public function manifestKey(string $artifactKey): string
    {
        return $artifactKey.'.json';
    }

    public function isScheduled(string $key): bool
    {
        if (! str_starts_with($key, self::SCHEDULED.'/')) {
            return false;
        }

        return (bool) preg_match(self::DATED_NAME, basename($key));
    }

    /**
     * The dump's own timestamp, parsed in the same timezone the key was minted in, or
     * null when the name is not an artifact of this command.
     */
    public function storedAt(string $key): ?CarbonImmutable
    {
        if (! preg_match(self::DATED_NAME, basename($key), $matches)) {
            return null;
        }

        $at = CarbonImmutable::createFromFormat(
            'Ymd-His',
            $matches[1].'-'.$matches[2],
            config('app.timezone', 'UTC'),
        );

        return $at instanceof CarbonImmutable ? $at : null;
    }
}
