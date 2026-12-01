<?php

namespace Tests\Integration;

use App\Jobs\TranscribeRecordingAnalysis;
use App\Models\Organization;
use App\Models\RecordingAnalysis;
use App\Models\User;
use App\Services\RecordingAnalysisLifecycle;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/** Real PostgreSQL commits and independent PHP workers; never RefreshDatabase transactions. */
final class RecordingConcurrencyTest extends TestCase
{
    private $app;

    private User $agent;

    private string $root;

    private array $children = [];

    protected function setUp(): void
    {
        require_once __DIR__.'/../Support/recording-bootstrap.php';
        $this->app = recordingBoot();
        recordingAssertDatabaseIdentity();
        Artisan::call('migrate:fresh', ['--force' => true]);
        Schema::create('recording_test_provider_calls', function ($table) {
            $table->id();
            $table->integer('process_id');
        });
        Queue::connection('recordings')->clear('recordings');
        $org = Organization::factory()->create(['monthly_roleplay_quota' => 1]);
        $this->agent = User::factory()->create(['organization_id' => $org->id, 'role' => 'agent', 'status' => 'active']);
        $this->root = recordingTestRoot();
        foreach (glob($this->root.'/barrier-*') as $file) {
            unlink($file);
        }
        $this->manifest([]);
    }

    protected function tearDown(): void
    {
        foreach ($this->children as $process) {
            if ($process->isRunning()) {
                $process->stop(1);
            }
        }
        if ($this->app) {
            $this->app->flush();
        }
        HandleExceptions::flushState($this);
        parent::tearDown();
    }

    private function manifest(array $records, string $mode = 'success'): void
    {
        file_put_contents($this->root.'/manifest.json', json_encode([
            'agent_ids' => [$this->agent->id], 'recording_ids' => $records, 'mode' => $mode,
        ], JSON_THROW_ON_ERROR));
    }

    private function recording(string $status = 'uploaded'): RecordingAnalysis
    {
        return RecordingAnalysis::factory()->create([
            'organization_id' => $this->agent->organization_id, 'agent_id' => $this->agent->id,
            'label' => 'Integration synthetic only', 'status' => $status,
            'object_key' => 'recording-analyses/'.$this->agent->organization_id.'/'.$this->agent->id.'/synthetic.wav',
            'processing_token' => (string) Str::uuid(), 'processing_expires_at' => now()->addHour(),
            'transcript' => $status === 'ready_for_review' ? 'Synthetic transcript' : null,
        ]);
    }

