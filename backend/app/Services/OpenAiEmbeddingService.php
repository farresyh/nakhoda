<?php

namespace App\Services;

use App\Models\Organization;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Single call-site for OpenAI's embeddings endpoint (docs/adr.md ADR-006 —
 * text-embedding-3-small, 1536 dims, matching knowledge_chunks.embedding's
 * column width). Plain Http facade rather than an SDK — one endpoint, one
 * request shape, not worth a dependency (same reasoning that kept chunking
 * on a character estimate instead of a tokenizer library, ADR-023 #3).
 *
 * `$organization` (docs/adr.md ADR-035 #1/#2) — pass the org whose content
 * this call is for; when it's in `byok` mode, its own decrypted OpenAI key
 * is used instead of the platform's, covering both query-time retrieval and
 * publish-time chunk embedding under one key (unlike the platform's own
 * internal embeddings/roleplay key split, ADR-027). Omitted (or platform
 * mode), falls back to the platform's `OPENAI_API_KEY` exactly as before
 * ADR-035.
 */
class OpenAiEmbeddingService
{
    private const MODEL = 'text-embedding-3-small';

    /**
     * @return array<int, float>
     */
    public function embed(string $text, ?Organization $organization = null): array
    {
        $key = ($organization && $organization->llm_mode === 'byok')
            ? $organization->byok_openai_api_key_encrypted
            : config('services.openai.key');

        if (blank($key)) {
            throw new RuntimeException('OpenAI API key is not configured — cannot embed.');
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
