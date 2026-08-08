<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * docs/adr.md ADR-040 #2/#6 — long-recording transcription only (the
 * short-clip path is frontend/src/lib/ai/transcription.ts, a single call).
 * Splits the source audio into fixed-length segments via ffmpeg (stream-copy,
 * no re-encode) before sending each to Groq, since Groq's own request-size
 * ceiling (25MB) can't reliably fit a 30-90 minute recording in one call.
 * 10-minute segments stay comfortably under that limit for any bitrate a
 * voice-memo app realistically produces.
 */
class GroqTranscriptionService
{
    private const MODEL = 'whisper-large-v3-turbo';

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
            ? $organization->byok_groq_api_key_encrypted
            : config('services.groq.key');

        if (blank($key)) {
            throw new RuntimeException('Groq API key is not configured — cannot transcribe.');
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
            ->attach('file', file_get_contents($chunkPath), basename($chunkPath))
            ->post('https://api.groq.com/openai/v1/audio/transcriptions', [
                'model' => self::MODEL,
                'response_format' => 'json',
            ])
            ->throw();

        return (string) $response->json('text');
    }
}
