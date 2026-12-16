<?php

namespace App\Services;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\Scopes\OrganizationScope;
use App\Support\RetrievableKnowledge;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ADR-096 — the knowledge chunker. One owner of the granularity policy: the two
 * public constants below are the only place the numbers exist in application
 * code, so a rebuild and a publish can never disagree about them.
 *
 * ADR-023 #3/#4 (originally ~2,000 characters with ~200 overlap, and a
 * "2,000-char soft-cap keeps single-chunk the norm" claim) is superseded here:
 * production measured 39 of 44 versions above that cap, so multi-chunk was
 * already the majority and the claimed UI soft-cap was never implemented.
 *
 * A chunk is only served while its version is published and current.
 * `rebuildIfServing()` rechecks under the parent lock before writing, so
 * delayed staging never makes a retired source eligible again (ADR-110).
 */
class KnowledgeChunkingService
{
    /** ADR-096 — target characters per chunk. */
    public const CHUNK_TARGET_CHARS = 600;

    /** ADR-096 — characters shared by adjacent approved_content chunks. */
    public const CHUNK_OVERLAP_CHARS = 80;

    /**
     * A final window shorter than a third of the target is not a useful
     * retrieval unit (a 600-char target would otherwise end an 11,000-character
     * document in an 81-character fragment that can rank on its own).
     */
    private const MIN_TAIL_DIVISOR = 3;

    private const MIN_REPRESENTABLE_TARGET = 200;

    private const MAX_REPRESENTABLE_TARGET = 4000;

    public function __construct(private readonly OpenAiEmbeddingService $embeddings) {}

    /**
     * ADR-096 decision 5 — a policy that cannot produce a finite window sequence
     * is rejected loudly rather than looping until memory is exhausted.
     */
    public static function assertPolicyIsRepresentable(int $target, int $overlap): void
    {
        if ($target < self::MIN_REPRESENTABLE_TARGET || $target > self::MAX_REPRESENTABLE_TARGET) {
            throw new InvalidArgumentException('Chunk target must be between '.self::MIN_REPRESENTABLE_TARGET.' and '.self::MAX_REPRESENTABLE_TARGET.' characters.');
        }

        if ($overlap < 0 || $overlap >= $target) {
            throw new InvalidArgumentException('Chunk overlap must be non-negative and smaller than the target.');
        }
    }

    /**
     * Prepare the replacement away from the live index. The single write
     * transaction rechecks eligibility and the exact indexed input under
     * the same parent lock used by lifecycle operations.
     */
    public function rebuildIfServing(KnowledgeVersion $version): bool
    {
        if (! RetrievableKnowledge::servesVersion($version)) {
            return false;
        }

        $rows = [];
        foreach ($this->buildChunkSpecs($version) as $spec) {
            $rows[] = $spec + [
                'embedding' => $this->embeddings->embed($spec['content'], $version->organization),
            ];
        }

        return DB::transaction(function () use ($version, $rows): bool {
            $item = KnowledgeItem::query()
                ->withoutGlobalScope(OrganizationScope::class)
                ->where('organization_id', $version->organization_id)
                ->whereKey($version->knowledge_item_id)
                ->lockForUpdate()
                ->first();
            if (! RetrievableKnowledge::serves($item, $version)) {
                return false;
            }

            $current = $item->currentVersion()->first();
            if (! $current || $this->indexInputs($current) !== $this->indexInputs($version)) {
                // An earlier release or an in-flight edit may have changed the
                // input for this very id. Never install those older bytes.
                return false;
            }

            $this->deleteChunksForItem($item);
            foreach ($rows as $row) {
                KnowledgeChunk::create([
                    'organization_id' => $current->organization_id,
                    'knowledge_version_id' => $current->id,
                    'is_official_fact' => $current->is_official_fact,
                    'chunk_source_field' => $row['field'],
                    'chunk_index' => $row['index'],
                    'content' => $row['content'],
                    'embedding' => $row['embedding'],
                ]);
            }

            return true;
        });
    }

    /** The caller already holds the item's lifecycle lock. Other items are untouched. */
    public function deleteChunksForItem(KnowledgeItem $lockedItem): void
    {
        KnowledgeChunk::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $lockedItem->organization_id)
            ->whereIn('knowledge_version_id', $lockedItem->versions()->select('knowledge_versions.id')->getQuery())
            ->delete();
    }

    private function indexInputs(KnowledgeVersion $version): array
    {
        return [
            $version->approved_content, $version->question_variations,
            $version->customer_response_example, $version->is_official_fact, $version->renewal_receipt_days,
        ];
    }

    /**
     * How many chunks this version would produce under the current policy — the
     * command's dry-run uses this instead of re-implementing the formula.
     */
    public function plannedChunkCount(KnowledgeVersion $version): int
    {
        return count($this->buildChunkSpecs($version));
    }

    /**
     * @return list<array{field: string, index: int, content: string}>
     */
    private function buildChunkSpecs(KnowledgeVersion $version): array
    {
        // Structured checks are deliberately not part of ordinary chat retrieval.
        if ($version->renewal_receipt_days !== null) {
            return [];
        }

        $specs = $this->approvedContentSpecs($version);

        // Keep the existing stored shape (ADR-023 #3/#4). The wording vector
        // is not eligible as answer evidence (ADR-110).
        if (RetrievableKnowledge::hasText($version->question_variations)) {
            $specs[] = ['field' => 'question_variations', 'index' => 0, 'content' => $version->question_variations];
        }

        if (RetrievableKnowledge::hasText($version->customer_response_example)) {
            $specs[] = ['field' => 'customer_response_example', 'index' => 0, 'content' => $version->customer_response_example];
        }

        return $specs;
    }

    /**
     * @return list<array{field: string, index: int, content: string}>
     */
    public function approvedContentSpecs(KnowledgeVersion $version): array
    {
        $specs = [];
        if ($version->renewal_receipt_days === null && RetrievableKnowledge::hasText($version->approved_content)) {
            foreach ($this->splitIntoChunks($version->approved_content) as $index => $content) {
                if (RetrievableKnowledge::hasText($content)) {
                    $specs[] = ['field' => 'approved_content', 'index' => $index, 'content' => $content];
                }
            }
        }

        return $specs;
    }

    /** @return list<string> */
    private function splitIntoChunks(string $text): array
    {
        $target = self::CHUNK_TARGET_CHARS;
        $overlap = self::CHUNK_OVERLAP_CHARS;
        self::assertPolicyIsRepresentable($target, $overlap);

        if (mb_strlen($text) <= $target) {
            return [$text];
        }

        $length = mb_strlen($text);
        $step = $target - $overlap;
        $chunks = [];

        for ($start = 0; $start < $length; $start += $step) {
            $chunks[] = mb_substr($text, $start, $target);
        }

        // ADR-096 decision 5 — a stub tail is replaced by a full window that ends
        // at the end of the text, so every chunk stays within the target and no
        // fragment is too short to be a useful retrieval unit.
        $lastIndex = count($chunks) - 1;
        $minimumTail = (int) ceil($target / self::MIN_TAIL_DIVISOR);

        if ($lastIndex > 0 && mb_strlen($chunks[$lastIndex]) < $minimumTail) {
            $chunks[$lastIndex] = mb_substr($text, $length - $target, $target);
        }

        return $chunks;
    }
}
