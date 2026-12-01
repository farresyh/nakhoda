<?php

use App\Models\Organization;
use App\Services\ElevenLabsTranscriptionService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/../../vendor/autoload.php';
require_once __DIR__.'/recording-guard.php';

function recordingTestRoot(): string
{
    $root = getenv('NAKHODA_RECORDING_TEST_ROOT');
    if (! is_string($root) || ! str_starts_with($root, '/tmp/nakhoda-recording-audit-')) {
        throw new RuntimeException('Unsafe recording integration temporary root.');
    }
    if (! is_dir($root)) {
        mkdir($root, 0700, true);
    }

    return $root;
}

function recordingAssertDatabaseIdentity(): void
{
    $identity = DB::selectOne('select current_database() as name');
    if ($identity->name !== 'nakhoda_recording_test') {
        throw new RuntimeException('Unsafe recording integration database identity.');
    }
}

function recordingBoot(): Application
{
    recordingAssertEnvironment(getenv());
    $base = dirname(__DIR__, 2);
    if ((is_file($base.'/.env') && filesize($base.'/.env') > 0)
        || is_file($base.'/bootstrap/cache/config.php')) {
        throw new RuntimeException('Refusing dotenv/config cache; use a sanitized disposable backend copy.');
    }
    $app = require $base.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $root = recordingTestRoot();
    config(['filesystems.disks.r2' => ['driver' => 'local', 'root' => $root.'/audio', 'throw' => true],
        'queue.recording_connection' => 'recordings', 'queue.connections.recordings.block_for' => 1,
        'logging.default' => 'null']);
    Storage::forgetDisk('r2');
    Http::preventStrayRequests();
    recordingAssertDatabaseIdentity();
    $app->bind(ElevenLabsTranscriptionService::class, fn () => new class extends ElevenLabsTranscriptionService
    {
        public function transcribeLongRecording(string $absolutePath, ?Organization $organization = null, ?float $deadline = null): string
        {
            if (! is_file($absolutePath) || ! str_starts_with(file_get_contents($absolutePath), 'RIFF synthetic')) {
                throw new RuntimeException('Fake provider refuses non-synthetic media.');
            }
            DB::table('recording_test_provider_calls')->insert(['process_id' => getmypid()]);
            $manifest = json_decode(file_get_contents(recordingTestRoot().'/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
            if ($manifest['mode'] === 'timeout') {
                // Test-only compressed lease. Exercise real PCNTL death + reconciler,
                // without waiting the production 1860-second lease.
                DB::table('recording_analyses')->whereIn('id', $manifest['recording_ids'])
                    ->update(['processing_expires_at' => now()->addSeconds(2)]);
                sleep(10);
            } else {
                usleep(1500000); // Ensure duplicate delivery overlaps the provider.
            }

            return 'Synthetic provider transcript';
        }
    });

    return $app;
}