    private function race(string $command, array $arguments): array
    {
        $go = $this->root.'/barrier-go';
        @unlink($go);
        $processes = [];
        foreach ($arguments as $index => $argument) {
            $ready = $this->root.'/barrier-ready-'.$index;
            @unlink($ready);
            $process = new Process([PHP_BINARY, __DIR__.'/../Support/recording-process.php',
                $command, (string) $argument, (string) $index]);
            $process->setTimeout(25);
            $process->start();
            $processes[] = $process;
            $this->children[] = $process;
        }
        $until = microtime(true) + 15;
        do {
            clearstatcache();
            $readyCount = count(glob($this->root.'/barrier-ready-*'));
            if ($readyCount === count($processes)) {
                break;
            }
            foreach ($processes as $process) {
                if (! $process->isRunning()) {
                    $this->fail('Child failed before barrier: '.$process->getOutput().$process->getErrorOutput());
                }
            }
            usleep(10000);
        } while (microtime(true) < $until);
        $this->assertSame(count($processes), $readyCount, 'Every independent process must reach the barrier.');
        touch($go);
        $results = [];
        foreach ($processes as $process) {
            $process->wait();
            $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
            $results[] = json_decode(trim($process->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        }
        $this->assertCount(count($processes), array_unique(array_column($results, 'pid')));

        return $results;
    }

    public function test_competing_confirmation_returns_one_id_and_one_real_redis_job_at_quota(): void
    {
        $results = $this->race('confirm', ['same', 'same', 'same', 'same']);
        $this->assertSame([200, 200, 200, 201], tap(array_column($results, 'status'), fn (&$values) => sort($values)));
        $this->assertCount(1, array_unique(array_column($results, 'id')));
        $this->assertSame(1, RecordingAnalysis::count());
        $this->assertSame(1, Queue::connection('recordings')->size('recordings'));
    }

    public function test_competing_distinct_uploads_cannot_oversubscribe_organization_quota(): void
    {
        $results = $this->race('confirm', ['first', 'second']);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([201, 422], $statuses);
        $this->assertSame(1, RecordingAnalysis::count());
        $this->assertSame(1, Queue::connection('recordings')->size('recordings'));
    }

    public function test_competing_transcription_claims_have_one_winner(): void
    {
        $recording = $this->recording();
        $this->manifest([$recording->id]);
        $results = $this->race('claim', array_fill(0, 4, $recording->id));
        $this->assertSame(1, count(array_filter(array_column($results, 'won'))));
        $this->assertSame('transcribing', $recording->fresh()->status);
    }

    public function test_preloaded_analysis_claims_and_stale_completion_are_fenced(): void
    {
        $recording = $this->recording('ready_for_review');
        $this->manifest([$recording->id]);
        $results = $this->race('analysis', [$recording->id, $recording->id]);
        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([200, 409], $statuses);
        $current = $recording->fresh();
        $this->assertSame(1, $current->analysis_version);
        $stale = array_values(array_filter($results, fn ($result) => $result['status'] === 409))[0];
        try {
            app(RecordingAnalysisLifecycle::class)->finishAnalysis($recording, $stale['token'], 1,
                ['analysis_summary' => 'Stale report', 'analysis_moments' => []]);
            $this->fail('Stale process completed another owner.');
        } catch (HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertNull($recording->fresh()->analysis_summary);
    }

    public function test_bounded_cleanup_reaches_unattempted_audio_before_saturated_overdue_retries(): void
    {
        $overdue = [];
        for ($i = 0; $i < 100; $i++) {
            $recording = $this->recording('failed');
            $recording->update([
                'object_key' => "synthetic/overdue-{$i}.wav",
                // Reverse ID order so the retry group must use its oldest due date.
                'audio_cleanup_after' => now()->subHours($i + 1),
            ]);
            $overdue[] = $recording->fresh();
        }
        $unattempted = [];
        for ($i = 0; $i < 5; $i++) {
            $recording = $this->recording('failed');
            $recording->update(['object_key' => "synthetic/new-{$i}.wav", 'audio_cleanup_after' => null]);
            Storage::disk('r2')->put($recording->object_key, 'RIFF synthetic cleanup bytes only');
            $unattempted[] = $recording;
        }

        $local = Storage::disk('r2');
        $disk = new class($local->getDriver(), $local->getAdapter(), $local->getConfig()) extends FilesystemAdapter
        {
            public int $timeout = 5;

            public array $attempts = [];

            public function delete($paths)
            {
                $this->attempts[] = ['key' => $paths, 'timeout' => $this->timeout];
                if (str_starts_with($paths, 'synthetic/overdue-')) {
                    sleep($this->timeout); // Local-only failure consumes the real per-I/O budget.

                    return false;
                }

                return parent::delete($paths);
            }
        };
        $lifecycle = new class($disk) extends RecordingAnalysisLifecycle
        {
            public function __construct(private FilesystemAdapter $disk) {}

            public function audioDisk(int $timeout = 30): FilesystemAdapter
            {
                $this->disk->timeout = $timeout;

                return $this->disk;
            }
        };

        $before = now();
        $started = microtime(true);
        $result = $lifecycle->reconcile();
        $elapsed = microtime(true) - $started;
        $after = now();

        $this->assertSame(5, $result['cleaned'], 'Unattempted audio must progress within one bounded sweep despite 100 overdue slow failures.');
        $this->assertSame(0, $result['recovered']);
        $this->assertGreaterThanOrEqual(18, $elapsed, 'Slow failures must exhaust the unchanged sweep budget.');
        $this->assertLessThan(23, $elapsed, 'Cleanup must not drain the entire slow retry backlog in one sweep.');
        $keys = array_column($disk->attempts, 'key');
        $this->assertSame(array_map(fn ($row) => $row->object_key, $unattempted), array_slice($keys, 0, 5));
        $retried = array_slice($keys, 5);
        $this->assertGreaterThanOrEqual(3, count($retried));
        $this->assertLessThanOrEqual(4, count($retried));
        $this->assertSame(array_slice(array_reverse(array_map(fn ($row) => $row->object_key, $overdue)), 0, count($retried)), $retried);
        foreach ($disk->attempts as $attempt) {
            $this->assertGreaterThanOrEqual(1, $attempt['timeout']);
            $this->assertLessThanOrEqual(5, $attempt['timeout']);
        }
        foreach ($unattempted as $recording) {
            $this->assertFalse($local->exists($recording->object_key));
            $this->assertNull($recording->fresh()->object_key);
        }
        foreach ($overdue as $recording) {
            $current = $recording->fresh();
            $this->assertSame($recording->object_key, $current->object_key);
            if (in_array($recording->object_key, $retried, true)) {
                $this->assertTrue($current->audio_cleanup_after->betweenIncluded($before->copy()->addSeconds(300), $after->copy()->addSeconds(300)));
            } else {
                $this->assertTrue($current->audio_cleanup_after->equalTo($recording->audio_cleanup_after));
            }
        }
        $this->assertSame(0, DB::table('recording_test_provider_calls')->count());
        $this->assertSame(0, Queue::connection('recordings')->size('recordings'));
    }

    public function test_two_real_redis_workers_enter_fake_provider_once_and_cleanup_local_audio(): void
    {
        $recording = $this->recording();
        $this->manifest([$recording->id]);
        $key = $recording->object_key;
        Storage::disk('r2')->put($key, 'RIFF synthetic test bytes only');
        Queue::connection('recordings')->push(new TranscribeRecordingAnalysis($recording));
        Queue::connection('recordings')->push(new TranscribeRecordingAnalysis($recording));
        $results = $this->race('worker', [0, 0]);
        $this->assertSame([1, 1], array_column($results, 'processed'));
        $this->assertLessThan(min(array_column($results, 'finished_at')), max(array_column($results, 'started_at')),
            'Real worker job execution intervals must overlap.');
        $this->assertSame(1, DB::table('recording_test_provider_calls')->count());
        $this->assertSame('ready_for_review', $recording->fresh()->status);
        $this->assertSame('Synthetic provider transcript', $recording->fresh()->transcript);
        $this->assertNull($recording->fresh()->object_key);
        $this->assertFalse(Storage::disk('r2')->exists($key));
        $this->assertSame(0, Queue::connection('recordings')->size('recordings'));
    }

    public function test_linux_pcntl_timeout_then_compressed_expiry_never_reenters_provider(): void
    {
        $this->assertTrue(extension_loaded('pcntl'), 'This integration test must run on Linux with PCNTL, not skip.');
        $recording = $this->recording();
        $this->manifest([$recording->id], 'timeout');
        $key = $recording->object_key;
        Storage::disk('r2')->put($key, 'RIFF synthetic timeout bytes only');
        $job = new TranscribeRecordingAnalysis($recording);
        $job->timeout = 1; // Serialized test-only hard timeout; production policy remains unchanged.
        Queue::connection('recordings')->push($job);
        $process = new Process([PHP_BINARY, __DIR__.'/../Support/recording-process.php', 'worker-timeout', '0', '0']);
        $process->setTimeout(15);
        $this->children[] = $process;
        try {
            $process->run();
            $this->fail('The real daemon must hard-kill its timed-out job.');
        } catch (ProcessSignaledException $exception) {
            $this->assertTrue($process->hasBeenSignaled());
            $this->assertSame(SIGKILL, $process->getTermSignal());
        }
        $this->assertSame(1, DB::table('recording_test_provider_calls')->count());
        $this->assertSame('transcribing', $recording->fresh()->status);
        $this->assertTrue(Storage::disk('r2')->exists($key));
        sleep(3); // Fake provider alone compresses persisted lease to two seconds.
        $outcome = app(RecordingAnalysisLifecycle::class)->reconcile();
        $this->assertSame(1, $outcome['recovered']);
        $this->assertSame('failed', $recording->fresh()->status);
        $this->assertNull($recording->fresh()->object_key);
        $this->assertFalse(Storage::disk('r2')->exists($key));
        Queue::connection('recordings')->push(new TranscribeRecordingAnalysis($recording->fresh()));
        $this->race('worker', [0]);
        $this->assertSame(1, DB::table('recording_test_provider_calls')->count());
        $this->assertSame(0, app(RecordingAnalysisLifecycle::class)->reconcile()['recovered']);
    }
}
