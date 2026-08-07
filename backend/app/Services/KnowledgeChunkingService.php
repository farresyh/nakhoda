<?php

namespace App\Services;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeVersion;

/**
 * docs/adr.md ADR-023 #3/#4/#5 — splits a published knowledge_version's
 * content into embedded chunks. approved_content is split on a character
 * estimate (~2,000 chars/~500 tokens per chunk, ~200 char overlap) only when
 * it exceeds that target; question_variations and customer_response_example
 * are always exactly one chunk each, never split (they're short by
 * convention — the 2,000-char soft-cap on approved_content, enforced only as
 * a UI hint, is what keeps this the common case rather than the exception).
 *
 * Only ever invoked for a version that just became published+current
 * (ChunkKnowledgeVersion job, dispatched from KnowledgeItemController::publish()).
 * Chunk deletion for a version that stops being current lives in the
 * controller, not here — this service only ever creates.
 */
class KnowledgeChunkingService
{
    private const CHUNK_TARGET_CHARS = 2000;

    private const CHUNK_OVERLAP_CHARS = 200;

    public function __construct(private readonly OpenAiEmbeddingService $embeddings) {}

    public function chunkAndEmbed(KnowledgeVersion $version): void
    {
        // Idempotent — if this version was somehow already chunked (job
        // retried after a partial failure), start clean rather than
        // duplicating rows.
        $version->chunks()->delete();

        foreach ($this->buildChunkSpecs($version) as $spec) {
            KnowledgeChunk::create([
                'organization_id' => $version->organization_id,
                'knowledge_version_id' => $version->id,
                'is_official_fact' => $version->is_official_fact,
                'chunk_source_field' => $spec['field'],
                'chunk_index' => $spec['index'],
                'content' => $spec['content'],
                'embedding' => $this->embeddings->embed($spec['content'], $version->organization),
            ]);
        }
    }

    /**
     * @return list<array{field: string, index: int, content: string}>
     */
    private function buildChunkSpecs(KnowledgeVersion $version): array
    {
        $specs = [];

        foreach ($this->splitIntoChunks($version->approved_content) as $index => $content) {
            $specs[] = ['field' => 'approved_content', 'index' => $index, 'content' => $content];
        }

        if (filled($version->question_variations)) {
            $specs[] = ['field' => 'question_variations', 'index' => 0, 'content' => $version->question_variations];
        }

        if (filled($version->customer_response_example)) {
            $specs[] = ['field' => 'customer_response_example', 'index' => 0, 'content' => $version->customer_response_example];
        }

        return $specs;
    }

    /**
     * @return list<string>
     */
    private function splitIntoChunks(string $text): array
    {
        if (mb_strlen($text) <= self::CHUNK_TARGET_CHARS) {
            return [$text];
        }

        $chunks = [];
        $length = mb_strlen($text);
        $step = self::CHUNK_TARGET_CHARS - self::CHUNK_OVERLAP_CHARS;

        for ($start = 0; $start < $length; $start += $step) {
            $chunks[] = mb_substr($text, $start, self::CHUNK_TARGET_CHARS);
        }

        return $chunks;
    }
}
