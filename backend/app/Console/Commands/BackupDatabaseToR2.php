<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupArtifactCreator;
use App\Services\Backup\BackupFailed;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupRetention;
use App\Services\Backup\BackupStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * docs/adr.md ADR-099 — the weekly off-provider copy of production Postgres.
 *
 * The old version derived success from the `pg_dump` process and then assumed the upload
 * worked: the return of `put()` was discarded, the disk is `'throw' => false`, and the
 * local dump was deleted on the same path, so a failed upload printed "Uploaded" and
 * returned SUCCESS. Success is now derived from the *artifact* (ADR-099), and since
 * ADR-100 the artifact sequence itself lives in [BackupArtifactCreator] so the deployment
 * gate can produce a checkpoint without inheriting this command's retention policy.
 *
 * This command owns only the decisions that are its own: which namespace it writes to, and
 * whether the weekly window is pruned afterwards.
 */
class BackupDatabaseToR2 extends Command
{
    /** Scheduled artifacts kept before the oldest are pruned. */
    public const RETAIN_COUNT = 8;

    protected $signature = 'backup:database
                            {--manual : write an operator checkpoint instead of a scheduled artifact, and do not prune}';

    protected $description = 'pg_dump production, prove the archive and the stored object, then upload it to the R2 off-provider copy';

    public function handle(
        BackupPath $paths,
        BackupStore $store,
        BackupRetention $retention,
        BackupArtifactCreator $creator,
    ): int {
        try {
            $receipt = $creator->create(
                $this->option('manual') ? BackupPath::MANUAL : BackupPath::SCHEDULED,
            );

            if (! $this->option('manual')) {
                $this->pruneScheduled($paths, $store, $retention, $receipt->key);
            }

            $this->reportLegacyArtifacts($paths, $store);
            $this->info("Stored {$receipt->key} ({$receipt->bytes} bytes, sha256 {$receipt->sha256})");

            return self::SUCCESS;
        } catch (Throwable $e) {
            $stage = $e instanceof BackupFailed ? $e->stage : 'unknown';

            Log::error('backup.failed', [
                'stage' => $stage,
                'reason' => $e->getMessage(),
            ]);

            $this->error("backup failed at {$stage}: {$e->getMessage()}");

            return self::FAILURE;
        }
    }

    private function pruneScheduled(
        BackupPath $paths,
        BackupStore $store,
        BackupRetention $retention,
        string $protect,
    ): void {
        $artifacts = $store->artifacts(BackupPath::SCHEDULED);

        foreach ($retention->plan($artifacts, self::RETAIN_COUNT, $protect) as $key) {
            $manifestKey = $paths->manifestKey($key);

            $store->delete($key);

            if ($store->exists($manifestKey)) {
                $store->delete($manifestKey);
            }

            $this->info("Pruned {$key}");
        }
    }

    /**
     * Objects written before ADR-099 live in the bare `backups/` prefix, where the old
     * retention counted them against the same eight slots as scheduled runs. They are
     * reported, never deleted automatically: moving them is a documented operator step.
     *
     * The predicate is the namespace, not the name: a legacy object has a perfectly valid
     * `nakhoda-Ymd-His.dump` name, which is exactly why the first version of this check
     * (parseable timestamp or not) never fired in production.
     */
    private function reportLegacyArtifacts(BackupPath $paths, BackupStore $store): void
    {
        $legacy = array_values(array_filter(
            $store->artifacts('backups'),
            fn (array $artifact) => ! $paths->isScheduled($artifact['key']),
        ));

        if ($legacy === []) {
            return;
        }

        Log::warning('backup.legacy_orphans', ['count' => count($legacy)]);

        $this->warn(count($legacy).' legacy artifact(s) outside the scheduled grammar; see docs/backup-runbook.md');
    }
}
