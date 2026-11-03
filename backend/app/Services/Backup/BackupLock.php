<?php

namespace App\Services\Backup;

/**
 * ADR-100 decision 4 — one process-lifetime mutex for every backup entry point on this
 * single Forge host: the weekly run, an operator checkpoint and the deployment gate.
 *
 * `withoutOverlapping()` in the scheduler only serialises the scheduler with itself, so a
 * deploy that starts while the weekly dump is streaming would write into the same store
 * with no coordination at all. A `flock` on a shared-storage path is the smallest thing
 * that actually holds for the process, including across PHP restarts of the caller.
 *
 * This is deliberately not a distributed lock: a second backup host needs its own
 * coordination decision, and pretending a file lock covers one would be a lie.
 */
final class BackupLock
{
    public function __construct(private string $path) {}

    /**
     * @return resource the held handle; keep it for the lifetime of the run
     */
    public function acquire(): mixed
    {
        $directory = dirname($this->path);

        if (! is_dir($directory) && ! @mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new BackupFailed('lock', 'lock directory could not be created: '.$directory);
        }

        $handle = @fopen($this->path, 'c');

        if ($handle === false) {
            throw new BackupFailed('lock', 'lock file could not be opened: '.$this->path);
        }

        if (! flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);

            throw new BackupFailed('lock', 'another backup run holds '.$this->path);
        }

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    public function release(mixed $handle): void
    {
        if (is_resource($handle)) {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    public function path(): string
    {
        return $this->path;
    }
}
