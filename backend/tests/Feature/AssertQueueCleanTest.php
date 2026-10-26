<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ADR-099's lesson applied to the queue: a recorded failure nobody reads is not
 * observability. The window is the whole design — historical rows must stay quiet, or
 * the check becomes noise and stops being trusted.
 */
class AssertQueueCleanTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_passes_when_nothing_failed_inside_the_window(): void
    {
        Log::spy();

        $this->artisan('queue:assert-clean')
            ->expectsOutputToContain('no failed jobs in the last 24h')
            ->assertSuccessful();

        Log::shouldNotHaveReceived('error');
    }

    public function test_a_failure_inside_the_window_fails_the_run_and_logs_a_marker(): void
    {
        Log::spy();
        $this->failedJob('default', 'Illuminate\Queue\MaxAttemptsExceededException: App\Jobs\TranscribeRecordingAnalysis has been attempted too many times.');

        $this->artisan('queue:assert-clean')
            ->expectsOutputToContain('1 failed job(s) in the last 24h')
            ->expectsOutputToContain('TranscribeRecordingAnalysis')
            ->assertFailed();

        Log::shouldHaveReceived('error')
            ->withArgs(fn (string $message, array $context) => $message === 'queue.failed_recent'
                && $context['count'] === 1
                && $context['by_queue'] === ['default' => 1])
            ->once();
    }

    public function test_a_historical_failure_outside_the_window_stays_quiet(): void
    {
        // The 44 rows this production queue carries are from Aug-Sep; a daily check that
        // re-reported them forever would be ignored within a week.
        Log::spy();
        $this->failedJob('default', 'Illuminate\Http\Client\RequestException: HTTP request returned status code 401', now()->subDays(9));

        $this->artisan('queue:assert-clean')
            ->expectsOutputToContain('no failed jobs in the last 24h')
            ->assertSuccessful();

        Log::shouldNotHaveReceived('error');
    }

    public function test_the_window_is_the_option_not_a_fixed_number(): void
    {
        $this->failedJob('recordings', 'RuntimeException: synthetic provider outage', now()->subHours(30));

        $this->artisan('queue:assert-clean')->assertSuccessful();
        $this->artisan('queue:assert-clean', ['--hours' => 48])
            ->expectsOutputToContain('1 failed job(s) in the last 48h')
            ->assertFailed();
    }

    public function test_it_reports_each_queue_and_exception_head_without_payloads(): void
    {
        // Identical failures aggregate (the 41 legacy transcription rows collapse to one
        // line); genuinely different ones stay separate, because "2 × something" is not
        // more useful than naming both.
        $this->failedJob('default', 'RuntimeException: synthetic a');
        $this->failedJob('default', 'RuntimeException: synthetic a');
        $this->failedJob('recordings', 'RuntimeException: synthetic c');

        $this->artisan('queue:assert-clean')
            ->expectsOutputToContain('3 failed job(s) in the last 24h')
            ->expectsOutputToContain('2 × RuntimeException: synthetic a')
            ->expectsOutputToContain('1 × RuntimeException: synthetic c')
            ->expectsOutputToContain('queue=default count=2')
            ->expectsOutputToContain('queue=recordings count=1')
            ->assertFailed();
    }

    public function test_the_check_is_scheduled_daily_and_carries_a_scheduler_marker(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'queue:assert-clean'));

        $this->assertNotNull($event, 'a failure surface nobody runs is not a failure surface');
        $this->assertSame('15 7 * * *', $event->expression);

        // Laravel implements onFailure() as a then()-callback that inspects the exit code,
        // so the marker lives in afterCallbacks. Asserting it here keeps "the scheduler
        // path is silent" from becoming a code-review-only claim.
        $callbacks = (new \ReflectionProperty($event, 'afterCallbacks'))->getValue($event);
        $this->assertNotEmpty($callbacks, 'the scheduler path needs its own marker');
    }

    private function failedJob(string $queue, string $exception, ?\DateTimeInterface $at = null): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => $queue,
            'payload' => '{}',
            'exception' => $exception."\n#0 /synthetic/frame.php(1): synthetic()",
            'failed_at' => $at ?? now(),
        ]);
    }
}
