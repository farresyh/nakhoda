<?php

namespace App\Services\Backup;

use App\Contracts\BackupCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * ADR-100 decision 1 — the one producer of a verified artifact.
 *
 * Before this class the whole sequence lived inside `backup:database`, which meant a second
 * caller (the deployment gate) could only reuse it by inheriting that command's retention
 * and namespace policy. Here the sequence is one thing that returns a receipt, and the
 * policy — which namespace, whether to prune, what the deadline is — stays with the caller.
 *
 * Success is still derived from the artifact, never from the dump step (ADR-099): the
 * archive must be proven readable end to end, the stored object's byte count must equal the
 * dump's, and only then is the local copy removed. Nothing is uploaded before it passes,
 * because a partial archive cannot be told apart from a complete one after the fact.
 */
final class BackupArtifactCreator
{
    /** A slow database should fail the stage, not silently hold the deployment window. */
    private const DUMP_TIMEOUT = 600;

    private const LIST_TIMEOUT = 120;

    private const READ_TIMEOUT = 300;

    /** Kept dumps are evidence, not an archive: newest two, and only while recent. */
    private const KEPT_DUMPS = 2;

    private const KEPT_DUMP_DAYS = 14;

    public function __construct(
        private BackupPath $paths,
        private BackupStore $store,
        private BackupCatalog $catalog,
        private string $stagingRoot,
    ) {}

    /**
     * @param  int|null  $deadlineSeconds  a total budget for every stage, or null for none
     */
    public function create(string $namespace, ?int $deadlineSeconds = null): BackupReceipt
    {
        $started = microtime(true);
        $stage = 'prepare';
        $attemptDir = null;
        $localPath = null;
        $keepLocal = false;

        try {
            $this->ensureStagingRoot();

            // A staged dump is a full copy of production data, including password hashes.
            umask(0077);

            $key = $this->paths->key($namespace, CarbonImmutable::now());

            if ($this->store->exists($key)) {
                throw new BackupFailed($stage, 'artifact already exists and is never overwritten: '.$key);
            }

            $attemptDir = $this->attemptDirectory($namespace);
            $localPath = $attemptDir.'/'.basename($key);

            $stage = 'dump';
            $connection = $this->catalog->configuration();
            $snapshot = $this->catalog->open();

            if ($snapshot === null || $snapshot === '') {
                throw new BackupFailed($stage, 'backup source did not export a snapshot');
            }

            $dump = Process::env($this->dumpEnv($connection))
                ->timeout($this->stageTimeout($stage, self::DUMP_TIMEOUT, $deadlineSeconds, $started))
                ->run($this->dumpCommand($connection, $localPath, $snapshot));

            if ($dump->failed()) {
                // A failed or timed-out dump leaves a partial file: it is never uploaded
                // and never kept, because it cannot be told apart from a complete one.
                throw new BackupFailed($stage, 'pg_dump failed: '.$this->firstLine($dump->errorOutput()));
            }

            // Counts are read inside the same exported snapshot the dump is using, so the
            // manifest describes the rows this artifact actually contains.
            $stage = 'describe';
            $manifest = $this->catalog->describe();
            $this->catalog->close();

            $stage = 'verify';
            $this->proveArchive($connection, $localPath, $manifest, $deadlineSeconds, $started);

            $stage = 'store';
            $bytes = $this->store->store($key, $localPath);

            $stage = 'manifest';
            $sha256 = (string) hash_file('sha256', $localPath);
            $this->store->putJson($this->paths->manifestKey($key), $manifest + [
                'key' => $key,
                'bytes' => $bytes,
                'sha256' => $sha256,
                'snapshot' => $snapshot,
                'created_at' => CarbonImmutable::now()->toIso8601String(),
            ]);

            return new BackupReceipt($key, $this->paths->manifestKey($key), $bytes, $sha256, $snapshot);
        } catch (BackupFailed $e) {
            // A dump that never passed verification is not evidence; a dump that did pass
            // it and failed to upload is, so that one is kept (and bounded) for inspection.
            $keepLocal = in_array($e->stage, ['store', 'manifest'], true);

            throw $e;
        } catch (Throwable $e) {
            $keepLocal = in_array($stage, ['store', 'manifest'], true);

            throw new BackupFailed($stage, $e->getMessage(), $e);
        } finally {
            $this->catalog->close();

            if ($localPath !== null && is_file($localPath) && ! $keepLocal) {
                @unlink($localPath);
            }

            if ($attemptDir !== null && is_dir($attemptDir) && ! $keepLocal) {
                @rmdir($attemptDir);
            }

            if ($keepLocal) {
                $this->pruneStaging();
            }
        }
    }

