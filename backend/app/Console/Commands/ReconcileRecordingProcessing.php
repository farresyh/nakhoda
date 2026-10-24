<?php

namespace App\Console\Commands;

use App\Services\RecordingAnalysisLifecycle;
use Illuminate\Console\Command;

/** ADR-091: expiry/cleanup only; never dispatch or regenerate paid work. */
class ReconcileRecordingProcessing extends Command
{
    protected $signature = 'recordings:reconcile';

    protected $description = 'Recover expired owned recording attempts and retry confirmed-state audio cleanup';

    public function handle(RecordingAnalysisLifecycle $lifecycle): int
    {
        $result = $lifecycle->reconcile();
        $this->info("Recovered {$result['recovered']} attempt(s); cleaned {$result['cleaned']} audio reference(s).");

        return self::SUCCESS;
    }
}
