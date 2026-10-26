<?php

namespace Tests\Feature;

use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

/**
 * ADR-099 — the operator migration of pre-ADR-099 artifacts. The invariant under test is
 * that no artifact is ever deleted before its copy is proven, and that a legacy object
 * lands in the namespace whose retention semantics match what wrote it.
 */
class RelocateLegacyBackupsTest extends TestCase
{
    private const WEEKLY = 'backups/nakhoda-20261025-030004.dump';

    private const CHECKPOINT = 'backups/nakhoda-20261024-162204.dump';

    public function test_dry_run_reports_the_plan_and_moves_nothing(): void
    {
        $disk = $this->bindStore();
        $disk->put(self::WEEKLY, 'weekly-dump');
        $disk->put(self::CHECKPOINT, 'checkpoint-dump');

        $this->artisan('backup:relocate-legacy')
            ->expectsOutputToContain('would move '.self::WEEKLY.' -> backups/scheduled/nakhoda-20261025-030004.dump')
            ->expectsOutputToContain('would move '.self::CHECKPOINT.' -> backups/manual/nakhoda-20261024-162204.dump')
            ->assertSuccessful();

        $this->assertTrue($disk->exists(self::WEEKLY), 'a plan writes nothing');
        $this->assertTrue($disk->exists(self::CHECKPOINT));
        $this->assertFalse($disk->exists('backups/scheduled/nakhoda-20261025-030004.dump'));
        $this->assertFalse($disk->exists('backups/manual/nakhoda-20261024-162204.dump'));
    }

    public function test_apply_moves_each_artifact_to_the_namespace_that_matches_who_wrote_it(): void
    {
        $disk = $this->bindStore();
        $disk->put(self::WEEKLY, 'weekly-dump');
        $disk->put(self::CHECKPOINT, 'checkpoint-dump');

        $this->artisan('backup:relocate-legacy', ['--apply' => true])->assertSuccessful();

        $this->assertSame('weekly-dump', $disk->get('backups/scheduled/nakhoda-20261025-030004.dump'));
        $this->assertSame('checkpoint-dump', $disk->get('backups/manual/nakhoda-20261024-162204.dump'));
        $this->assertFalse($disk->exists(self::WEEKLY), 'the source is removed only after the copy is proven');
        $this->assertFalse($disk->exists(self::CHECKPOINT));
    }

    public function test_it_finishes_a_run_that_already_copied_an_object(): void
    {
        $disk = $this->bindStore();
        $disk->put(self::WEEKLY, 'weekly-dump');
        $disk->put('backups/scheduled/nakhoda-20261025-030004.dump', 'weekly-dump');

        $this->artisan('backup:relocate-legacy', ['--apply' => true])->assertSuccessful();

        $this->assertFalse($disk->exists(self::WEEKLY));
        $this->assertSame('weekly-dump', $disk->get('backups/scheduled/nakhoda-20261025-030004.dump'));
    }

    public function test_a_destination_of_a_different_size_is_an_ambiguity_and_keeps_both_copies(): void
    {
        $disk = $this->bindStore();
        $disk->put(self::WEEKLY, 'weekly-dump');
        $disk->put('backups/scheduled/nakhoda-20261025-030004.dump', 'a-different-artifact');

        $this->artisan('backup:relocate-legacy', ['--apply' => true])->assertFailed();

        $this->assertTrue($disk->exists(self::WEEKLY), 'the source is never removed on an unproven destination');
        $this->assertSame('a-different-artifact', $disk->get('backups/scheduled/nakhoda-20261025-030004.dump'));
    }

    public function test_a_copy_whose_byte_count_disagrees_leaves_the_original_where_it_was(): void
    {
        $real = Storage::fake('r2');
        $real->put(self::WEEKLY, 'weekly-dump');

        $disk = Mockery::mock($real)->makePartial();
        // The readback after the copy reports a truncated object.
        $disk->shouldReceive('size')->andReturnUsing(
            fn (string $key) => $key === 'backups/scheduled/nakhoda-20261025-030004.dump' ? 4 : strlen('weekly-dump'),
        );

        $this->bindStore($disk);

        $this->artisan('backup:relocate-legacy', ['--apply' => true])->assertFailed();

        $this->assertTrue($real->exists(self::WEEKLY), 'a truncated copy must not delete the source');
    }

    public function test_it_never_touches_artifacts_that_are_already_namespaced(): void
    {
        $disk = $this->bindStore();
        $disk->put('backups/scheduled/nakhoda-20261026-030000.dump', 'new-weekly');
        $disk->put('backups/manual/nakhoda-20261025-083032.dump', 'checkpoint');
        $disk->put(self::WEEKLY, 'weekly-dump');

        $this->artisan('backup:relocate-legacy', ['--apply' => true])->assertSuccessful();

        $this->assertSame('new-weekly', $disk->get('backups/scheduled/nakhoda-20261026-030000.dump'));
        $this->assertSame('checkpoint', $disk->get('backups/manual/nakhoda-20261025-083032.dump'));
        $this->assertFalse($disk->exists(self::WEEKLY));
    }

    public function test_an_empty_prefix_reports_nothing_to_do(): void
    {
        $this->bindStore();

        $this->artisan('backup:relocate-legacy')
            ->expectsOutputToContain('No legacy artifacts')
            ->assertSuccessful();
    }

    /**
     * The classification is only as trustworthy as the schedule it mirrors. If the weekly
     * run moves, this fails instead of silently reclassifying history as checkpoints.
     */
    public function test_the_weekly_clock_constant_agrees_with_the_schedule(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'backup:database'));

        $this->assertNotNull($event, 'the weekly backup must stay scheduled');
        $this->assertSame(
            '0 '.BackupPath::WEEKLY_HOUR.' * * '.BackupPath::WEEKLY_WEEKDAY,
            $event->expression,
        );
    }

    private function bindStore(?Filesystem $disk = null): Filesystem
    {
        $disk ??= Storage::fake('r2');
        $this->app->instance(BackupStore::class, new BackupStore($disk, $this->app->make(BackupPath::class)));

        return $disk;
    }
}
