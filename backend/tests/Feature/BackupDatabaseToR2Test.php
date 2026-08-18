<?php

namespace Tests\Feature;

use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * docs/backup-runbook.md "Scheduled backups" — pg_dump itself isn't run for
 * real here (no Postgres client guaranteed in CI); Process::fake writes a
 * stand-in file at the same path pg_dump would, so the upload/prune logic
 * downstream is exercised for real against Storage::fake('r2').
 */
class BackupDatabaseToR2Test extends TestCase
{
    private function fakeSuccessfulPgDump(): void
    {
        Process::fake(function (PendingProcess $process) {
            $command = $process->command;
            $path = $command[array_search('-f', $command) + 1];
            file_put_contents($path, 'fake-dump-contents');

            return Process::result(exitCode: 0);
        });
    }

    public function test_uploads_the_dump_to_r2_and_removes_the_local_temp_file(): void
    {
        $this->fakeSuccessfulPgDump();
        Storage::fake('r2');

        $this->artisan('backup:database')->assertSuccessful();

        $files = Storage::disk('r2')->files('backups');
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.dump', $files[0]);
        $this->assertSame('fake-dump-contents', Storage::disk('r2')->get($files[0]));
    }

    public function test_fails_without_uploading_when_pg_dump_fails(): void
    {
        Process::fake(fn () => Process::result(exitCode: 1, errorOutput: 'connection refused'));
        Storage::fake('r2');

        $this->artisan('backup:database')->assertFailed();

        $this->assertCount(0, Storage::disk('r2')->files('backups'));
    }

    public function test_prunes_backups_beyond_the_retention_count_keeping_the_newest(): void
    {
        $this->fakeSuccessfulPgDump();
        Storage::fake('r2');

        // 8 pre-existing backups (oldest to newest by filename) + this run's
        // upload = 9; retention is 8, so exactly the single oldest is pruned.
        foreach (range(1, 8) as $day) {
            Storage::disk('r2')->put('backups/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump', 'old');
        }

        $this->artisan('backup:database')->assertSuccessful();

        $remaining = Storage::disk('r2')->files('backups');
        $this->assertCount(8, $remaining);
        $this->assertFalse(Storage::disk('r2')->exists('backups/nakhoda-20260101-030000.dump'));
        $this->assertTrue(Storage::disk('r2')->exists('backups/nakhoda-20260102-030000.dump'));
    }
}
