<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeVersion;
use App\Models\Organization;
use App\Models\Scopes\OrganizationScope;
use App\Services\OpenAiEmbeddingService;
use App\Support\RetrievableKnowledge;
use Illuminate\Database\Eloquent\Builder;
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
 * returned when approved evidence exists. A FAQ can short-circuit without
 * an embedding only when its approved example is nonblank and in scope.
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
        $organization = $request->user()->organization;
        // ADR-030: preserve automatic sharing-group scope in both read paths.
        $visibleOrganizationIds = [$organization->id, ...Organization::sharingGroupSiblingIds($organization->id)];
        if ($match = $this->matchQuestionVariation($query, $visibleOrganizationIds, $data)) {
            return response()->json([
                'gatekeeper_match' => true,
                'knowledge_version_id' => $match->id,
                'customer_response_example' => $match->customer_response_example,
                'chunks' => [],
            ]);
        }

        $chunksQuery = $this->applyRequestScope(RetrievableKnowledge::chunksFor($visibleOrganizationIds), $data);
        if (! $chunksQuery->exists()) {
            return response()->json(['gatekeeper_match' => false, 'chunks' => []]);
        }
        $vector = new Vector($this->embeddings->embed($query, $organization));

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

    private function applyRequestScope(Builder $query, array $data): Builder
    {
        $scope = $data['scope'] ?? 'all';
        if ($scope === 'product') {
            $query->where('knowledge_items.product_id', $data['product_id']);
        } elseif ($scope === 'general') {
            $query->whereNull('knowledge_items.product_id');
        }
        if (isset($data['category_id'])) {
            $query->where('knowledge_items.category_id', $data['category_id']);
        }

        return $query;
    }

    /** Match only an in-scope current version with an approved, nonblank answer. */
    private function matchQuestionVariation(string $query, array $organizationIds, array $data): ?KnowledgeVersion
    {
        $versionsQuery = $this->applyRequestScope(RetrievableKnowledge::applyTo(KnowledgeVersion::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->select('knowledge_versions.id', 'knowledge_versions.question_variations', 'knowledge_versions.customer_response_example')
            ->join('knowledge_items', 'knowledge_items.id', '=', 'knowledge_versions.knowledge_item_id')
            ->whereIn('knowledge_versions.organization_id', $organizationIds)
            ->whereNotNull('knowledge_versions.question_variations')), $data);
        RetrievableKnowledge::whereHasText($versionsQuery, 'knowledge_versions.customer_response_example');

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return $versionsQuery->orderBy('knowledge_versions.id')->cursor()->first(
                function (KnowledgeVersion $version) use ($query): bool {
                    foreach (preg_split('/\r?\n/', $version->question_variations) as $line) {
                        $line = trim($line);
                        if ($line !== '' && str_contains(strtolower($query), strtolower($line))) {
                            return true;
                        }
                    }

                    return false;
                }
            );
        }

        // pg_trgm: compare each variation separately, not the whole blob.
        $perLineSimilarity = "(select max(similarity(line, ?)) from regexp_split_to_table(knowledge_versions.question_variations, E'\\n') as line)";

        return $versionsQuery
            ->whereRaw("{$perLineSimilarity} > ?", [$query, self::GATEKEEPER_MATCH_THRESHOLD])
            ->orderByRaw("{$perLineSimilarity} desc", [$query])
            ->orderBy('knowledge_versions.id')
            ->first();
    }
}
