<?php

namespace Tests\Feature;

use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * ADR-099 decision 7 — verifying artifacts cannot prove the job is still running. This is
 * the assertion that turns a stopped weekly job into a durable log line instead of an
 * eight-week gap discovered during a recovery.
 */
class AssertBackupFreshTest extends TestCase
{
    public function test_it_passes_when_the_newest_scheduled_artifact_is_recent(): void
    {
        $this->bindStore([
            now()->subDays(2)->format('Ymd-His'),
            now()->subDays(9)->format('Ymd-His'),
        ]);

        $this->artisan('backup:assert-fresh')->assertSuccessful();
    }

    public function test_it_fails_when_the_newest_artifact_is_older_than_the_schedule_allows(): void
    {
        Log::spy();
        $this->bindStore([now()->subDays(21)->format('Ymd-His')]);

        $this->artisan('backup:assert-fresh')->assertFailed();

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context) => $message === 'backup.stale' && $context['age_days'] === 21)
            ->once();
    }

    public function test_it_fails_when_no_scheduled_artifact_exists_at_all(): void
    {
        Log::spy();
        $this->bindStore([]);

        $this->artisan('backup:assert-fresh')->assertFailed();

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message) => $message === 'backup.stale')
            ->once();
    }

    public function test_it_ignores_manual_checkpoints_when_deciding_freshness(): void
    {
        // A history full of manual checkpoints is not a scheduled backup history.
        Log::spy();
        $disk = $this->bindStore([]);
        $disk->put(BackupPath::MANUAL.'/nakhoda-'.now()->format('Ymd-His').'.dump', 'manual');

        $this->artisan('backup:assert-fresh')->assertFailed();
    }

    /**
     * @param  array<int, string>  $dates
     */
    private function bindStore(array $dates): Filesystem
    {
        $disk = Storage::fake('r2');

        foreach ($dates as $date) {
            $disk->put(BackupPath::SCHEDULED."/nakhoda-{$date}.dump", 'dump');
        }

        $this->app->instance(BackupStore::class, new BackupStore($disk, $this->app->make(BackupPath::class)));

        return $disk;
    }
}
