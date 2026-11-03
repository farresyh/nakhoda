<?php

namespace Tests\Feature;

use App\Contracts\PendingMigrations;
use App\Services\Backup\BackupLock;
use App\Services\Backup\BackupPath;
use Carbon\CarbonImmutable;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Tests\Concerns\FakesBackupArtifacts;
use Tests\TestCase;

/**
 * ADR-100 — the deployment gate. These tests fail against main because no gate exists:
 * the deploy script runs `migrate --force` with no verified restore point in front of it.
 *
 * The gate owns three things and nothing else: it refuses to run beside another backup,
 * it writes one verified checkpoint into its own namespace, and it exits non-zero when
 * that checkpoint cannot be proved so the release stops before the schema moves.
 */
class BackupPreMigrationTest extends TestCase
{
    use FakesBackupArtifacts;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanStaging();
        $this->bindCatalog();
        $this->bindPending(true);
        $this->forgetLock();
    }

    protected function tearDown(): void
    {
        $this->cleanStaging();
        $this->forgetLock();

        parent::tearDown();
    }

    public function test_no_pending_migration_writes_no_checkpoint(): void
    {
        $this->bindPending(false);
        $disk = $this->bindStore();
        Process::fake();

        $this->artisan('backup:pre-migration')
            ->expectsOutputToContain('no pending migrations')
            ->assertSuccessful();

        Process::assertNothingRan();
        $this->assertSame([], $disk->allFiles(), 'a release that changes no schema must not spend an artifact');
    }

    public function test_it_writes_one_verified_checkpoint_before_the_migration_runs(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses();

        $this->artisan('backup:pre-migration')->assertSuccessful();

        $keys = array_values(array_filter(
            $disk->files(BackupPath::PRE_MIGRATION),
            fn (string $key) => str_ends_with($key, '.dump'),
        ));

        $this->assertCount(1, $keys, 'one checkpoint per release');
        $this->assertSame(self::DUMP_CONTENTS, $disk->get($keys[0]));

        $manifest = json_decode($disk->get($keys[0].'.json'), true);

        $this->assertSame($keys[0], $manifest['key']);
        $this->assertSame(hash('sha256', self::DUMP_CONTENTS), $manifest['sha256']);
        $this->assertSame(2, $manifest['public_tables']);

        $this->assertSame([], glob(storage_path('app/backups/staging/*/*.dump')) ?: [],
            'the local copy is removed once the artifact is proven');
    }

    public function test_the_release_log_carries_the_checkpoint_identity(): void
    {
        CarbonImmutable::setTestNow('2026-11-03 03:00:00');

        $this->bindStore();
        $this->fakeProcesses();

        $sha = hash('sha256', self::DUMP_CONTENTS);
        $expected = 'Checkpoint backups/pre-migration/nakhoda-20261103-030000.dump (18 bytes, sha256 '.$sha.')';

        $this->artisan('backup:pre-migration')
            ->expectsOutputToContain($expected)
            ->assertSuccessful();
    }

    public function test_it_fails_closed_when_the_archive_cannot_be_proven(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses(dataReadable: false);

        Log::spy();

        $this->artisan('backup:pre-migration')->assertFailed();

        $this->assertSame([], $disk->files(BackupPath::PRE_MIGRATION),
            'an unproven archive is never a restore point');

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context) => $message === 'backup.failed'
                && ($context['stage'] ?? null) === 'verify')
            ->once();
    }

    public function test_a_second_concurrent_run_refuses_the_lock(): void
    {
        $disk = $this->bindStore();
        $this->fakeProcesses();

        $held = app(BackupLock::class)->acquire();

        try {
            Log::spy();

            $this->artisan('backup:pre-migration')->assertFailed();

            $this->assertSame([], $disk->allFiles(), 'the run that lost the lock writes nothing');

            Log::shouldHaveReceived('error')
                ->withArgs(fn (string $message, array $context) => $message === 'backup.failed'
                    && ($context['stage'] ?? null) === 'lock')
                ->once();
        } finally {
            app(BackupLock::class)->release($held);
        }
    }

    public function test_the_gate_never_prunes_any_namespace(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 8) as $day) {
            $scheduled = 'backups/scheduled/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump';
            $disk->put($scheduled, 'old');
            $disk->put($scheduled.'.json', '{"old":true}');

            $checkpoint = 'backups/pre-migration/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump';
            $disk->put($checkpoint, 'old');
        }

        $this->fakeProcesses();

        $this->artisan('backup:pre-migration')->assertSuccessful();

        $this->assertCount(8, array_filter($disk->files(BackupPath::SCHEDULED), fn (string $k) => str_ends_with($k, '.dump')),
            'a release must not delete the weekly recovery copies');
        $this->assertCount(9, array_filter($disk->files(BackupPath::PRE_MIGRATION), fn (string $k) => str_ends_with($k, '.dump')),
            'pruning a checkpoint is a cleanup decision, never a side effect of a release');
    }

    public function test_the_gate_bounds_the_dump_with_its_deadline(): void
    {
        $this->bindStore();
        $this->fakeProcesses();

        $this->artisan('backup:pre-migration')->assertSuccessful();

        Process::assertRan(function (PendingProcess $process) {
            return ($process->command[0] ?? '') === 'pg_dump'
                && $process->timeout !== null
                && $process->timeout <= config('backup.gate_deadline_seconds');
        });
    }

    public function test_the_gate_and_the_weekly_run_never_share_a_staging_file(): void
    {
        // Both runs land on the same second, so their keys differ by namespace only. The
        // old command derived the local filename from basename($key), which meant the two
        // runs wrote the same file under app/backups/staging and a concurrent pair would
        // truncate each other's dump.
        CarbonImmutable::setTestNow('2026-11-03 03:00:00');

        $disk = $this->bindStore();
        $dumps = [];
        $this->fakeProcesses(onDump: function (string $path) use (&$dumps) {
            $dumps[] = $path;
        });

        $this->artisan('backup:database')->assertSuccessful();
        $this->artisan('backup:pre-migration')->assertSuccessful();

        $this->assertCount(2, $dumps);
        $this->assertNotSame($dumps[0], $dumps[1], 'one key must not own the staging path of another entry point');

        $this->assertCount(1, array_filter($disk->files(BackupPath::SCHEDULED), fn (string $k) => str_ends_with($k, '.dump')));
        $this->assertCount(1, array_filter($disk->files(BackupPath::PRE_MIGRATION), fn (string $k) => str_ends_with($k, '.dump')));
    }

    private function bindPending(bool $pending): void
    {
        $this->app->instance(PendingMigrations::class, new class($pending) implements PendingMigrations
        {
            public function __construct(private bool $pending) {}

            public function hasPending(): bool
            {
                return $this->pending;
            }
        });
    }

    private function forgetLock(): void
    {
        $path = config('backup.lock_path');

        if (is_string($path) && is_file($path)) {
            @unlink($path);
        }
    }
}
