<?php

namespace Tests\Feature;

use App\Contracts\BackupCatalog;
use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * ADR-099 — the write path derives its success from the artifact, not from the dump step.
 * Every test below fails against the previous command, which discarded `put()`'s return,
 * deleted the local dump, printed "Uploaded" and returned SUCCESS.
 */
class BackupDatabaseToR2Test extends TestCase
{
    private const DUMP_CONTENTS = 'fake-dump-contents';

    private const LIST_OUTPUT = ";\n; Archive created at 2026-10-26 03:00:00\n;\n"
        ."1; 1259 16385 TABLE public users postgres\n"
        ."2; 0 0 TABLE DATA public users postgres\n"
        ."3; 0 0 TABLE DATA public messages postgres\n";

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanStaging();
        $this->bindCatalog();
    }

    protected function tearDown(): void
    {
        $this->cleanStaging();

        parent::tearDown();
    }

    public function test_it_stores_a_verified_artifact_with_its_manifest(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses();

        $this->artisan('backup:database')->assertSuccessful();

        $keys = array_values(array_filter(
            $disk->files(BackupPath::SCHEDULED),
            fn (string $key) => str_ends_with($key, '.dump'),
        ));

        $this->assertCount(1, $keys, 'one artifact per run');
        $this->assertStringEndsWith('.dump', $keys[0]);
        $this->assertSame(self::DUMP_CONTENTS, $disk->get($keys[0]));

        $manifest = json_decode($disk->get($keys[0].'.json'), true);

        $this->assertSame($keys[0], $manifest['key']);
        $this->assertSame(strlen(self::DUMP_CONTENTS), $manifest['bytes']);
        $this->assertSame(hash('sha256', self::DUMP_CONTENTS), $manifest['sha256']);
        $this->assertSame(2, $manifest['public_tables']);
        $this->assertSame(['messages' => 3, 'users' => 1], $manifest['tables']);
        $this->assertSame('00000003-0000001F-1', $manifest['snapshot']);

        // The local copy is only removed once the artifact is proven.
        $this->assertSame([], glob(storage_path('app/backups/staging/*.dump')) ?: []);
    }

    public function test_it_fails_and_keeps_the_local_dump_when_the_stored_object_is_the_wrong_size(): void
    {
        // Upload claims success; the readback disagrees. This is the class the old command
        // could not see, because it trusted put()'s side effects and never read back.
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturnFalse();
        $disk->shouldReceive('put')->andReturnTrue();
        $disk->shouldReceive('size')->andReturn(5);
        $disk->shouldReceive('files')->andReturn([]);
        $disk->shouldReceive('delete')->andReturnTrue();

        Log::spy();
        $this->bindStore($disk);
        $this->fakeProcesses();

        $this->artisan('backup:database')->assertFailed();

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context) => $message === 'backup.failed' && $context['stage'] === 'store')
            ->once();

        $this->assertCount(1, glob(storage_path('app/backups/staging/*.dump')) ?: [], 'a proven dump is kept as evidence');
    }

    public function test_it_fails_when_the_upload_raises(): void
    {
        $disk = Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturnFalse();
        $disk->shouldReceive('put')->andThrow(new \RuntimeException('connection reset'));
        $disk->shouldReceive('files')->andReturn([]);

        $this->bindStore($disk);
        $this->fakeProcesses();

        $this->artisan('backup:database')->assertFailed();

        $this->assertCount(1, glob(storage_path('app/backups/staging/*.dump')) ?: []);
    }

    public function test_it_never_uploads_an_archive_whose_data_section_is_unreadable(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses(dataReadable: false);

        $this->artisan('backup:database')->assertFailed();

        $this->assertSame([], $disk->files(BackupPath::SCHEDULED));
        // A partial archive is not evidence: it is deleted, not retained.
        $this->assertSame([], glob(storage_path('app/backups/staging/*.dump')) ?: []);
    }

    public function test_it_never_uploads_an_archive_that_covers_fewer_tables_than_the_snapshot(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses(listOutput: "1; 1259 16385 TABLE public users postgres\n2; 0 0 TABLE DATA public users postgres\n");

        $this->artisan('backup:database')->assertFailed();

        $this->assertSame([], $disk->files(BackupPath::SCHEDULED));
    }

    public function test_it_removes_a_partial_dump_and_uploads_nothing_when_pg_dump_fails(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses(dumpOk: false);

        $this->artisan('backup:database')->assertFailed();

        $this->assertSame([], $disk->files(BackupPath::SCHEDULED));
        $this->assertSame([], glob(storage_path('app/backups/staging/*.dump')) ?: []);
    }

    public function test_it_prunes_to_the_retention_count_and_never_the_artifact_it_just_wrote(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 8) as $day) {
            $key = 'backups/scheduled/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump';
            $disk->put($key, 'old');
            $disk->put($key.'.json', '{"old":true}');
        }

        $this->fakeProcesses();

        $this->artisan('backup:database')->assertSuccessful();

        $remaining = $disk->files(BackupPath::SCHEDULED);
        $artifacts = array_values(array_filter($remaining, fn (string $key) => str_ends_with($key, '.dump')));

        $this->assertCount(8, $artifacts, 'retention count is preserved');
        $this->assertFalse($disk->exists('backups/scheduled/nakhoda-20260101-030000.dump'));
        $this->assertFalse($disk->exists('backups/scheduled/nakhoda-20260101-030000.dump.json'), 'the manifest follows its artifact');
        $this->assertTrue($disk->exists('backups/scheduled/nakhoda-20260102-030000.dump'));
    }

    public function test_it_refuses_to_overwrite_an_artifact_with_the_same_key(): void
    {
        CarbonImmutable::setTestNow('2026-10-26 03:00:00');

        $disk = $this->bindStore();
        $this->fakeProcesses();

        $this->artisan('backup:database')->assertSuccessful();
        $this->artisan('backup:database')->assertFailed();

        $this->assertCount(1, array_filter(
            $disk->files(BackupPath::SCHEDULED),
            fn (string $key) => str_ends_with($key, '.dump'),
        ));
    }

    public function test_a_manual_checkpoint_goes_to_its_own_namespace_and_is_not_pruned(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 8) as $day) {
            $disk->put(
                'backups/scheduled/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump',
                'old',
            );
        }

        $this->fakeProcesses();

        $this->artisan('backup:database', ['--manual' => true])->assertSuccessful();

        $this->assertCount(1, array_filter(
            $disk->files(BackupPath::MANUAL),
            fn (string $key) => str_ends_with($key, '.dump'),
        ));
        $this->assertTrue($disk->exists('backups/scheduled/nakhoda-20260101-030000.dump'), 'a manual run never prunes');
    }

    public function test_it_fails_the_run_when_a_prune_delete_returns_false(): void
    {
        $real = Storage::fake('r2');

        foreach (range(1, 8) as $day) {
            $real->put(
                'backups/scheduled/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump',
                'old',
            );
        }

        $disk = Mockery::mock($real)->makePartial();
        $disk->shouldReceive('delete')->andReturnFalse();

        $this->bindStore($disk);
        $this->fakeProcesses();

        // The upload and the manifest succeed; the prune must not report success it did not have.
        $this->artisan('backup:database')->assertFailed();
    }

    public function test_it_reports_objects_left_in_the_old_root_prefix(): void
    {
        // Written before ADR-099, so the name is valid but the namespace is the old one.
        $disk = $this->bindStore();
        $disk->put('backups/nakhoda-20261025-083032.dump', 'old-artifact');
        $this->fakeProcesses();

        $this->artisan('backup:database')
            ->expectsOutputToContain('1 legacy artifact(s) outside the scheduled grammar')
            ->assertSuccessful();

        // Reported, never deleted automatically.
        $this->assertTrue($disk->exists('backups/nakhoda-20261025-083032.dump'));
    }

    public function test_it_does_not_call_a_scheduled_artifact_legacy(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 2) as $day) {
            $disk->put(
                'backups/scheduled/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump',
                'old',
            );
        }

        $this->fakeProcesses();

        $this->artisan('backup:database')
            ->doesntExpectOutputToContain('legacy artifact')
            ->assertSuccessful();
    }

    private function bindCatalog(): void
    {
        $manifest = [
            'tables' => ['messages' => 3, 'users' => 1],
            'public_tables' => 2,
            'extensions' => ['plpgsql' => '1.0', 'vector' => '0.8.6'],
            'indexes' => 4,
            'constraints' => ['p' => 2],
        ];

        $this->app->instance(BackupCatalog::class, new class($manifest) implements BackupCatalog
        {
            public function __construct(private array $manifest) {}

            public function open(): ?string
            {
                return '00000003-0000001F-1';
            }

            public function describe(): array
            {
                return $this->manifest;
            }

            public function close(): void {}
        });
    }

    private function bindStore(?Filesystem $disk = null): Filesystem
    {
        $disk ??= Storage::fake('r2');
        $this->app->instance(BackupStore::class, new BackupStore($disk, $this->app->make(BackupPath::class)));

        return $disk;
    }

    private function fakeProcesses(?string $listOutput = null, bool $dataReadable = true, bool $dumpOk = true): void
    {
        $listOutput ??= self::LIST_OUTPUT;

        Process::fake(function (PendingProcess $process) use ($listOutput, $dataReadable, $dumpOk) {
            $command = $process->command;

            if (($command[0] ?? '') === 'pg_dump') {
                if (! $dumpOk) {
                    return Process::result(exitCode: 1, errorOutput: 'connection refused');
                }

                file_put_contents($command[array_search('-f', $command) + 1], self::DUMP_CONTENTS);

                return Process::result(exitCode: 0);
            }

            if (in_array('--list', $command, true)) {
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
            @unlink($file);
        }
    }
}
