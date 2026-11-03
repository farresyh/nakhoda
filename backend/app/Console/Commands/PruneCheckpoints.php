<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupFailed;
use App\Services\Backup\BackupLock;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupRetention;
use App\Services\Backup\BackupStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * docs/adr.md ADR-100 decision 7 — checkpoint retention is its own command, outside the
 * release path. A deploy never prunes: a retention defect must not be able to fail a
 * release, and a release must not be able to delete a recovery copy it did not create.
 *
 * It still takes the same mutex as every other backup entry point, because "delete" is a
 * write. That serialises it against a release; it does not make it part of one.
 */
class PruneCheckpoints extends Command
{
    protected $signature = 'backup:prune-checkpoints';

    protected $description = 'Age out the oldest pre-migration checkpoints, keeping the configured number of pair artifacts';

    public function handle(
        BackupPath $paths,
        BackupStore $store,
        BackupRetention $retention,
        BackupLock $lock,
    ): int {
        $handle = null;

        try {
            $handle = $lock->acquire();

            $plan = $retention->plan(
                $store->artifacts(BackupPath::PRE_MIGRATION),
                (int) config('backup.checkpoint_retention'),
            );

            foreach ($plan as $key) {
                $store->delete($key);

                $manifestKey = $paths->manifestKey($key);

                if ($store->exists($manifestKey)) {
                    $store->delete($manifestKey);
                }
            }

            $this->info('Pruned '.count($plan).' checkpoint(s)');

            return self::SUCCESS;
        } catch (Throwable $e) {
            $stage = $e instanceof BackupFailed ? $e->stage : 'prune';

            Log::error('backup.prune_failed', [
                'stage' => $stage,
                'reason' => $e->getMessage(),
            ]);

            $this->error('checkpoint pruning failed at '.$stage.': '.$e->getMessage());

            return self::FAILURE;
        } finally {
            if ($handle !== null) {
                $lock->release($handle);
            }
        }
    }
}
