<?php

namespace App\Services;

use App\Models\LlmUsageLog;
use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * docs/adr.md ADR-084 — supersedes ADR-042 #1 / ADR-062 (DeepInfra whisper)
 * for the long-recording "Analyze a Recording" path. OpenAI `gpt-transcribe`
 * (OpenAI's recommended STT model since 2026-07): materially better word
 * error rate than whisper-large-v3, and a native `languages` LIST (plural)
 * for expected input languages — the right primitive for a rojak BM+English
 * sales-call recording, where whisper's single `language` hint forced a
 * choice. Endpoint is OpenAI's standard `/v1/audio/transcriptions` multipart
 * shape (unlike DeepInfra's custom `/v1/inference/...` REST), so this is a
 * clean call, no bespoke parsing.
 *
 * DeepInfraTranscriptionService is kept as a live-tested dormant fallback
 * (still wired to no caller, still covered by its own test) — revert = swap
 * the type hint in TranscribeRecordingAnalysis::handle() back.
 *
 * The short-clip path is frontend/src/lib/ai/transcription.ts, a single call
 * (also swapped to gpt-transcribe in ADR-084).
 */
class OpenAiTranscriptionService
{
    private const ENDPOINT = 'https://api.openai.com/v1/audio/transcriptions';

    private const MODEL = 'gpt-transcribe';

    private const SEGMENT_SECONDS = 600;

    public function transcribeLongRecording(string $absolutePath, ?Organization $organization = null): string
    {
        $key = $this->resolveKey($organization);
        $languages = $this->resolveLanguages($organization);
        $chunkPaths = $this->splitIntoChunks($absolutePath);

        try {
            $transcripts = [];
            foreach ($chunkPaths as $chunkPath) {
                $transcripts[] = $this->transcribeChunk($chunkPath, $key, $languages, $organization);
            }

            return trim(implode(' ', array_filter($transcripts)));
        } finally {
            foreach ($chunkPaths as $chunkPath) {
                @unlink($chunkPath);
            }
        }
    }

    /**
     * docs/adr.md ADR-035 #1 — a BYOK org has ONE OpenAI key covering
     * embeddings + roleplay + (now) transcription; the platform's own
     * transcription spend is isolated on its own key (OPENAI_TRANSCRIBE_API_KEY,
     * same cost-tracking-separation reasoning as ADR-027's roleplay key).
     */
    private function resolveKey(?Organization $organization): string
    {
        $key = ($organization && $organization->llm_mode === 'byok')
            ? $organization->byok_openai_api_key_encrypted
            : config('services.openai.transcribe_key');

        if (blank($key)) {
            throw new RuntimeException('OpenAI transcription API key is not configured — cannot transcribe.');
        }

        return $key;
    }

    /**
     * docs/adr.md ADR-084 — supersedes ADR-062 #2 / ADR-040 #14's "hint only
     * when exactly one language is enabled" for this path. gpt-transcribe
     * takes a LIST of expected input languages, so send every language the
     * org has enabled (1 or 2 today); send nothing when none is configured
     * and let the model auto-detect.
     *
     * @return array<int, string> ISO-639-1 codes, in the org's configured order.
     */
    private function resolveLanguages(?Organization $organization): array
    {
        $enabled = $organization?->systemSetting?->enabled_languages;

        return is_array($enabled)
            ? array_values(array_filter($enabled, 'is_string'))
            : [];
    }

    /**
     * @return array<int, string> absolute paths to chunk files, in order —
     *                            caller is responsible for cleaning these up.
     */
    private function splitIntoChunks(string $absolutePath): array
    {
        if (Process::run('ffmpeg -version')->failed()) {
            throw new RuntimeException('ffmpeg is not installed on this server — cannot process long recordings.');
        }

        $outputDir = sys_get_temp_dir().'/recording-analysis-'.Str::uuid();
        mkdir($outputDir, 0755, true);
        $pattern = $outputDir.'/chunk_%03d.mp3';

        // Re-encode to mono 96 kbps MP3 while segmenting (the DeepInfra path
        // used `-c copy` — it had no size cap). OpenAI's
        // /v1/audio/transcriptions has a hard 25 MB per-request limit; a
        // 10-minute mono 96 kbps chunk is ~7 MB regardless of the source
        // file's codec/bitrate/channel count. Whisper-family models downmix
        // to 16 kHz mono internally, so this costs no transcription accuracy.
        Process::timeout(1200)->run([
            'ffmpeg', '-i', $absolutePath, '-vn', '-ac', '1',
            '-c:a', 'libmp3lame', '-b:a', '96k',
            '-f', 'segment', '-segment_time', (string) self::SEGMENT_SECONDS,
            '-reset_timestamps', '1', $pattern,
        ])->throw();

        $chunks = glob($outputDir.'/chunk_*.mp3') ?: [];
        sort($chunks);

        if ($chunks === []) {
            throw new RuntimeException('Audio splitting produced no chunks.');
        }

        return $chunks;
    }

    /**
     * @param  array<int, string>  $languages
     */
    private function transcribeChunk(string $chunkPath, string $key, array $languages, ?Organization $organization): string
    {
        // gpt-transcribe on a 10-minute chunk can exceed the default 30s HTTP
        // client timeout (same finding as ADR-062 #3 for whisper-large-v3) —
        // a fixed 600s ceiling stays well below the queued job's own 1800s
        // timeout, so a genuinely hung provider call fails here rather than
        // silently stalling.
        $fileResource = fopen($chunkPath, 'r');
        try {
            $request = Http::timeout(600)->withToken($key)
                ->asMultipart()
                ->attach('file', $fileResource, basename($chunkPath))
                ->attach('model', self::MODEL);

            // Repeated `languages[]` multipart fields — one per enabled language.
            foreach ($languages as $language) {
                $request = $request->attach('languages[]', $language);
            }

            $response = $request->post(self::ENDPOINT)->throw();
        } finally {
            if (is_resource($fileResource)) {
                fclose($fileResource);
            }
        }

        $this->logUsage($organization, $response->json('usage.seconds') ?? $response->json('duration'));

        return (string) $response->json('text');
    }

    /**
     * docs/adr.md ADR-069 #4 — written directly here, no HTTP round-trip
     * needed (already in Laravel, unlike the Next.js call-sites). One row
     * per chunk, matching "one row per real provider call". Fail-open:
     * never let a logging problem fail the transcription this queued job
     * exists to produce. `usage.seconds` is OpenAI's own reported audio
     * length; if a response comes back token-billed instead, the row is
     * skipped (the Usage Analytics cost column is estimates-only).
     */
    private function logUsage(?Organization $organization, mixed $durationSeconds): void
    {
        if (! $organization || ! is_numeric($durationSeconds)) {
            return;
        }

        try {
            LlmUsageLog::create([
                'organization_id' => $organization->id,
                'provider' => 'openai',
                'model' => self::MODEL,
                'purpose' => 'transcription_long',
                'audio_seconds' => (int) round((float) $durationSeconds),
            ]);
        } catch (Throwable) {
            // Never let usage-logging break a transcription that already
            // succeeded.
        }
    }
}
