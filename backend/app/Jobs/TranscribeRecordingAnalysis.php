<?php

namespace App\Jobs;

use App\Models\RecordingAnalysis;
use App\Services\ElevenLabsTranscriptionService;
use App\Services\RecordingAnalysisLifecycle;
use App\Support\RecordingProcessingPolicy as Policy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * docs/adr.md ADR-040 #6/#7/#9, provider per ADR-086 — fetches the uploaded
 * audio from R2, splits and transcribes it (ElevenLabsTranscriptionService Scribe v2 with speaker diarization),
 * stitches the transcript with [Ejen] and [Klien] labels, then lands on ready_for_review.
 */
class TranscribeRecordingAnalysis implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    // A 90-minute recording chunked into ~9 segments, each a real transcription
    // call plus the ffmpeg split itself, needs real headroom over the default 60s.
    public int $timeout = Policy::JOB_SECONDS;

    public bool $failOnTimeout = true;

    private readonly ?string $attemptToken;

    public function __construct(private readonly RecordingAnalysis $recordingAnalysis)
    {
        $this->attemptToken = $recordingAnalysis->processing_token;
        $connection = config('queue.recording_connection', 'recordings');
        $settings = config("queue.connections.{$connection}", []);
        if (($settings['driver'] ?? null) !== 'sync'
            && (! in_array($settings['driver'] ?? null, ['redis', 'database'], true)
                || ($settings['retry_after'] ?? 0) < Policy::RESERVATION_SECONDS)) {
            throw new \LogicException('The recording queue requires an isolated reservation of at least '.Policy::RESERVATION_SECONDS.' seconds.');
        }
        $this->onConnection($connection);
        $this->onQueue('recordings');
    }

    public function handle(ElevenLabsTranscriptionService $transcription, RecordingAnalysisLifecycle $lifecycle): void
    {
        $token = $this->attemptToken ?? null;
        if (! $token || ! ($recording = $lifecycle->claimTranscription($this->recordingAnalysis, $token))) {
            return;
        }

        @ini_set('memory_limit', '512M');
        $deadline = microtime(true) + Policy::WORK_SECONDS;
        $localPath = null;
        try {
            $localPath = $this->downloadFromR2($recording->object_key, $lifecycle, $deadline);
            $text = $transcription->transcribeLongRecording($localPath, $recording->organization, $deadline);
            if (trim($text) === '' || microtime(true) >= $deadline) {
                throw new RuntimeException('Recording transcription returned no usable text or exceeded its budget.');
            }
            $lifecycle->finishTranscription($recording, $token, $text);
        } catch (Throwable $exception) {
            $lifecycle->failTranscription($recording, $token);
            // Never persist raw provider response bodies in queue diagnostics.
            throw new RuntimeException('Recording transcription failed: '.$exception::class);
        } finally {
            if ($localPath) {
                @unlink($localPath);
            }
        }
    }

    private function downloadFromR2(string $objectKey, RecordingAnalysisLifecycle $lifecycle, float $deadline): string
    {
        $remaining = (int) floor($deadline - microtime(true));
        if ($remaining < 1) {
            throw new RuntimeException('Recording processing budget exhausted.');
        }
        $localPath = sys_get_temp_dir().'/'.Str::uuid().'-'.basename($objectKey);
        $readStream = null;
        $writeStream = null;
        $downloaded = false;
        try {
            $readStream = $lifecycle->audioDisk(min(60, $remaining))->readStream($objectKey);
            if (! is_resource($readStream)) {
                throw new RuntimeException('Recording audio could not be read.');
            }
            $writeStream = fopen($localPath, 'xb');
            if (! is_resource($writeStream) || stream_copy_to_stream($readStream, $writeStream) === false) {
                throw new RuntimeException('Recording audio could not be downloaded.');
            }

            $downloaded = true;

            return $localPath;
        } finally {
            if (is_resource($writeStream)) {
                fclose($writeStream);
            }
            if (is_resource($readStream)) {
                fclose($readStream);
            }
            if (! $downloaded) {
                @unlink($localPath);
            }
        }
    }

    /** ADR-091: diagnostic only; expiry recovery owns hard-termination state. */
    public function failed(Throwable $exception): void
    {
        // Reconstructed/duplicate failed delivery is not the active owner.
        // The scheduled expiry reconciler handles hard process termination.
        Log::warning('Recording queue delivery failed', [
            'recording_id' => $this->recordingAnalysis->id,
            'exception_class' => $exception::class,
        ]);
    }
}
