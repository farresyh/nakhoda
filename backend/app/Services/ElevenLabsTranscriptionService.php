<?php

namespace App\Services;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Support\RecordingProcessingPolicy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * docs/adr.md ADR-086 — ElevenLabs Scribe v2 for Analyze a Recording.
 * Provides native speaker diarization (separating Agent vs Client automatically)
 * and word-level audio event tagging across 90+ languages.
 */
class ElevenLabsTranscriptionService
{
    private const ENDPOINT = 'https://api.elevenlabs.io/v1/speech-to-text';

    private const MODEL = 'scribe_v2';

    private const SEGMENT_SECONDS = 600;

    /**
     * $deadline is an absolute microtime(true) deadline shared with caller I/O.
     */
    public function transcribeLongRecording(string $absolutePath, ?Organization $organization = null, ?float $deadline = null): string
    {
        $deadline ??= microtime(true) + RecordingProcessingPolicy::WORK_SECONDS;
        $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);
        $key = $this->resolveKey($organization);
        $chunkPaths = $this->splitIntoChunks($absolutePath, $deadline);

        try {
            $transcripts = [];
            foreach ($chunkPaths as $chunkPath) {
                $transcripts[] = $this->transcribeChunk($chunkPath, $key, $organization, $deadline);
            }

            return trim(implode("\n\n", array_filter($transcripts)));
        } finally {
            foreach ($chunkPaths as $chunkPath) {
                @unlink($chunkPath);
            }
        }
    }

    private function remainingTimeout(float $deadline, int $maximum): int
    {
        $remaining = $deadline - microtime(true);

        // Laravel's process timeout takes whole seconds; zero means unlimited.
        if (! is_finite($remaining) || $remaining < 1) {
            throw new RuntimeException('Recording processing budget exhausted.');
        }

        return (int) floor(min($maximum, $remaining));
    }

    private function resolveKey(?Organization $organization): string
    {
        $key = config('services.elevenlabs.key');

        if (blank($key)) {
            throw new RuntimeException('ElevenLabs API key is not configured.');
        }

        return $key;
    }

    /**
     * @return array<int, string>
     */
    private function splitIntoChunks(string $absolutePath, float $deadline): array
    {
        $durationSeconds = $this->probeDuration($absolutePath, $deadline);

        if ($durationSeconds > RecordingProcessingPolicy::MAX_DURATION_SECONDS) {
            throw new RuntimeException('Recording exceeds the maximum duration of 90 minutes.');
        }

        if ($durationSeconds <= self::SEGMENT_SECONDS) {
            return [$this->transcodeMonoMp3($absolutePath, $deadline)];
        }

        $pattern = sys_get_temp_dir().'/'.Str::uuid().'_chunk_%03d.mp3';

        $globPattern = str_replace('%03d', '*', $pattern);

        try {
            $result = Process::timeout($this->remainingTimeout($deadline, 1200))->run([
                'ffmpeg',
                '-y',
                '-i', $absolutePath,
                '-f', 'segment',
                '-segment_time', (string) self::SEGMENT_SECONDS,
                '-reset_timestamps', '1',
                '-ac', '1',
                '-b:a', '96k',
                $pattern,
            ]);

            $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);

            if (! $result->successful()) {
                throw new RuntimeException('ffmpeg split failed.');
            }

            $chunks = glob($globPattern) ?: [];
            sort($chunks);

            if (empty($chunks)) {
                throw new RuntimeException('ffmpeg produced no audio chunks.');
            }

            if (count($chunks) > RecordingProcessingPolicy::MAX_CHUNKS) {
                throw new RuntimeException('Recording exceeds the maximum of 9 audio chunks.');
            }

            return $chunks;
        } catch (Throwable $exception) {
            foreach (glob($globPattern) ?: [] as $chunkPath) {
                @unlink($chunkPath);
            }

            throw $exception;
        }
    }

    private function transcodeMonoMp3(string $sourcePath, float $deadline): string
    {
        $outputPath = sys_get_temp_dir().'/'.Str::uuid().'_mono.mp3';

        try {
            $result = Process::timeout($this->remainingTimeout($deadline, 300))->run([
                'ffmpeg',
                '-y',
                '-i', $sourcePath,
                '-ac', '1',
                '-b:a', '96k',
                $outputPath,
            ]);

            $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);

            if (! $result->successful() || ! file_exists($outputPath)) {
                throw new RuntimeException('ffmpeg conversion failed.');
            }

            return $outputPath;
        } catch (Throwable $exception) {
            @unlink($outputPath);

            throw $exception;
        }
    }

    private function probeDuration(string $absolutePath, float $deadline): float
    {
        $result = Process::timeout($this->remainingTimeout($deadline, 30))->run([
            'ffprobe',
            '-v', 'error',
            '-show_entries', 'format=duration',
            '-of', 'default=noprint_wrappers=1:nokey=1',
            $absolutePath,
        ]);

        $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);
        $trimmed = trim($result->output());

        if (! $result->successful() || ! is_numeric($trimmed) || ! is_finite((float) $trimmed) || (float) $trimmed <= 0) {
            throw new RuntimeException('Unable to establish recording duration.');
        }

        return (float) $trimmed;
    }

    private function transcribeChunk(string $chunkPath, string $key, ?Organization $organization, ?float $deadline = null): string
    {
        $deadline ??= microtime(true) + RecordingProcessingPolicy::WORK_SECONDS;
        $fileResource = fopen($chunkPath, 'r');
        try {
            $request = Http::timeout($this->remainingTimeout($deadline, 600))
                ->connectTimeout($this->remainingTimeout($deadline, 30))
                ->withHeaders([
                    'xi-api-key' => $key,
                ])
                ->asMultipart()
                ->attach('file', $fileResource, basename($chunkPath))
                ->attach('model_id', self::MODEL)
                ->attach('diarize', 'true')
                ->attach('tag_audio_events', 'true');

            $response = $request->post(self::ENDPOINT)->throw();
        } finally {
            if (is_resource($fileResource)) {
                fclose($fileResource);
            }
        }

        $data = $response->json();
        $this->logUsage($organization, $data['audio_duration_secs'] ?? null);
        $this->remainingTimeout($deadline, 600);

        $words = $data['words'] ?? [];
        $rawText = (string) ($data['text'] ?? '');

        return $this->formatDiarizedDialogue($words, $rawText);
    }

    /**
     * @param  array<int, array<string, mixed>>  $words
     */
    private function formatDiarizedDialogue(array $words, string $fallbackText): string
    {
        if (empty($words)) {
            return $fallbackText;
        }

        $dialogue = '';
        $currentSpeaker = null;
        $currentSegment = [];

        foreach ($words as $word) {
            $speaker = $word['speaker_id'] ?? 'speaker_0';
            $text = trim((string) ($word['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            if ($currentSpeaker !== null && $speaker !== $currentSpeaker) {
                $label = $this->speakerLabel($currentSpeaker);
                $dialogue .= $label.': '.implode(' ', $currentSegment)."\n\n";
                $currentSpeaker = $speaker;
                $currentSegment = [$text];
            } else {
                if ($currentSpeaker === null) {
                    $currentSpeaker = $speaker;
                }
                $currentSegment[] = $text;
            }
        }

        if (! empty($currentSegment) && $currentSpeaker !== null) {
            $label = $this->speakerLabel($currentSpeaker);
            $dialogue .= $label.': '.implode(' ', $currentSegment);
        }

        return ! empty(trim($dialogue)) ? trim($dialogue) : $fallbackText;
    }

    private function speakerLabel(string $speakerId): string
    {
        return $speakerId === 'speaker_0' ? '[Ejen]' : '[Klien]';
    }

    private function logUsage(?Organization $organization, mixed $durationSeconds): void
    {
        if (! $organization || ! is_numeric($durationSeconds)) {
            return;
        }

        try {
            LlmUsageLog::create([
                'organization_id' => $organization->id,
                'provider' => 'elevenlabs',
                'model' => self::MODEL,
                'purpose' => 'transcription_long',
                'audio_seconds' => (int) round((float) $durationSeconds),
            ]);
        } catch (Throwable) {
            // Fail-open per ADR-069 #4
        }
    }
}
