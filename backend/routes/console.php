<?php

use App\Console\Commands\BackupDatabaseToR2;
use App\Console\Commands\ExpireTrials;
use App\Console\Commands\ReconcileRecordingProcessing;
use App\Console\Commands\SweepStuckMessages;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// docs/adr.md ADR-023 #7 — every 5 minutes is frequent enough that a stuck
// message doesn't sit unflagged for long, cheap enough (a single indexed
// UPDATE, usually touching zero rows) not to matter running that often.
Schedule::command(SweepStuckMessages::class)->everyFiveMinutes()->withoutOverlapping(2)->onOneServer();

// ADR-091: bounded expiry and cleanup, never automatic paid regeneration.
Schedule::command(ReconcileRecordingProcessing::class)->everyMinute()->withoutOverlapping(2);

// docs/adr.md ADR-044 #9 — daily is enough; a trial doesn't need
// hour-granularity enforcement, and this keeps it out of the same
// every-five-minutes cadence as the message-sweep above.
Schedule::command(ExpireTrials::class)->daily();

// docs/backup-runbook.md "Scheduled backups" — off-provider copy of DO
// Managed Postgres's own daily backups. Sunday 3am: low-traffic window,
// doesn't collide with SweepStuckMessages/ExpireTrials.
Schedule::command(BackupDatabaseToR2::class)->weeklyOn(0, '3:00');
