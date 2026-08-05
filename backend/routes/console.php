<?php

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
Schedule::command(SweepStuckMessages::class)->everyFiveMinutes();
