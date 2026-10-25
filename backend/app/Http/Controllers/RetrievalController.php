<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Services\OpenAiEmbeddingService;
use App\Support\RetrievableKnowledge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Pgvector\Laravel\Vector;

/**
 * POST /api/retrieve (docs/prd.md §10, §13) — the sole retrieval endpoint,
 * called from Next.js for both Knowledge Assistant chat (Phase 4) and
 * Sales Role-play grounding (Phase 6, ROLE-6). Runs gatekeeper layer 3
 * (docs/adr.md ADR-012 point 3) before ever touching embeddings/pgvector —
 * layers 1-2 (off-topic/injection block, greeting canned-reply) already ran
 * in Next.js before this was even called (ADR-023 #10).
 *
 * ADR-038 — this endpoint no longer computes `sufficient`. The sufficiency
 * decision moved to Next.js's LLM re-ranker (reRanker.ts), which reads the
 * top-5 chunks returned here and semantically judges relevance. Chunks are
 * always returned when retrieval succeeds — callers decide what to do with
 * them. Gatekeeper layer 3 (exact-match on question_variations) is
 * unchanged and still short-circuits before any embedding cost is incurred.
 */
class RetrievalController extends Controller
{
    // Top-N chunks for the caller (chat re-ranker, roleplay grounding) —
    // each caller decides what to do with them.
    private const TOP_N = 5;

    // Trigram similarity cut-off for the gatekeeper's near-match — a much
    // stricter bar than DOC-9's duplicate-detection heuristic (which uses
    // 0.2, ADR-022 #4), since this is meant to catch "essentially the same
    // question", not merely "worth a leader's review". Not yet calibrated
    // against real usage, same as the sufficiency threshold.
    private const GATEKEEPER_MATCH_THRESHOLD = 0.6;

    public function __construct(private readonly OpenAiEmbeddingService $embeddings) {}

    public function retrieve(Request $request)
    {
        $data = $request->validate([
            'query' => ['required', 'string'],
            'scope' => ['nullable', Rule::in(['all', 'general', 'product'])],
            'product_id' => [
                'nullable', 'required_if:scope,product', 'integer',
                Rule::exists('products', 'id')->where('organization_id', auth()->user()->organization_id),
            ],
            'category_id' => [
                'nullable', 'integer',
                Rule::exists('knowledge_categories', 'id')->where('organization_id', auth()->user()->organization_id),
            ],
        ]);

        $query = trim($data['query']);
        $scope = $data['scope'] ?? 'all';

        if ($match = $this->matchQuestionVariation($query)) {
            return response()->json([
                'gatekeeper_match' => true,
                'knowledge_version_id' => $match->id,
                'customer_response_example' => $match->customer_response_example,
                'chunks' => [],
            ]);
        }

        $vector = new Vector($this->embeddings->embed($query, auth()->user()->organization));

        // docs/adr.md ADR-030 #7 — chat retrieval spans the whole
        // knowledge_sharing_group automatically, no scope-selector change.
        // The "a chunk only exists for a published+current version" invariant
        // (ADR-023 #5) is asserted here through one shared predicate instead
        // of being inferred from chunk-row presence: chunk deletion is an
        // immediate controller action, chunk creation is a queued job, and a
        // publish→unpublish race can leave rows behind. ADR-094 adds the
        // soft-deleted item to the same predicate, so retrieval and citation
        // visibility cannot disagree about content a sibling withdrew.
        $visibleOrganizationIds = [
            auth()->user()->organization_id,
            ...Organization::sharingGroupSiblingIds(auth()->user()->organization_id),
        ];

        $chunksQuery = KnowledgeChunk::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->select('knowledge_chunks.*')
            ->join('knowledge_versions', 'knowledge_versions.id', '=', 'knowledge_chunks.knowledge_version_id')
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->whereIn('knowledge_chunks.organization_id', $visibleOrganizationIds);

        RetrievableKnowledge::applyTo($chunksQuery);

        if ($scope === 'product') {
            $chunksQuery->where('knowledge_items.product_id', $data['product_id']);
        } elseif ($scope === 'general') {
            $chunksQuery->whereNull('knowledge_items.product_id');
        }

        if (! empty($data['category_id'])) {
            $chunksQuery->where('knowledge_items.category_id', $data['category_id']);
        }

        // pgvector's `<=>` cosine-distance operator is pgsql-only SQL syntax
        // — unlike pg_trgm's similarity() (a missing function sqlite simply
        // errors calling), this would fail to even PARSE on sqlite. Real
        // ranking only ever runs on pgsql (ADR-005); sqlite (tests) falls
        // back to a fixed dummy distance so the endpoint's shape/validation/
        // gatekeeper-fallback logic stays testable without a real vector
        // search — same "real matching only ever runs on pgsql" carve-out
        // KnowledgeItemController::similar() already documents.
        //
        // docs/adr.md ADR-036 #1 — ordering is now by distance alone; the
        // old content_type pre-sort (which forced ANY product_fact chunk to
        // outrank a far more relevant general/sales_guidance chunk) is gone.
        // topSimilarity below now reads from the true nearest match.
        if (DB::connection()->getDriverName() === 'pgsql') {
            $chunks = $chunksQuery
                ->selectRaw('knowledge_chunks.embedding <=> ? as distance', [$vector])
                ->orderBy('distance')
                ->limit(self::TOP_N)
                ->get();
        } else {
            $chunks = $chunksQuery
                ->orderBy('knowledge_chunks.id')
                ->limit(self::TOP_N)
                ->get()
                ->each(fn (KnowledgeChunk $chunk) => $chunk->distance = 0.1);
        }

        if ($chunks->isEmpty()) {
            return response()->json(['gatekeeper_match' => false, 'chunks' => []]);
        }

        // ADR-038 — sufficiency is no longer computed here; callers (Next.js
        // re-ranker for chat, or roleplay grounding) decide what to do with
        // the chunks. Chunks are always returned when retrieval succeeds.
        // KNOW-12 ordering: official facts first for prompt priority.
        return response()->json([
            'gatekeeper_match' => false,
            'chunks' => $chunks->sortBy(fn (KnowledgeChunk $chunk) => $chunk->is_official_fact ? 0 : 1)->values()->map(fn (KnowledgeChunk $chunk) => [
                // docs/adr.md ADR-080 #3 — the chunk's own PK, so a
                // disambiguation pick can be re-fetched server-side by id
                // rather than trusting client-echoed content.
                'id' => $chunk->id,
                'knowledge_version_id' => $chunk->knowledge_version_id,
                'chunk_source_field' => $chunk->chunk_source_field,
                'chunk_index' => $chunk->chunk_index,
                'content' => $chunk->content,
                'is_official_fact' => $chunk->is_official_fact,
                'similarity_score' => 1 - $chunk->distance,
            ])->values(),
        ]);
    }

