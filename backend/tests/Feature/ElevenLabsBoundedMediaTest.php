<?php

namespace Tests\Feature;

use App\Services\ElevenLabsTranscriptionService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * ADR-101: the whole recording is transcribed in one request, so the budget,
 * cleanup and fail-closed guarantees are asserted against a single paid call.
 *
 * Converted from the previous chunk-oriented suite: the split cases are gone with
 * the split itself, and the ones whose subject was "every chunk ..." now assert
 * the same guarantee on the one request that exists.
 */
class ElevenLabsBoundedMediaTest extends TestCase
{
    private string $source;

    private array $outputs = [];

    private ?\Closure $mediaObserver = null;

    private ?\Closure $providerHandler = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.elevenlabs.key' => 'synthetic-test-key']);
        Http::preventStrayRequests();
        Http::fake(['api.elevenlabs.io/v1/speech-to-text' => function ($request, array $options) {
            return $this->providerHandler
                ? ($this->providerHandler)($request, $options)
                : Http::response($this->syntheticTranscript());
        }]);
        Process::preventStrayProcesses();
        $this->source = tempnam(sys_get_temp_dir(), 'bounded-source-');
        file_put_contents($this->source, 'synthetic audio, not a customer recording');
    }

    protected function tearDown(): void
    {
        @unlink($this->source);
        foreach ($this->outputs as $output) {
            @unlink($output);
        }
        parent::tearDown();
    }

    /**
     * A provider response must carry a role, otherwise the service fails closed.
     */
    private function syntheticTranscript(): array
    {
        return [
            'text' => 'Synthetic transcript',
            'words' => [
                ['text' => 'Synthetic', 'speaker_id' => 'agent'],
                ['text' => 'transcript', 'speaker_id' => 'agent'],
            ],
        ];
    }

    private function fakeMedia(string $duration, int $count = 1, string $outcome = 'success'): void
    {
        Process::fake(function (PendingProcess $process) use ($duration, $count, $outcome) {
            if ($this->mediaObserver) {
                ($this->mediaObserver)($process);
            }
            if ($process->command[0] === 'ffprobe') {
                return Process::result(output: $duration);
            }

            $path = $process->command[array_key_last($process->command)];
            for ($index = 0; $index < $count; $index++) {
                file_put_contents($path, 'synthetic prepared audio');
                $this->outputs[] = $path;
            }

            if ($outcome === 'throw') {
                throw new RuntimeException('Synthetic process exception');
            }

            return Process::result(errorOutput: 'sensitive media diagnostic', exitCode: $outcome === 'failure' ? 1 : 0);
        });
    }

    public static function failedConversions(): array
    {
        return [
            'mono unsuccessful' => ['600', 'failure', 1],
            'mono exception' => ['1', 'throw', 1],
            'mono missing output' => ['600', 'success', 0],
        ];
    }

    #[DataProvider('failedConversions')]
    public function test_failed_conversion_throws_and_cleans_partial_outputs(string $duration, string $outcome, int $count): void
    {
        $this->fakeMedia($duration, $count, $outcome);
        $caught = false;
        try {
            (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source);
        } catch (RuntimeException $exception) {
            $caught = true;
            $this->assertStringNotContainsString('sensitive media diagnostic', $exception->getMessage());
        }

        $this->assertTrue($caught, 'Failed conversion must not silently upload the original.');
        foreach ($this->outputs as $output) {
            $this->assertFileDoesNotExist($output);
        }
        $this->assertFileExists($this->source);
        Http::assertNothingSent();
    }

    public function test_a_twenty_minute_recording_is_sent_in_one_request(): void
    {
        // The 600s split used to re-derive who speaker_0 was for every segment.
        $this->fakeMedia('1230');
        $commands = [];
        $this->mediaObserver = function (PendingProcess $process) use (&$commands) {
            $commands[] = $process->command;
        };

        (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source);

        Http::assertSentCount(1);
        foreach ($commands as $command) {
            $this->assertNotContains('segment', $command, 'The recording must not be split.');
        }
        $this->assertSame(1, count(array_filter($commands, fn (array $command) => $command[0] === 'ffmpeg')));
    }

    public static function invalidDeadlines(): array
    {
        return ['expired' => [-1.0], 'too little subprocess budget' => [0.25], 'not finite' => [INF], 'not a number' => [NAN]];
    }

    #[DataProvider('invalidDeadlines')]
    public function test_unusable_deadline_stops_before_any_media_or_paid_work(float $offset): void
    {
        $this->fakeMedia('1');

        try {
            (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source, null, microtime(true) + $offset);
            $this->fail('Unusable budget must not start work.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('budget', $exception->getMessage());
        }

        Process::assertNothingRan();
        Http::assertNothingSent();
    }

    public function test_every_io_timeout_is_capped_by_the_same_remaining_budget(): void
    {
        $this->fakeMedia('1230');
        $deadline = microtime(true) + 5;
        $processTimeouts = [];
        $httpOptions = [];
        $this->mediaObserver = function (PendingProcess $process) use (&$processTimeouts) {
            $processTimeouts[] = $process->timeout;
        };
        $this->providerHandler = function ($request, array $options) use (&$httpOptions) {
            $httpOptions[] = $options;

            return Http::response($this->syntheticTranscript());
        };

        $result = (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source, null, $deadline);

        $this->assertSame('[Ejen]: Synthetic transcript', $result);
        $this->assertCount(2, $processTimeouts);
        foreach ($processTimeouts as $timeout) {
            $this->assertGreaterThan(0, $timeout);
            $this->assertLessThanOrEqual(4, $timeout);
        }
        $this->assertCount(1, $httpOptions);
        foreach ($httpOptions as $options) {
            $this->assertGreaterThan(0, $options['timeout']);
            $this->assertLessThanOrEqual(4, $options['timeout']);
            $this->assertGreaterThan(0, $options['connect_timeout']);
            $this->assertLessThanOrEqual($options['timeout'], $options['connect_timeout']);
        }
        foreach ($this->outputs as $output) {
            $this->assertFileDoesNotExist($output);
        }
        $this->assertFileExists($this->source);
        Http::assertSentCount(1);
    }

    public function test_private_provider_call_caps_http_timeout_and_connect_timeout(): void
    {
        $this->providerHandler = function ($request, array $options) {
            $this->assertLessThanOrEqual(4, $options['timeout']);
            $this->assertLessThanOrEqual(4, $options['connect_timeout']);

            return Http::response($this->syntheticTranscript());
        };
        $method = new \ReflectionMethod(ElevenLabsTranscriptionService::class, 'transcribeRecording');
        $this->assertSame('[Ejen]: Synthetic transcript', $method->invoke(
            new ElevenLabsTranscriptionService,
            $this->source,
            'synthetic-key',
            null,
            microtime(true) + 5
        ));
    }

    public function test_late_final_provider_result_is_not_returned_and_the_prepared_file_is_cleaned(): void
    {
        $this->fakeMedia('1230');
        $this->providerHandler = function () {
            usleep(1600000);

            return Http::response(['text' => 'Late transcript', 'words' => [
                ['text' => 'Late', 'speaker_id' => 'agent'],
            ]]);
        };

        try {
            (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source, null, microtime(true) + 1.5);
            $this->fail('Late result must be discarded.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('budget', $exception->getMessage());
        }

        Http::assertSentCount(1);
        foreach ($this->outputs as $output) {
            $this->assertFileDoesNotExist($output);
        }
        $this->assertFileExists($this->source);
    }

    public static function preprocessingStages(): array
    {
        return [
            'probe' => ['probeDuration', '1', 'ffprobe'],
            'mono' => ['transcodeMonoMp3', '600', 'ffmpeg'],
        ];
    }

    #[DataProvider('preprocessingStages')]
    public function test_preprocessing_stage_rechecks_budget_before_returning_output(string $method, string $duration, string $slowCommand): void
    {
        $this->fakeMedia($duration);
        $this->mediaObserver = function (PendingProcess $process) use ($slowCommand) {
            if ($process->command[0] === $slowCommand) {
                usleep(1600000);
            }
        };

        try {
            (new \ReflectionMethod(ElevenLabsTranscriptionService::class, $method))
                ->invoke(new ElevenLabsTranscriptionService, $this->source, microtime(true) + 1.5);
            $this->fail('Late preprocessing result must be discarded.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('budget', $exception->getMessage());
        }

        foreach ($this->outputs as $output) {
            $this->assertFileDoesNotExist($output);
        }
        Http::assertNothingSent();
    }

    public static function providerFailures(): array
    {
        return ['rate limited' => [429], 'server failed' => [500], 'connection failed' => [0]];
    }

    #[DataProvider('providerFailures')]
    public function test_provider_failure_is_never_retried_and_cleans_the_prepared_file(int $status): void
    {
        $this->fakeMedia('1230');
        $calls = 0;
        $this->providerHandler = function () use ($status, &$calls) {
            $calls++;
            if ($status === 0) {
                throw new ConnectionException('Synthetic connection failure');
            }

            return Http::response([], $status);
        };
        $caught = null;
        try {
            (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source);
        } catch (HttpClientException $exception) {
            $caught = $exception;
        }

        $this->assertNotNull($caught);
        $this->assertSame(1, $calls, 'A paid request must not be automatically retried.');
        foreach ($this->outputs as $output) {
            $this->assertFileDoesNotExist($output);
        }
        $this->assertFileExists($this->source);
    }

    public function test_provider_contract_preserves_scribe_v2_diarization_roles_and_event_tagging(): void
    {
        $this->fakeMedia('1');
        $this->providerHandler = function ($request) {
            $this->assertSame('https://api.elevenlabs.io/v1/speech-to-text', $request->url());
            $this->assertTrue($request->hasHeader('xi-api-key', 'synthetic-test-key'));
            $this->assertTrue($request->isMultipart());
            $body = $request->body();
            foreach (['model_id', 'scribe_v2', 'diarize', 'tag_audio_events', 'detect_speaker_roles', 'language_code', 'keyterms'] as $part) {
                $this->assertStringContainsString($part, $body);
            }

            return Http::response(['words' => [
                ['text' => 'Salam', 'speaker_id' => 'customer'],
                ['text' => 'Ya', 'speaker_id' => 'agent'],
            ]]);
        };

        $this->assertSame("[Klien]: Salam\n\n[Ejen]: Ya", (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source));
        Http::assertSentCount(1);
    }

    public static function invalidDurations(): array
    {
        return [
            'probe failed' => ['600', 1],
            'missing duration' => ['', 0],
            'unknown duration' => ['N/A', 0],
            'zero' => ['0', 0],
            'negative' => ['-1', 0],
            'overflow' => ['1e309', 0],
        ];
    }

    #[DataProvider('invalidDurations')]
    public function test_unknown_or_invalid_duration_fails_closed(string $duration, int $exitCode): void
    {
        Process::fake(fn (PendingProcess $process) => Process::result(output: $duration, exitCode: $exitCode));

        try {
            (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source);
            $this->fail('Unknown duration must not reach transcription.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Unable to establish recording duration.', $exception->getMessage());
        }

        Process::assertNotRan(fn (PendingProcess $process) => $process->command[0] === 'ffmpeg');
        Http::assertNothingSent();
    }

    public function test_actual_duration_above_ninety_minutes_stops_before_conversion_or_provider(): void
    {
        Process::fake(function (PendingProcess $process) {
            return Process::result(output: $process->command[0] === 'ffprobe' ? '5400.01' : '');
        });

        try {
            (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source);
            $this->fail('Overlong media must be rejected.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('90 minutes', $exception->getMessage());
        }

        Process::assertRanTimes(fn (PendingProcess $process) => $process->command[0] === 'ffprobe', 1);
        Process::assertNotRan(fn (PendingProcess $process) => $process->command[0] === 'ffmpeg');
        Http::assertNothingSent();
        $this->assertFileExists($this->source);
    }

    public function test_a_response_without_roles_is_not_persisted_as_a_transcript(): void
    {
        $this->fakeMedia('1230');
        $this->providerHandler = fn () => Http::response([
            'text' => 'Salam',
            'words' => [['text' => 'Salam', 'speaker_id' => 'speaker_0']],
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no agent/customer speaker roles');

        (new ElevenLabsTranscriptionService)->transcribeLongRecording($this->source);
    }
}
