<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * ADR-099 — the one-off operator migration the runbook describes: objects the pre-ADR-099
 * command wrote to the bare `backups/` prefix are moved into a namespace whose pruning
 * semantics are explicit.
 *
 * Copy, verify, then delete — never "move" in the filesystem sense, and never a delete
 * before the destination's byte count matches the source's. A legacy object is classified
 * by its own timestamp against the weekly run's clock: a weekly artifact belongs to
 * `scheduled/` (it is subject to retention like any other weekly dump) while an operator
 * checkpoint belongs to `manual/`, where retention never touches it. Anything that does
 * not parse is treated as a checkpoint, because the safe failure is "kept", not "pruned".
 *
 * Dry-run by default. The report is the evidence, so a plan that nobody approved cannot
 * move an object.
 */
class RelocateLegacyBackups extends Command
{
    protected $signature = 'backup:relocate-legacy
                            {--apply : perform the copy-verify-delete instead of printing the plan}';

    protected $description = 'Move pre-ADR-099 artifacts out of the bare backups/ prefix into scheduled/ or manual/';

    public function handle(BackupPath $paths, BackupStore $store): int
    {
        $apply = (bool) $this->option('apply');

        $legacy = array_values(array_filter(
            $store->artifacts(BackupPath::LEGACY),
            fn (array $artifact) => $paths->isLegacy($artifact['key']),
        ));

        if ($legacy === []) {
            $this->info('No legacy artifacts in the bare '.BackupPath::LEGACY.'/ prefix.');

            return self::SUCCESS;
        }

        $relocated = 0;
        $already = 0;
        $failed = 0;
        $bytes = 0;

        foreach ($legacy as $artifact) {
            $key = $artifact['key'];
            $destination = ($paths->isWeeklyArtifact($key) ? BackupPath::SCHEDULED : BackupPath::MANUAL)
                .'/'.basename($key);
            $kind = $paths->isWeeklyArtifact($key) ? 'weekly' : 'checkpoint';

            if (! $apply) {
                $this->line(sprintf(
                    'would move %s -> %s (%d bytes, %s)%s',
                    $key,
                    $destination,
                    $artifact['bytes'],
                    $kind,
                    $store->exists($destination) ? ' [destination already present]' : '',
                ));

                continue;
            }

            try {
                if ($store->exists($destination)) {
                    // A previous run already copied this object. Only an equal byte count
                    // proves the copy is the same artifact; anything else is an ambiguity
                    // an operator has to resolve, so the source stays where it is.
                    $existing = $store->bytesAt($destination);

                    if ($existing !== $artifact['bytes']) {
                        throw new RuntimeException("destination exists with {$existing} bytes, the source is {$artifact['bytes']}");
                    }

                    $store->delete($key);
                    $already++;
                    $this->line("already copied, removed the source: {$key}");

                    continue;
                }

                $moved = $store->relocate($key, $destination);
                $relocated++;
                $bytes += $moved;
                $this->line("moved {$key} -> {$destination} ({$moved} bytes, {$kind})");
            } catch (RuntimeException $e) {
                $failed++;
                $this->error("failed {$key}: ".$e->getMessage());
            }
        }

        if (! $apply) {
            $this->info(count($legacy).' legacy artifact(s); run with --apply to move them.');

            return self::SUCCESS;
        }

        Log::info('backup.relocated', ['relocated' => $relocated, 'already' => $already, 'failed' => $failed, 'bytes' => $bytes]);

        if ($failed > 0) {
            Log::warning('backup.relocate_failed', ['failed' => $failed]);

            $this->error("{$failed} artifact(s) could not be moved; their sources were kept.");

            return self::FAILURE;
        }

        $this->info("relocated={$relocated} already={$already} failed={$failed} bytes={$bytes}");

        return self::SUCCESS;
    }
}
