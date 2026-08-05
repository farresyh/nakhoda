<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Single call-site for OpenAI's embeddings endpoint (docs/adr.md ADR-006 —
 * text-embedding-3-small, 1536 dims, matching knowledge_chunks.embedding's
 * column width). Plain Http facade rather than an SDK — one endpoint, one
 * request shape, not worth a dependency (same reasoning that kept chunking
 * on a character estimate instead of a tokenizer library, ADR-023 #3).
 */
class OpenAiEmbeddingService
{
    private const MODEL = 'text-embedding-3-small';

    /**
     * @return array<int, float>
     */
    public function embed(string $text): array
    {
        $key = config('services.openai.key');

        if (blank($key)) {
            throw new RuntimeException('OPENAI_API_KEY is not configured — cannot embed.');
        }

        $response = Http::withToken($key)
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => self::MODEL,
                'input' => $text,
            ])
            ->throw();

        return $response->json('data.0.embedding');
    }
}
