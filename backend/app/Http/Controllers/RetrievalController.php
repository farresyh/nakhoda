<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Services\OpenAiEmbeddingService;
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
 * `sufficient` is the actual CHAT-6/CHAT-8 enforcement mechanism (PRD §10) —
 * callers must not invoke an LLM for a factual answer when it's false. This
 * endpoint does not create an unanswered_questions record itself — that
 * table doesn't exist until Phase 5; today, sufficient=false is simply
 * returned for the caller to handle.
 */
class RetrievalController extends Controller
{
    // KNOW-12 ordering + context size for the LLM once sufficient=true —
    // separate concern from the sufficiency threshold itself (docs/adr.md
    // ADR-023 #8), which only gates the go/no-go decision.
    private const TOP_N = 5;

    private const DEFAULT_SUFFICIENCY_THRESHOLD = 0.75;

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
                'sufficient' => true,
                'knowledge_version_id' => $match->id,
                'customer_response_example' => $match->customer_response_example,
                'chunks' => [],
            ]);
        }

        $vector = new Vector($this->embeddings->embed($query, auth()->user()->organization));

        // docs/adr.md ADR-030 #7 — chat retrieval spans the whole
        // knowledge_sharing_group automatically, no scope-selector change.
        // Chunks only ever exist for a published+current version (ADR-023
        // #5, hard-deleted otherwise), so no extra status filter is needed
        // here beyond widening which organization_ids are visible.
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
            return response()->json(['gatekeeper_match' => false, 'sufficient' => false, 'chunks' => []]);
        }

        $threshold = auth()->user()->organization->systemSetting?->retrieval_similarity_threshold
            ?? self::DEFAULT_SUFFICIENCY_THRESHOLD;

        // docs/adr.md ADR-036 #1 — topSimilarity is now the true nearest
        // match (ranked by distance alone, without content_type bias).
        $topSimilarity = 1 - $chunks->first()->distance;
        $sufficient = $topSimilarity >= $threshold;

        return response()->json([
            'gatekeeper_match' => false,
            'sufficient' => $sufficient,
            // KNOW-12 — for display/prompt ordering, product_fact chunks
            // still appear first so the LLM can prioritize official product
            // facts when they conflict with sales guidance. This re-sort
            // happens AFTER the sufficiency decision, not before it.
            'chunks' => $sufficient ? $chunks->sortBy(fn (KnowledgeChunk $chunk) => $chunk->is_official_fact ? 0 : 1)->values()->map(fn (KnowledgeChunk $chunk) => [
                'knowledge_version_id' => $chunk->knowledge_version_id,
                'chunk_source_field' => $chunk->chunk_source_field,
                'chunk_index' => $chunk->chunk_index,
                'content' => $chunk->content,
                'is_official_fact' => $chunk->is_official_fact,
                'similarity_score' => 1 - $chunk->distance,
            ])->values() : [],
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
            return KnowledgeVersion::query()
                ->withoutGlobalScope(OrganizationScope::class)
                ->select('knowledge_versions.*')
                ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
                ->whereIn('knowledge_versions.organization_id', $visibleOrganizationIds)
                ->whereColumn('knowledge_items.current_version_id', 'knowledge_versions.id')
                ->where('knowledge_items.status', 'published')
                ->whereNotNull('knowledge_versions.question_variations')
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

        return KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->select('knowledge_versions.*')
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->whereIn('knowledge_versions.organization_id', $visibleOrganizationIds)
            ->whereColumn('knowledge_items.current_version_id', 'knowledge_versions.id')
            ->where('knowledge_items.status', 'published')
            ->whereNotNull('knowledge_versions.question_variations')
            ->whereRaw("{$perLineSimilarity} > ?", [$query, self::GATEKEEPER_MATCH_THRESHOLD])
            ->orderByRaw("{$perLineSimilarity} desc", [$query])
            ->first();
    }
}
