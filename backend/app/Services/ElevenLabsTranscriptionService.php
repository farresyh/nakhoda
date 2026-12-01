<?php

namespace App\Services;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use App\Support\RecordingProcessingPolicy;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * docs/adr.md ADR-086 — ElevenLabs Scribe v2 for Analyze a Recording.
 * docs/adr.md ADR-101 — one request per recording, with the speaker roles taken
 * from the provider instead of from the order of the speaker ids.
 *
 * The whole recording is sent in a single request. Splitting used to re-derive
 * "who is speaker_0" for every segment, which inverted agent and client wherever
 * a segment did not start with the agent, and it also made the provider guess the
 * language from ten minutes of audio at a time.
 */
class ElevenLabsTranscriptionService
{
    private const ENDPOINT = 'https://api.elevenlabs.io/v1/speech-to-text';

    private const MODEL = 'scribe_v2';

    /** Provider role ids (ADR-101). Any other id is folded into the client label. */
    private const ROLE_AGENT = 'agent';

    private const ROLE_CUSTOMER = 'customer';

    /**
     * $deadline is an absolute microtime(true) deadline shared with caller I/O.
     */
    public function transcribeLongRecording(string $absolutePath, ?Organization $organization = null, ?float $deadline = null): string
    {
        $deadline ??= microtime(true) + RecordingProcessingPolicy::WORK_SECONDS;
        $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);
        $key = $this->resolveKey($organization);

        $durationSeconds = $this->probeDuration($absolutePath, $deadline);

        if ($durationSeconds > RecordingProcessingPolicy::MAX_DURATION_SECONDS) {
            throw new RuntimeException('Recording exceeds the maximum duration of 90 minutes.');
        }

        $preparedPath = $this->transcodeMonoMp3($absolutePath, $deadline);

        try {
            return $this->transcribeRecording($preparedPath, $key, $organization, $deadline);
        } finally {
            @unlink($preparedPath);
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

    private function transcodeMonoMp3(string $sourcePath, float $deadline): string
    {
        $outputPath = sys_get_temp_dir().'/'.Str::uuid().'_mono.mp3';

        try {
            $result = Process::timeout($this->remainingTimeout($deadline, 300))->run([
                'ffmpeg',
                '-y',
                '-i',
                $sourcePath,
                '-ac',
                '1',
                '-b:a',
                '96k',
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
            '-v',
            'error',
            '-show_entries',
            'format=duration',
            '-of',
            'default=noprint_wrappers=1:nokey=1',
            $absolutePath,
        ]);

        $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);
        $trimmed = trim($result->output());

        if (! $result->successful() || ! is_numeric($trimmed) || ! is_finite((float) $trimmed) || (float) $trimmed <= 0) {
            throw new RuntimeException('Unable to establish recording duration.');
        }

        return (float) $trimmed;
    }

    private function transcribeRecording(string $preparedPath, string $key, ?Organization $organization, ?float $deadline = null): string
    {
        $deadline ??= microtime(true) + RecordingProcessingPolicy::WORK_SECONDS;
        $fileResource = fopen($preparedPath, 'r');

        try {
            $request = Http::timeout($this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS))
                ->connectTimeout($this->remainingTimeout($deadline, 30))
                ->withHeaders([
                    'xi-api-key' => $key,
                ])
                ->asMultipart()
                ->attach('file', $fileResource, basename($preparedPath))
                ->attach('model_id', self::MODEL)
                ->attach('diarize', 'true')
                ->attach('tag_audio_events', 'true')
                ->attach('detect_speaker_roles', 'true')
                ->attach('language_code', $this->languageCode($organization));

            foreach ($this->keyterms() as $keyterm) {
                $request->attach('keyterms', $keyterm);
            }

            $response = $request->post(self::ENDPOINT)->throw();
        } finally {
            if (is_resource($fileResource)) {
                fclose($fileResource);
            }
        }

        $data = $response->json();
        $this->logUsage($organization, $data['audio_duration_secs'] ?? null);
        $this->remainingTimeout($deadline, RecordingProcessingPolicy::WORK_SECONDS);

        $words = $data['words'] ?? [];
        $rawText = (string) ($data['text'] ?? '');

        return $this->formatDiarizedDialogue($words, $rawText);
    }

    private function languageCode(?Organization $organization): string
    {
        $enabled = $organization?->systemSetting?->enabled_languages;
        $first = is_array($enabled) && $enabled !== [] ? reset($enabled) : null;

        return is_string($first) && $first !== ''
            ? $first
            : (string) config('recording.language_default', 'ms');
    }

    /**
     * @return array<int, string>
     */
    private function keyterms(): array
    {
        $terms = config('recording.keyterms', []);

        return is_array($terms) ? array_values(array_filter($terms, 'is_string')) : [];
    }

    /**
     * ADR-101: the speaker label comes from the role the provider detected (agent
     * or customer), never from the order of the speaker ids. A response carrying
     * neither role fails closed, because a guessed transcript would otherwise be
     * coached as if it had been verified.
     *
     * @param  array<int, array<string, mixed>>  $words
     */
    private function formatDiarizedDialogue(array $words, string $fallbackText): string
    {
        $knownRoles = array_filter(
            array_map(fn ($word) => $word['speaker_id'] ?? null, $words),
            fn ($speaker) => in_array($speaker, [self::ROLE_AGENT, self::ROLE_CUSTOMER], true)
        );

        if ($knownRoles === []) {
            throw new RuntimeException('Transcription returned no agent/customer speaker roles.');
        }

        if (empty($words)) {
            return $fallbackText;
        }

        $dialogue = '';
        $currentSpeaker = null;
        $currentSegment = [];
        $extraSpeakers = [];

        foreach ($words as $word) {
            $speaker = is_string($word['speaker_id'] ?? null) ? $word['speaker_id'] : self::ROLE_CUSTOMER;
            $text = trim((string) ($word['text'] ?? ''));

            if ($text === '') {
                continue;
            }

            if (! in_array($speaker, [self::ROLE_AGENT, self::ROLE_CUSTOMER], true)) {
                $extraSpeakers[$speaker] = true;
            }

            if ($currentSpeaker !== null && $speaker !== $currentSpeaker) {
                $dialogue .= $this->speakerLabel($currentSpeaker).': '.implode(' ', $currentSegment)."\n\n";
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
            $dialogue .= $this->speakerLabel($currentSpeaker).': '.implode(' ', $currentSegment);
        }

        if ($extraSpeakers !== []) {
            // A third voice is folded into the client label; the distinct count is
            // the only thing needed to know how often that happens (ADR-101).
            Log::info('recording.extra_speakers', ['distinct' => count($extraSpeakers)]);
        }

        return ! empty(trim($dialogue)) ? trim($dialogue) : $fallbackText;
    }

    private function speakerLabel(string $speakerId): string
    {
        return $speakerId === self::ROLE_AGENT ? '[Ejen]' : '[Klien]';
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
        } catch (Throwable $e) {
            // Fail-open per ADR-069 #4, but record the failure class so spend gaps stay visible.
            Log::warning('llm.usage_log_failed', [
                'organization_id' => $organization->id,
                'purpose' => 'transcription_long',
                'model' => self::MODEL,
                'exception_class' => $e::class,
            ]);
        }
    }
}
