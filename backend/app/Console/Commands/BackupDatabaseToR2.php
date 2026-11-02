<?php

namespace App\Console\Commands;

use App\Contracts\BackupCatalog;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupRetention;
use App\Services\Backup\BackupStore;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * docs/adr.md ADR-099 — the weekly off-provider copy of production Postgres.
 *
 * The old version derived success from the `pg_dump` process and then assumed the upload
 * worked: the return of `put()` was discarded, the disk is `'throw' => false`, and the
 * local dump was deleted on the same path, so a failed upload printed "Uploaded" and
 * returned SUCCESS. This version derives success from the *artifact*: the archive must be
 * proven readable end to end, the stored object's byte count must equal the dump's, and
 * only then is the local copy removed and retention applied.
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
        BackupCatalog $catalog,
    ): int {
        $stage = 'prepare';
        $key = null;
        $localPath = null;
        $keepLocal = false;

        try {
            $connection = $catalog->configuration();
            $namespace = $this->option('manual') ? BackupPath::MANUAL : BackupPath::SCHEDULED;
            $staging = storage_path('app/backups/staging');

            if (! is_dir($staging) && ! mkdir($staging, 0700, true) && ! is_dir($staging)) {
                throw new RuntimeException('staging directory could not be created: '.$staging);
            }

            // A staged dump is a full copy of production data, including password hashes.
            umask(0077);

            $key = $paths->key($namespace, CarbonImmutable::now());

            if ($store->exists($key)) {
                throw new RuntimeException('artifact already exists and is never overwritten: '.$key);
            }

            $localPath = $staging.'/'.basename($key);

            $stage = 'dump';
            $snapshot = $catalog->open();

            if ($snapshot === null || $snapshot === '') {
                throw new RuntimeException('backup source did not export a snapshot');
            }

            $dump = Process::env($this->dumpEnv($connection))
                ->timeout(600)
                ->run($this->dumpCommand($connection, $localPath, $snapshot));

            if ($dump->failed()) {
                // A failed or timed-out dump leaves a partial file: it is never uploaded
                // and never kept, because it cannot be told apart from a complete one.
                throw new RuntimeException('pg_dump failed: '.$this->firstLine($dump->errorOutput()));
            }

            // Counts are read inside the same exported snapshot the dump is using, so the
            // manifest describes the rows this artifact actually contains.
            $stage = 'describe';
            $manifest = $catalog->describe();
            $catalog->close();

            $stage = 'verify';
            $this->proveArchive($connection, $localPath, $manifest);

            $stage = 'store';
            $bytes = $store->store($key, $localPath);

            $stage = 'manifest';
            $sha256 = (string) hash_file('sha256', $localPath);
            $store->putJson($paths->manifestKey($key), $manifest + [
                'key' => $key,
                'bytes' => $bytes,
                'sha256' => $sha256,
                'snapshot' => $snapshot,
                'created_at' => CarbonImmutable::now()->toIso8601String(),
            ]);

            $stage = 'prune';

            if (! $this->option('manual')) {
                $this->pruneScheduled($paths, $store, $retention, $key);
            }

            $this->reportLegacyArtifacts($paths, $store);
            $this->info("Stored {$key} ({$bytes} bytes, sha256 {$sha256})");

            return self::SUCCESS;
        } catch (Throwable $e) {
            // A dump that never passed verification is not evidence; a dump that did pass
            // it and failed to upload is, so that one is kept (and bounded) for inspection.
            $keepLocal = in_array($stage, ['store', 'manifest'], true);

            Log::error('backup.failed', [
                'stage' => $stage,
                'key' => $key,
                'reason' => $e->getMessage(),
            ]);

            $this->error("backup failed at {$stage}: {$e->getMessage()}");

            return self::FAILURE;
        } finally {
            $catalog->close();

            if ($localPath !== null && is_file($localPath) && ! $keepLocal) {
                @unlink($localPath);
            }

            if ($keepLocal && $localPath !== null) {
                $this->pruneStaging(dirname($localPath));
            }
        }
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<string, string>
     */
    private function dumpEnv(array $connection): array
    {
        $environment = [];

        foreach (['password' => 'PGPASSWORD', 'sslmode' => 'PGSSLMODE',
            'sslcert' => 'PGSSLCERT', 'sslkey' => 'PGSSLKEY', 'sslrootcert' => 'PGSSLROOTCERT'] as $key => $variable) {
            if (isset($connection[$key])) {
                $environment[$variable] = (string) $connection[$key];
            }
        }

        return $environment;
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<int, string>
     */
    private function dumpCommand(array $connection, string $localPath, ?string $snapshot): array
    {
        $command = [
            'pg_dump',
            '-h', (string) $connection['host'],
            '-p', (string) $connection['port'],
            '-U', (string) $connection['username'],
            '-d', (string) $connection['database'],
            '-F', 'c',
            '-f', $localPath,
        ];

        if ($snapshot !== null) {
            $command[] = '--snapshot='.$snapshot;
        }

        return $command;
    }

    /**
     * `pg_restore --list` reads the archive header and TOC only, which a dump truncated by
     * a full disk or by the 600 s timeout still passes — measured: a 60 % file lists with
     * exit 0. Reading the data section to /dev/null forces every block to be decompressed,
     * and comparing TABLE DATA entries to the snapshot's table count bounds coverage rather
     * than mere emptiness.
     *
     * @param  array<string, mixed>  $connection
     * @param  array<string, mixed>  $manifest
     */
    private function proveArchive(array $connection, string $localPath, array $manifest): void
    {
        $list = Process::timeout(120)->run(['pg_restore', '--list', $localPath]);

        if ($list->failed()) {
            throw new RuntimeException('archive table of contents could not be read: '.$this->firstLine($list->errorOutput()));
        }

        $entries = preg_match_all('/ TABLE DATA /', $list->output());
        $expected = (int) ($manifest['public_tables'] ?? 0);

        if ($entries !== $expected) {
            throw new RuntimeException("archive carries {$entries} TABLE DATA entries, the snapshot has {$expected} public tables");
        }

        $read = Process::env($this->dumpEnv($connection))
            ->timeout(300)
            ->run(['pg_restore', '--data-only', '--file', '/dev/null', $localPath]);

        if ($read->failed()) {
            throw new RuntimeException('archive data section is not readable: '.$this->firstLine($read->errorOutput()));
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

    /**
     * Kept dumps are evidence, not an archive: keep the newest two and age the rest out.
     */
    private function pruneStaging(string $directory): void
    {
        $files = glob($directory.'/*.dump') ?: [];

        if ($files === []) {
            return;
        }

        usort($files, fn (string $a, string $b) => (int) filemtime($b) <=> (int) filemtime($a));
        $cutoff = CarbonImmutable::now()->subDays(14)->getTimestamp();

        foreach (array_slice($files, 2) as $file) {
            if ((int) filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    private function firstLine(string $output): string
    {
        $line = strtok(trim($output), "\n");

        return is_string($line) ? $line : '';
    }
}
