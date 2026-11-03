<?php

namespace App\Console\Commands;

use App\Contracts\PendingMigrations;
use App\Services\Backup\BackupArtifactCreator;
use App\Services\Backup\BackupFailed;
use App\Services\Backup\BackupLock;
use App\Services\Backup\BackupPath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * docs/adr.md ADR-100 — the deployment gate.
 *
 * Forge runs `migrate --force` and activates the release; a failed migration has already
 * committed whatever it did, and the previous release keeps serving but its schema has
 * moved. This command runs immediately before that line and exits non-zero unless a
 * verified checkpoint exists, so the release stops with the old code and the old data
 * still matching each other.
 *
 * Fail closed is deliberate: an R2 or database outage blocks releases. That cost was
 * chosen over a migration with no restore point.
 */
class BackupBeforeMigrate extends Command
{
    protected $signature = 'backup:pre-migration';

    protected $description = 'Prove a restorable checkpoint exists before this release runs migrate --force';

    public function handle(
        BackupArtifactCreator $creator,
        BackupLock $lock,
        PendingMigrations $pending,
    ): int {
        $handle = null;

        try {
            // The lock is taken before anything is read, so a run that cannot proceed is
            // reported as contention rather than as a database problem.
            $handle = $lock->acquire();

            // No schema change, no artifact: retention is a bounded resource, and a release
            // that cannot move the database has nothing to restore.
            if (! $pending->hasPending()) {
                $this->info('no pending migrations — no checkpoint needed');

                return self::SUCCESS;
            }

            $receipt = $creator->create(
                BackupPath::PRE_MIGRATION,
                (int) config('backup.gate_deadline_seconds'),
            );

            Log::info('backup.checkpoint_created', [
                'key' => $receipt->key,
                'bytes' => $receipt->bytes,
                'sha256' => $receipt->sha256,
            ]);

            // Printed, not only logged: the Forge deployment record is the one place an
            // operator reads after a release, and it must name the restore point.
            $this->info("Checkpoint {$receipt->key} ({$receipt->bytes} bytes, sha256 {$receipt->sha256})");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $stage = $e instanceof BackupFailed ? $e->stage : 'unknown';

            Log::error('backup.failed', [
                'stage' => $stage,
                'reason' => $e->getMessage(),
            ]);

            $this->error("checkpoint failed at {$stage}: {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            if ($handle !== null) {
                $lock->release($handle);
            }
        }
    }
}
