<?php

namespace App\Console\Commands;

use App\Services\Backup\BackupPath;
use App\Services\Backup\BackupStore;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * docs/adr.md ADR-099 — verifying artifacts cannot detect a job that never ran, and this
 * repository has a recorded case of the scheduler being absent for weeks. This runs daily
 * and fails when the newest scheduled artifact is older than one schedule interval plus
 * slack, so a silent outage of the weekly job becomes a durable log line instead of an
 * eight-week gap discovered during a recovery.
 */
class AssertBackupFresh extends Command
{
    protected $signature = 'backup:assert-fresh
                            {--max-age-days=8 : Fail when the newest scheduled artifact is older than this}';

    protected $description = 'Fail when the newest scheduled R2 backup is older than the weekly schedule allows';

    public function handle(BackupStore $store): int
    {
        $maxAge = max(1, (int) $this->option('max-age-days'));

        $artifacts = array_values(array_filter(
            $store->artifacts(BackupPath::SCHEDULED),
            fn (array $artifact) => $artifact['storedAt'] !== null,
        ));

        if ($artifacts === []) {
            Log::error('backup.stale', ['reason' => 'no scheduled artifact exists']);
            $this->error('no scheduled backup artifact exists');

            return self::FAILURE;
        }

        usort($artifacts, fn (array $a, array $b) => $b['storedAt']->getTimestamp() <=> $a['storedAt']->getTimestamp());
        $newest = $artifacts[0];
        $ageDays = (int) $newest['storedAt']->diffInDays(CarbonImmutable::now());

        if ($ageDays > $maxAge) {
            Log::error('backup.stale', ['key' => $newest['key'], 'age_days' => $ageDays]);
            $this->error("newest scheduled backup is {$ageDays} days old ({$newest['key']})");

            return self::FAILURE;
        }

        $this->info("newest scheduled backup is {$ageDays} day(s) old ({$newest['key']})");

        return self::SUCCESS;
    }
}
