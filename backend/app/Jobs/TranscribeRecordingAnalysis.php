<?php

namespace App\Jobs;

use App\Models\RecordingAnalysis;
use App\Services\ElevenLabsTranscriptionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * docs/adr.md ADR-040 #6/#7/#9, provider per ADR-086 — fetches the uploaded
 * audio from R2, splits and transcribes it (ElevenLabsTranscriptionService Scribe v2 with speaker diarization),
 * stitches the transcript with [Ejen] and [Klien] labels, then lands on ready_for_review.
 */
class TranscribeRecordingAnalysis implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    // A 90-minute recording chunked into ~9 segments, each a real transcription
    // call plus the ffmpeg split itself, needs real headroom over the default 60s.
    public int $timeout = 1800;

    public function __construct(private readonly RecordingAnalysis $recordingAnalysis) {}

    public function handle(ElevenLabsTranscriptionService $transcription): void
    {
        @ini_set('memory_limit', '512M');

        $recording = $this->recordingAnalysis->fresh();
        if (! $recording || empty($recording->object_key) || in_array($recording->status, ['ready_for_review', 'analyzing', 'completed'], true)) {
            return;
        }

        $recording->update(['status' => 'transcribing']);

        $localPath = $this->downloadFromR2($recording->object_key);

        try {
            $text = $transcription->transcribeLongRecording($localPath, $recording->organization);
        } finally {
            @unlink($localPath);
        }

        $recording->update(['status' => 'ready_for_review', 'transcript' => $text, 'error_message' => null]);
        $this->discardAudio($recording);
    }

    private function downloadFromR2(string $objectKey): string
    {
        $localPath = sys_get_temp_dir().'/'.Str::uuid().'-'.basename($objectKey);
        $readStream = Storage::disk('r2')->readStream($objectKey);

        if ($readStream !== null && is_resource($readStream)) {
            $writeStream = fopen($localPath, 'w');
            stream_copy_to_stream($readStream, $writeStream);
            fclose($writeStream);
            fclose($readStream);
        } else {
            file_put_contents($localPath, Storage::disk('r2')->get($objectKey));
        }

        return $localPath;
    }

    private function discardAudio(RecordingAnalysis $recording): void
    {
        if ($recording->object_key) {
            Storage::disk('r2')->delete($recording->object_key);
            $recording->update(['object_key' => null]);
        }
    }

    /**
     * Without this, an exhausted-retry or unhandled exception leaves the
     * recording stuck at 'transcribing' forever, same failure mode
     * ExtractSourceDocumentText::failed() already guards against.
     */
    public function failed(\Throwable $exception): void
    {
        $recording = $this->recordingAnalysis->fresh();
        if (! $recording || in_array($recording->status, ['ready_for_review', 'analyzing', 'completed'], true)) {
            return;
        }

        $recording->update([
            'status' => 'failed',
            'error_message' => 'Transcription failed unexpectedly. Try uploading again — if it keeps failing, contact support.',
        ]);
        $this->discardAudio($recording);
    }
}
