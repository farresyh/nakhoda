<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * docs/adr.md ADR-042 — supersedes ADR-040 #2/#6's Groq pick (PAYG blocked,
 * enterprise-contact-only as of 2026-08). Same model (whisper-large-v3-turbo)
 * and same chunking strategy, different host: DeepInfra's endpoint is a
 * custom REST shape (`/v1/inference/...`), not OpenAI-compatible, so the
 * request/response handling below differs from the old GroqTranscriptionService
 * even though the public API is unchanged. The short-clip path is
 * frontend/src/lib/ai/transcription.ts, a single call.
 *
 * Chunking is kept even though a live 30-minute single-request test (ADR-042
 * #3) succeeded with no size/duration error — the real upper bound was never
 * confirmed, so this stays the safety net for longer recordings.
 */
class DeepInfraTranscriptionService
{
    private const ENDPOINT = 'https://api.deepinfra.com/v1/inference/openai/whisper-large-v3-turbo';

    private const SEGMENT_SECONDS = 600;

    public function transcribeLongRecording(string $absolutePath, ?Organization $organization = null): string
    {
        $key = $this->resolveKey($organization);
        $chunkPaths = $this->splitIntoChunks($absolutePath);

        try {
            $transcripts = [];
            foreach ($chunkPaths as $chunkPath) {
                $transcripts[] = $this->transcribeChunk($chunkPath, $key);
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

    private function transcribeChunk(string $chunkPath, string $key): string
    {
        $response = Http::withToken($key)
            ->attach('audio', file_get_contents($chunkPath), basename($chunkPath))
            ->post(self::ENDPOINT)
            ->throw();

        return (string) $response->json('text');
    }
}