    /**
     * Gatekeeper layer 3 (docs/adr.md ADR-012 point 3, CHAT-15) —
     * question_variations is free text, one variation per line (KNOW-8), so
     * matching is done per-line rather than against the whole blob, which
     * would dilute the score when a version lists several unrelated
     * variations. sqlite (tests) has no pg_trgm — same guard pattern as
     * KnowledgeItemController::similar() — falls back to a crude substring
     * check there; real matching only ever runs on pgsql (ADR-005).
     */
    private function matchQuestionVariation(string $query): ?KnowledgeVersion
    {
        // docs/adr.md ADR-030 #7 — same group-wide widening as the main
        // chunk search below; gatekeeper layer 3 is still part of retrieval.
        $visibleOrganizationIds = [
            auth()->user()->organization_id,
            ...Organization::sharingGroupSiblingIds(auth()->user()->organization_id),
        ];

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $versionsQuery = KnowledgeVersion::query()
                ->withoutGlobalScope(OrganizationScope::class)
                ->select('knowledge_versions.*')
                ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
                ->whereIn('knowledge_versions.organization_id', $visibleOrganizationIds)
                ->whereNotNull('knowledge_versions.question_variations');
            RetrievableKnowledge::applyTo($versionsQuery);

            return $versionsQuery
                ->get()
                ->first(function (KnowledgeVersion $version) use ($query) {
                    foreach (preg_split('/\r?\n/', $version->question_variations) as $line) {
                        $line = trim($line);
                        if ($line !== '' && str_contains(strtolower($query), strtolower($line))) {
                            return true;
                        }
                    }

                    return false;
                });
        }

        $perLineSimilarity = "(select max(similarity(line, ?)) from regexp_split_to_table(knowledge_versions.question_variations, E'\\n') as line)";

        $versionsQuery = KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->select('knowledge_versions.*')
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->whereIn('knowledge_versions.organization_id', $visibleOrganizationIds)
            ->whereNotNull('knowledge_versions.question_variations');
        RetrievableKnowledge::applyTo($versionsQuery);

        return $versionsQuery
            ->whereRaw("{$perLineSimilarity} > ?", [$query, self::GATEKEEPER_MATCH_THRESHOLD])
            ->orderByRaw("{$perLineSimilarity} desc", [$query])
            ->first();
    }
}