    private function ensureStagingRoot(): void
    {
        if (! is_dir($this->stagingRoot) && ! mkdir($this->stagingRoot, 0700, true) && ! is_dir($this->stagingRoot)) {
            throw new BackupFailed('prepare', 'staging directory could not be created: '.$this->stagingRoot);
        }
    }

    /**
     * A private directory per attempt. The key alone is not enough: two entry points can
     * mint the same second and their keys differ only by namespace, so a shared basename
     * put both runs on one local file.
     */
    private function attemptDirectory(string $namespace): string
    {
        $slug = trim(str_replace('/', '-', $namespace), '-');
        $directory = $this->stagingRoot.'/'.$slug.'-'.bin2hex(random_bytes(4));

        if (! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new BackupFailed('prepare', 'attempt directory could not be created: '.$directory);
        }

        return $directory;
    }

    /**
     * One budget for the whole attempt: every stage gets the smaller of its own ceiling and
     * what is left, and a stage that starts with nothing left fails the run instead of
     * starting work the deployment window cannot afford.
     */
    private function stageTimeout(string $stage, int $cap, ?int $deadlineSeconds, float $started): int
    {
        if ($deadlineSeconds === null) {
            return $cap;
        }

        $left = (int) floor($deadlineSeconds - (microtime(true) - $started));

        if ($left <= 0) {
            throw new BackupFailed($stage, "the {$deadlineSeconds}s checkpoint budget was exhausted before this stage");
        }

        return max(1, min($cap, $left));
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
     * a full disk or by the dump timeout still passes — measured: a 60 % file lists with
     * exit 0. Reading the data section to /dev/null forces every block to be decompressed,
     * and comparing TABLE DATA entries to the snapshot's table count bounds coverage rather
     * than mere emptiness.
     *
     * @param  array<string, mixed>  $connection
     * @param  array<string, mixed>  $manifest
     */
    private function proveArchive(
        array $connection,
        string $localPath,
        array $manifest,
        ?int $deadlineSeconds,
        float $started,
    ): void {
        $list = Process::timeout($this->stageTimeout('verify', self::LIST_TIMEOUT, $deadlineSeconds, $started))
            ->run(['pg_restore', '--list', $localPath]);

        if ($list->failed()) {
            throw new BackupFailed('verify', 'archive table of contents could not be read: '.$this->firstLine($list->errorOutput()));
        }

        $entries = preg_match_all('/ TABLE DATA /', $list->output());
        $expected = (int) ($manifest['public_tables'] ?? 0);

        if ($entries !== $expected) {
            throw new BackupFailed('verify', "archive carries {$entries} TABLE DATA entries, the snapshot has {$expected} public tables");
        }

        $read = Process::env($this->dumpEnv($connection))
            ->timeout($this->stageTimeout('verify', self::READ_TIMEOUT, $deadlineSeconds, $started))
            ->run(['pg_restore', '--data-only', '--file', '/dev/null', $localPath]);

        if ($read->failed()) {
            throw new BackupFailed('verify', 'archive data section is not readable: '.$this->firstLine($read->errorOutput()));
        }
    }

    /**
     * Kept dumps are evidence, not an archive: keep the newest two and age the rest out.
     */
    private function pruneStaging(): void
    {
        $files = glob($this->stagingRoot.'/*/*.dump') ?: [];

        if ($files === []) {
            return;
        }

        usort($files, fn (string $a, string $b) => (int) filemtime($b) <=> (int) filemtime($a));
        $cutoff = CarbonImmutable::now()->subDays(self::KEPT_DUMP_DAYS)->getTimestamp();

        foreach (array_slice($files, self::KEPT_DUMPS) as $file) {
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
