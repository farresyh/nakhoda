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

    /**
     * ADR-100 — one verified checkpoint per release that moves the schema. Written by the
     * deployment gate, pruned by `backup:prune-checkpoints` alone, and never counted
     * against the weekly window.
     */
    public const PRE_MIGRATION = 'backups/pre-migration';

    /** The bare namespace the pre-ADR-099 command wrote to; no artifact may be born here. */
    public const LEGACY = 'backups';

    /**
     * The weekly run's clock — `weeklyOn(0, '3:00')` in routes/console.php, in the
     * application timezone. One constant owns the classification of a legacy artifact
     * (weekly artifact versus operator checkpoint), and a divergence test asserts the
     * schedule still agrees with it.
     */
    public const WEEKLY_WEEKDAY = 0;

    public const WEEKLY_HOUR = 3;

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
     * A dump still sitting in the bare `backups/` prefix the pre-ADR-099 command wrote
     * to. The predicate is the namespace, not the name: a legacy object has a perfectly
     * valid `nakhoda-Ymd-His.dump` name, which is why a name-based check never fired.
     */
    public function isLegacy(string $key): bool
    {
        return str_starts_with($key, self::LEGACY.'/')
            && substr_count($key, '/') === 1
            && str_ends_with($key, '.dump');
    }

    /**
     * Whether a legacy artifact was minted by the weekly run rather than by an operator.
     * Only the timestamp is evidence: the key grammar is identical for both, so the clock
     * decides, and anything that does not parse is treated as not weekly.
     */
    public function isWeeklyArtifact(string $key): bool
    {
        $at = $this->storedAt($key);

        return $at !== null
            && $at->dayOfWeek === self::WEEKLY_WEEKDAY
            && $at->hour === self::WEEKLY_HOUR
            && $at->minute === 0;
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
