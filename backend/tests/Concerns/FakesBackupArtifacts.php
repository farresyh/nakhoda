<?php

namespace Tests\Concerns;

use App\Contracts\BackupCatalog;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

/**
 * The artifact write path is exercised through three seams: the catalog (what the database
 * contained at dump time), the store (the off-provider disk) and the process facade (the
 * pg_dump / pg_restore subprocesses). Nothing else is faked, so a test that passes here
 * describes the real command rather than a stand-in for it.
 */
trait FakesBackupArtifacts
{
    private const DUMP_CONTENTS = 'fake-dump-contents';

    private const LIST_OUTPUT = ";\n; Archive created at 2026-10-26 03:00:00\n;\n"
        ."1; 1259 16385 TABLE public users postgres\n"
        ."2; 0 0 TABLE DATA public users postgres\n"
        ."3; 0 0 TABLE DATA public messages postgres\n";

    private function bindCatalog(?array $connection = null): void
    {
        $manifest = [
            'tables' => ['messages' => 3, 'users' => 1],
            'public_tables' => 2,
            'extensions' => ['plpgsql' => '1.0', 'vector' => '0.8.6'],
            'indexes' => 4,
            'constraints' => ['p' => 2],
        ];

        $this->app->instance(BackupCatalog::class, new class($manifest, $connection ?? DB::connection('pgsql')->getConfig()) implements BackupCatalog
        {
            public bool $closed = false;

            public ?string $snapshot = '00000003-0000001F-1';

            public function __construct(private array $manifest, private array $connection) {}

            public function configuration(): array
            {
                return $this->connection;
            }

            public function open(): ?string
            {
                return $this->snapshot;
            }

            public function describe(): array
            {
                return $this->manifest;
            }

            public function close(): void
            {
                $this->closed = true;
            }
        });
    }

    private function bindStore(?Filesystem $disk = null): Filesystem
    {
        $disk ??= Storage::fake('r2');
        $this->app->instance(BackupStore::class, new BackupStore($disk, $this->app->make(BackupPath::class)));

        return $disk;
    }

    private function fakeProcesses(?string $listOutput = null, bool $dataReadable = true, bool $dumpOk = true, ?\Closure $beforeValidation = null, ?\Closure $onDump = null): void
    {
        $listOutput ??= self::LIST_OUTPUT;

        Process::fake(function (PendingProcess $process) use ($listOutput, $dataReadable, $dumpOk, $beforeValidation, $onDump) {
            $command = $process->command;

            if (($command[0] ?? '') === 'pg_dump') {
                if (! $dumpOk) {
                    return Process::result(exitCode: 1, errorOutput: 'connection refused');
                }

                $target = $command[array_search('-f', $command) + 1];
                $onDump?->__invoke($target);
                file_put_contents($target, self::DUMP_CONTENTS);

                return Process::result(exitCode: 0);
            }

            if (in_array('--list', $command, true)) {
                $beforeValidation?->__invoke();

                return Process::result(exitCode: 0, output: $listOutput);
            }

            if (in_array('--data-only', $command, true)) {
                return $dataReadable
                    ? Process::result(exitCode: 0)
                    : Process::result(exitCode: 1, errorOutput: 'pg_restore: error: could not read from input file: end of file');
            }

            return Process::result(exitCode: 0);
        });
    }

    private function cleanStaging(): void
    {
        foreach (glob(storage_path('app/backups/staging/*')) ?: [] as $file) {
            if (is_dir($file)) {
                foreach (glob($file.'/*') ?: [] as $nested) {
                    @unlink($nested);
                }

                @rmdir($file);

                continue;
            }

            @unlink($file);
        }
    }
}
