<?php

use App\Console\Commands\ApplySubscriptionPeriods;
use App\Console\Commands\AssertBackupFresh;
use App\Console\Commands\AssertQueueClean;
use App\Console\Commands\BackupDatabaseToR2;
use App\Console\Commands\ExpireTrials;
use App\Console\Commands\PruneCheckpoints;
use App\Console\Commands\PruneReceiptUploads;
use App\Console\Commands\ReconcilePaidSubscriptions;
use App\Console\Commands\ReconcileRecordingProcessing;
use App\Console\Commands\SweepStuckMessages;
use App\Services\PaidSubscriptionAccess;
use App\Support\SchedulerHeartbeat;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// docs/adr.md ADR-023 #7 — every 5 minutes is frequent enough that a stuck
// message doesn't sit unflagged for long, cheap enough (a single indexed
// UPDATE, usually touching zero rows) not to matter running that often.
// `messages:sweep-stuck` now exits non-zero when a row cannot be converged, so
// this marker is what makes that visible in the scheduler log rather than only
// in a warning line nobody reads.
Schedule::command(SweepStuckMessages::class)
    ->everyFiveMinutes()
    ->withoutOverlapping(2)
    ->onOneServer()
    ->onFailure(fn () => Log::error('messages.sweep_failed', ['stage' => 'scheduler']));

// ADR-091: bounded expiry and cleanup, never automatic paid regeneration.
Schedule::command(ReconcileRecordingProcessing::class)->everyMinute()->withoutOverlapping(2);

// docs/adr.md ADR-044 #9 — daily is enough; a trial doesn't need
// hour-granularity enforcement, and this keeps it out of the same
// every-five-minutes cadence as the message-sweep above.
Schedule::command(ExpireTrials::class)->daily();

// No global ledger sweep: only payments explicitly scheduled by service-date billing.
// Independent of paid expiry; stopping new enrollment must not break a paid promise.
$heartbeat = app(SchedulerHeartbeat::class);
$periods = Schedule::command(ApplySubscriptionPeriods::class, ['--apply'])->everyMinute()
    ->withoutOverlapping(2)->onOneServer()
    ->onFailure(fn () => Log::error('subscription_period.apply_failed'));

if ($heartbeat->enabled()) {
    $periods->onSuccess(fn () => $heartbeat->completed(SchedulerHeartbeat::RENEWALS));
}

// ADR-109: the first MY-day tick closes yesterday's paid coverage;
// every minute also catches up missed ticks and effective future renewals.
if (PaidSubscriptionAccess::enabled()) {
    $expiry = Schedule::command(ReconcilePaidSubscriptions::class, ['--apply'])
        ->everyMinute()
        ->timezone('Asia/Kuala_Lumpur')
        ->withoutOverlapping(2)
        ->onOneServer()
        ->onFailure(fn () => Log::error('paid_subscription_access.reconcile_failed'));
    if ($heartbeat->enabled()) {
        $expiry->onSuccess(fn () => $heartbeat->completed(SchedulerHeartbeat::EXPIRY));
    }
}

// docs/adr.md ADR-099 — the weekly off-provider copy. `failed_jobs` cannot record a
// failure here (that table is queue-owned, and a scheduled command never reaches it), so
// the failure surface is `onFailure` here plus the `backup.failed` marker the command
// writes itself.
Schedule::command(BackupDatabaseToR2::class)
    ->weeklyOn(0, '3:00')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->onFailure(fn () => Log::error('backup.failed', ['stage' => 'scheduler']));

// ADR-099 — verifying artifacts cannot prove the job is still running, and this
// scheduler has silently stopped for weeks before. Daily, so a stopped weekly job is
// visible within a day instead of at recovery time.
Schedule::command(AssertBackupFresh::class)
    ->dailyAt('07:00')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(fn () => Log::error('backup.stale', ['stage' => 'scheduler']));

// ADR-100 — checkpoint retention belongs to its own command, outside the release path. A
// deploy never prunes, so a retention defect cannot fail a release and a release cannot
// delete a recovery copy it did not create.
Schedule::command(PruneCheckpoints::class)
    ->dailyAt('07:30')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(fn () => Log::error('backup.prune_failed', ['stage' => 'scheduler']));

// A failed queue job is the one failure the application records but nobody reads:
// `failed_jobs` is worker-owned, there is no dashboard alert, and with `--tries=1` a
// job leaves exactly one row and no other trace. Daily and windowed, so historical
// rows stay quiet and a new failure becomes a durable log line within a day.
Schedule::command(AssertQueueClean::class)
    ->dailyAt('07:15')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(fn () => Log::error('queue.check_failed', ['stage' => 'scheduler']));

// ADR-095 S4 — retention for the two append-only log tables. Weekly is enough: the
// cutoffs are in days, and a late prune costs nothing an earlier one would have saved.
Schedule::command('logs:prune --apply')
    ->weeklyOn(0, '4:10')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(fn () => Log::error('logs.prune_failed', ['stage' => 'scheduler']));

// Only expired, temporary receipt uploads. Completed receipts live in a separate prefix.
Schedule::command(PruneReceiptUploads::class)
    ->hourlyAt(23)
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailure(fn () => Log::error('payment_receipt.staging_prune_failed'));

// Keep this last: reaching the end of the scheduler pass is a different signal
// from either billing command actually completing with a zero exit status.
if ($heartbeat->enabled()) {
    Schedule::call(fn () => $heartbeat->completed(SchedulerHeartbeat::TICK))
        ->name('ops:scheduler-heartbeat')->everyMinute();
}
