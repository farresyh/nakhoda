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
 * DORMANT FALLBACK as of docs/adr.md ADR-084 — the long-recording path now
 * runs on OpenAiTranscriptionService (gpt-transcribe). This class is wired to
 * no caller but kept intact and tested: revert = swap the type hint in
 * TranscribeRecordingAnalysis::handle() back to this. Everything below
 * describes the DeepInfra behaviour it still implements.
 *
 * docs/adr.md ADR-042 — supersedes ADR-040 #2/#6's Groq pick (PAYG blocked,
 * enterprise-contact-only as of 2026-08). Same chunking strategy, different
 * host and — per ADR-063 — the FULL whisper-large-v3 model (not turbo): the
 * distilled turbo variant hallucinates repeated loops on low-SNR/silent
 * segments of real far-field meeting recordings, which the full model does
 * not (verified live on a real 20-minute recording, ADR-063). DeepInfra's
 * endpoint is a custom REST shape (`/v1/inference/...`), not
 * OpenAI-compatible, so the request/response handling below differs from the
 * old GroqTranscriptionService even though the public API is unchanged. The
 * short-clip path is frontend/src/lib/ai/transcription.ts, a single call.
 *
 * Chunking is kept even though a live 30-minute single-request test (ADR-042
 * #3) succeeded with no size/duration error — the real upper bound was never
 * confirmed, so this stays the safety net for longer recordings.
 */
class DeepInfraTranscriptionService
{
    private const ENDPOINT = 'https://api.deepinfra.com/v1/inference/openai/whisper-large-v3';

    private const SEGMENT_SECONDS = 600;

    public function transcribeLongRecording(string $absolutePath, ?Organization $organization = null): string
    {
        $key = $this->resolveKey($organization);
        $language = $this->resolveLanguage($organization);
        $chunkPaths = $this->splitIntoChunks($absolutePath);

        try {
            $transcripts = [];
            foreach ($chunkPaths as $chunkPath) {
                $transcripts[] = $this->transcribeChunk($chunkPath, $key, $language, $organization);
            }

            return trim(implode(' ', array_filter($transcripts)));
        } finally {
            foreach ($chunkPaths as $chunkPath) {
                @unlink($chunkPath);
            }
        }
    }

    private function resolveKey(?Organization $organization): string
    {
        $key = ($organization && $organization->llm_mode === 'byok')
            ? $organization->byok_deepinfra_api_key_encrypted
            : config('services.deepinfra.key');

        if (blank($key)) {
            throw new RuntimeException('DeepInfra API key is not configured — cannot transcribe.');
        }

        return $key;
    }

    /**
     * docs/adr.md ADR-040 #14 — same rule as the short-clip path
     * (frontend/src/lib/ai/transcription.ts): send an explicit language hint
     * ONLY when the org has exactly one language enabled; otherwise leave it
     * out and let Whisper auto-detect. Verified live (ADR-063) that omitting
     * this on a BM-only org lets the model drift into wrong-language
     * hallucination loops on noisy/far-field segments — an explicit `ms` hint
     * drops that entirely.
     */
    private function resolveLanguage(?Organization $organization): ?string
    {
        $enabled = $organization?->systemSetting?->enabled_languages;

        if (is_array($enabled) && count($enabled) === 1) {
            return $enabled[0];
        }

        return null;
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
        $extension = pathinfo($absolutePath, PATHINFO_EXTENSION) ?: 'm4a';
        $pattern = $outputDir.'/chunk_%03d.'.$extension;

        Process::timeout(900)->run([
            'ffmpeg', '-i', $absolutePath, '-f', 'segment',
            '-segment_time', (string) self::SEGMENT_SECONDS,
            '-c', 'copy', '-reset_timestamps', '1', $pattern,
        ])->throw();

        $chunks = glob($outputDir.'/chunk_*.'.$extension) ?: [];
        sort($chunks);

        if ($chunks === []) {
            throw new RuntimeException('Audio splitting produced no chunks.');
        }

        return $chunks;
    }

    private function transcribeChunk(string $chunkPath, string $key, ?string $language, ?Organization $organization): string
    {
        // The full whisper-large-v3 model on a 10-minute chunk can take well
        // over the default 30s HTTP client timeout to transcribe (measured
        // ~18-25s+ runtime_ms under load, ADR-063) — a fixed 600s ceiling is
        // still far below the queued job's own 1800s timeout, so a genuinely
        // hung provider call fails here rather than silently stalling.
        $request = Http::timeout(600)->withToken($key)
            ->attach('audio', file_get_contents($chunkPath), basename($chunkPath));

        if ($language !== null) {
            $request = $request->asMultipart()->attach('language', $language);
        }

        $response = $request->post(self::ENDPOINT)->throw();

        $this->logUsage($organization, $response->json('duration'));

        return (string) $response->json('text');
    }

    /**
     * docs/adr.md ADR-069 #4 — written directly here, no HTTP round-trip
     * needed (already in Laravel, unlike the Next.js call-sites). One row
     * per chunk, matching "one row per real provider call". Fail-open:
     * never let a logging problem fail the transcription this queued job
     * exists to produce. `duration` (seconds) is DeepInfra's own reported
     * audio length — NOT its `cost` field, confirmed wrong (~100x over in
     * a live test this session, matching ADR-042 #4/ADR-062's warning).
     */
    private function logUsage(?Organization $organization, mixed $durationSeconds): void
    {
        if (! $organization || ! is_numeric($durationSeconds)) {
            return;
        }

        try {
            LlmUsageLog::create([
                'organization_id' => $organization->id,
                'provider' => 'deepinfra',
                'model' => 'whisper-large-v3',
                'purpose' => 'transcription_long',
                'audio_seconds' => (int) round((float) $durationSeconds),
            ]);
        } catch (Throwable) {
            // Never let usage-logging break a transcription that already
            // succeeded.
        }
    }
}
