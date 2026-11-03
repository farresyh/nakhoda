<?php

namespace Tests\Feature;

use App\Services\Backup\BackupLock;
use App\Services\Backup\BackupPath;
use Illuminate\Console\Scheduling\Schedule;
use Tests\Concerns\FakesBackupArtifacts;
use Tests\TestCase;

/**
 * ADR-100 decision 7 — checkpoints are pruned by their own scheduled command, outside the
 * release path, so a retention bug can never fail a deploy and a deploy can never delete a
 * recovery copy it did not create.
 */
class PruneCheckpointsTest extends TestCase
{
    use FakesBackupArtifacts;

    public function test_it_keeps_the_newest_checkpoints_and_nothing_else(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 11) as $day) {
            $key = 'backups/pre-migration/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump';
            $disk->put($key, 'dump');
            $disk->put($key.'.json', '{"manifest":true}');
        }

        $this->artisan('backup:prune-checkpoints')->assertSuccessful();

        $remaining = array_values(array_filter(
            $disk->files(BackupPath::PRE_MIGRATION),
            fn (string $key) => str_ends_with($key, '.dump'),
        ));

        $this->assertCount(8, $remaining);
        $this->assertFalse($disk->exists('backups/pre-migration/nakhoda-20260101-030000.dump'));
        $this->assertFalse($disk->exists('backups/pre-migration/nakhoda-20260101-030000.dump.json'),
            'the manifest follows its artifact');
        $this->assertTrue($disk->exists('backups/pre-migration/nakhoda-20260111-030000.dump'),
            'the newest checkpoint survives');
    }

    public function test_it_never_touches_the_scheduled_or_manual_namespaces(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 11) as $day) {
            $stamp = 'nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump';
            $disk->put(BackupPath::SCHEDULED.'/'.$stamp, 'dump');
            $disk->put(BackupPath::MANUAL.'/'.$stamp, 'dump');
            $disk->put(BackupPath::PRE_MIGRATION.'/'.$stamp, 'dump');
        }

        $this->artisan('backup:prune-checkpoints')->assertSuccessful();

        $this->assertCount(11, $disk->files(BackupPath::SCHEDULED), 'weekly retention is owned by the weekly run');
        $this->assertCount(11, $disk->files(BackupPath::MANUAL), 'operator checkpoints are never pruned');
    }

    public function test_it_reports_how_many_it_pruned(): void
    {
        $disk = $this->bindStore();

        foreach (range(1, 10) as $day) {
            $disk->put(
                'backups/pre-migration/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump',
                'dump',
            );
        }

        $this->artisan('backup:prune-checkpoints')
            ->expectsOutputToContain('Pruned 2')
            ->assertSuccessful();
    }

    public function test_it_refuses_to_delete_while_a_backup_run_holds_the_lock(): void
    {
        $disk = $this->bindStore();
        $keys = [];

        foreach (range(1, 10) as $day) {
            $key = 'backups/pre-migration/nakhoda-202601'.str_pad((string) $day, 2, '0', STR_PAD_LEFT).'-030000.dump';
            $disk->put($key, 'dump');
            $keys[] = $key;
        }

        $held = app(BackupLock::class)->acquire();

        try {
            $this->artisan('backup:prune-checkpoints')->assertFailed();

            foreach ($keys as $key) {
                $this->assertTrue($disk->exists($key), 'a prune that could not take the mutex deletes nothing');
            }
        } finally {
            app(BackupLock::class)->release($held);
        }
    }

    public function test_the_cleanup_is_scheduled_daily_and_carries_a_scheduler_marker(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'backup:prune-checkpoints'));

        $this->assertNotNull($event, 'retention nobody runs is unbounded growth with extra steps');
        $this->assertSame('30 7 * * *', $event->expression);

        $callbacks = (new \ReflectionProperty($event, 'afterCallbacks'))->getValue($event);
        $this->assertNotEmpty($callbacks, 'the cleanup needs its own failure marker');
    }
}
