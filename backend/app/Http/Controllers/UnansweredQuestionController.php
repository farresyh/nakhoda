<?php

namespace App\Http\Controllers;

use App\Jobs\ChunkKnowledgeVersion;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Models\UnansweredQuestion;
use App\Services\AuditLogService;
use App\Services\NotificationService;
use App\Services\OpenAiEmbeddingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Pgvector\Laravel\Vector;
use Throwable;

/**
 * Phase 5 (docs/prd.md §8.10, docs/adr.md ADR-024). `store()` is called from
 * Next.js (`completion.ts`) after `/api/retrieve` returns `sufficient=false`
 * — ADR-024 #2, deliberately not folded into `RetrievalController` itself.
 * `index`/`show`/`assign`/`mergeInto`/`reject`/`resolve` are leader-only
 * (UQ-5..10/13). `showOwn()` is the agent-facing counterpart (UQ-12) — same
 * strict per-agent ownership check `ConversationController` already uses,
 * not a leader-style org-wide `show()`.
 */
class UnansweredQuestionController extends Controller
{
    // ADR-024 #3 — stricter than /api/retrieve's 0.75 (RetrievalController's
    // DEFAULT_SUFFICIENCY_THRESHOLD) since this compares question-to-question
    // paraphrase similarity, not question-to-answer.
    private const DEFAULT_GROUPING_THRESHOLD = 0.85;

    public function __construct(
        private readonly OpenAiEmbeddingService $embeddings,
        private readonly NotificationService $notifications,
        private readonly AuditLogService $auditLog,
    ) {}

    public function store(Request $request)
    {
        $organizationId = auth()->user()->organization_id;

        $data = $request->validate([
            'conversation_id' => [
                'nullable', 'integer',
                Rule::exists('conversations', 'id')->where('organization_id', $organizationId),
            ],
            'message_id' => [
                'nullable', 'integer',
                Rule::exists('messages', 'id')->where('organization_id', $organizationId),
            ],
            'question_text' => ['required', 'string'],
            'scope' => ['nullable', Rule::in(['all', 'general', 'product'])],
            'product_id' => [
                'nullable', 'integer',
                Rule::exists('products', 'id')->where('organization_id', $organizationId),
            ],
            'category_id' => [
                'nullable', 'integer',
                Rule::exists('knowledge_categories', 'id')->where('organization_id', $organizationId),
            ],
            'missing_context' => ['nullable', 'string'],
        ]);

        $questionText = trim($data['question_text']);
        $organization = auth()->user()->organization;

        // Best-effort (ADR-024 #3, migration note) — UQ-1's record must
        // still be created even if the embedding call fails; grouping is
        // Important, not Mandatory.
        $embedding = null;
        try {
            $embedding = $this->embeddings->embed($questionText, $organization);
        } catch (Throwable) {
            $embedding = null;
        }

        [$bestMatchId, $bestMatchSimilarity] = $embedding !== null
            ? $this->findBestMatch($embedding, $organization->systemSetting?->unanswered_similarity_threshold)
            : [null, null];

        $question = UnansweredQuestion::create([
            'conversation_id' => $data['conversation_id'] ?? null,
            'message_id' => $data['message_id'] ?? null,
            'agent_id' => auth()->id(),
            'question_text' => $questionText,
            'scope' => $data['scope'] ?? null,
            'product_id' => $data['product_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'missing_context' => $data['missing_context'] ?? null,
            'embedding' => $embedding,
            'best_match_id' => $bestMatchId,
            'best_match_similarity' => $bestMatchSimilarity,
        ]);

        if ($bestMatchId) {
            UnansweredQuestion::whereKey($bestMatchId)->increment('similar_question_count');
        }

        $this->notifications->notifyLeaders(
            $organization,
            'unanswered_question_created',
            'New unanswered question',
            Str::limit($questionText, 120),
            "/leader/unanswered-questions/{$question->id}",
            $question,
        );

        // fresh() — status is a DB-level default (never passed to create()),
        // so the in-memory model wouldn't otherwise reflect it in the
        // response, same convention noted throughout this codebase.
        return response()->json(['unanswered_question' => $question->fresh()], 201);
    }

    /**
     * UQ-12 — the agent-facing counterpart to the notification link
     * (ADR-024 #8) and the badge on their `/chat/history` conversation row.
     * Reachable regardless of status (an agent can check on their own
     * still-pending question too, not just a resolved one) — the frontend
     * decides what to render based on `status`.
     */
    public function showOwn(UnansweredQuestion $unansweredQuestion)
    {
        abort_if($unansweredQuestion->agent_id !== auth()->id(), 403, 'Not your question.');

        $unansweredQuestion->load(['knowledgeItem.currentVersion:id,knowledge_item_id,approved_content']);

        return response()->json(['unanswered_question' => $unansweredQuestion]);
    }

    /**
     * UQ-5/UQ-13 — search/filter/sort. Merged-away rows (ADR-024 #4) are
     * excluded by default; they're subsumed under whatever they were merged
     * into and would otherwise clutter the active queue.
     */
    public function index(Request $request)
    {
        $base = UnansweredQuestion::query()->whereNull('merged_into_id');

        $query = (clone $base)->with(['agent', 'product', 'category', 'assignedTo']);

        if ($search = $request->query('search')) {
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('question_text', $operator, "%{$search}%");
        }
        // group — the review screen's All/Pending/Resolved tabs (a coarser
        // grouping than the 6-value status enum); status stays available
        // separately for an exact single-status filter.
        if ($group = $request->query('group')) {
            $query->whereIn('status', $group === 'pending' ? UnansweredQuestion::PENDING_STATUSES : UnansweredQuestion::RESOLVED_STATUSES);
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($productId = $request->query('product_id')) {
            $query->where('product_id', $productId);
        }
        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }

        // UQ-13 — prioritise by frequency and age; default surfaces the
        // most-asked, oldest-still-open questions first.
        $sort = (string) $request->query('sort', '-similar_question_count');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy(in_array($column, ['similar_question_count', 'created_at'], true) ? $column : 'similar_question_count', $direction);
        $query->orderBy('created_at', 'asc');

        return response()->json([
            'unanswered_questions' => $query->paginate(20),
            // Stat cards — always reflect the organization's true totals,
            // independent of whichever filters/tab are currently applied.
            'counts' => [
                'total' => (clone $base)->count(),
                'pending' => (clone $base)->whereIn('status', UnansweredQuestion::PENDING_STATUSES)->count(),
                'resolved' => (clone $base)->whereIn('status', UnansweredQuestion::RESOLVED_STATUSES)->count(),
            ],
        ]);
    }

    /**
     * UQ-6 — the related conversation transcript, so a leader can see the
     * full exchange before responding, not just the isolated question text.
     */
    public function show(UnansweredQuestion $unansweredQuestion)
    {
        $unansweredQuestion->load([
            'agent', 'product', 'category', 'assignedTo', 'resolvedBy',
            'bestMatch:id,question_text,status', 'mergedInto:id,question_text',
            'mergedQuestions:id,merged_into_id,question_text,agent_id,created_at',
            'knowledgeItem:id,title,status',
            'conversation.messages' => fn ($q) => $q->orderBy('created_at'),
        ]);

        return response()->json(['unanswered_question' => $unansweredQuestion]);
    }

    /**
     * UQ-5 — nullable assigned_to, any org leader can claim (ADR-024 #6).
     * Assigning (not unassigning) auto-flips pending_review -> in_review —
     * assign IS "I'm working on this", not a separate status action.
     */
    public function assign(Request $request, UnansweredQuestion $unansweredQuestion)
    {
        $data = $request->validate([
            'assigned_to' => [
                'nullable', 'integer',
                Rule::exists('users', 'id')
                    ->where('organization_id', auth()->user()->organization_id)
                    ->where('role', 'leader'),
            ],
        ]);

        $unansweredQuestion->update([
            'assigned_to' => $data['assigned_to'] ?? null,
            'status' => ($data['assigned_to'] ?? null) && $unansweredQuestion->status === 'pending_review'
                ? 'in_review'
                : $unansweredQuestion->status,
        ]);

        $this->auditLog->record('assigned', $unansweredQuestion, ['assigned_to' => $data['assigned_to'] ?? null]);

        return response()->json(['unanswered_question' => $unansweredQuestion->fresh(['agent', 'product', 'category', 'assignedTo'])]);
    }

    /**
     * UQ-5 — leader-driven consolidation of a grouping suggestion (ADR-024
     * #3/#4). Only for a question nobody's decided anything about yet;
     * merged_into_id is the marker, no 7th status value.
     */
    public function mergeInto(UnansweredQuestion $unansweredQuestion, UnansweredQuestion $target)
    {
        abort_if($unansweredQuestion->id === $target->id, 422, 'Cannot merge a question into itself.');
        abort_if(
            ! in_array($unansweredQuestion->status, UnansweredQuestion::PENDING_STATUSES, true),
            422,
            'Only a pending or in-review question can be merged.'
        );
        abort_if($target->merged_into_id !== null, 422, 'The target question has itself been merged elsewhere.');

        $unansweredQuestion->update(['merged_into_id' => $target->id]);
        $this->auditLog->record('merged', $target, ['unanswered_question_id' => $unansweredQuestion->id]);

        return response()->json(['unanswered_question' => $target->fresh(['agent', 'product', 'category', 'assignedTo'])]);
    }

    /**
     * UQ-4/UQ-5 — final, no notification (only a resolution notifies the
     * agent, ADR-024 #7 — rejecting isn't "resolved").
     */
    public function reject(UnansweredQuestion $unansweredQuestion)
    {
        abort_if(
            ! in_array($unansweredQuestion->status, UnansweredQuestion::PENDING_STATUSES, true),
            422,
            'This question has already been decided.'
        );

        $unansweredQuestion->update(['status' => 'rejected']);
        $this->auditLog->record('rejected', $unansweredQuestion);

        return response()->json(['unanswered_question' => $unansweredQuestion->fresh(['agent', 'product', 'category', 'assignedTo'])]);
    }

    /**
     * UQ-7..10 — two mutually-exclusive paths. `mode=direct` (UQ-8, ADR-014)
     * answers without adding shared knowledge — for anything too
     * customer-specific/confidential/one-off to reuse. `mode=publish` (UQ-9/10)
     * creates+immediately-publishes a knowledge item (mirrors
     * KnowledgeItemController::store()+publish()'s shape, not called
     * directly — this is one leader action, not a two-step draft-then-
     * publish flow) with `creation_method='unanswered_question_resolution'`
     * (ADR-015) for traceability. Either way, resolving notifies the
     * original agent (ADR-024 #7) — the only Phase 5 action that does.
     */
    public function resolve(Request $request, UnansweredQuestion $unansweredQuestion)
    {
        abort_if(
            ! in_array($unansweredQuestion->status, UnansweredQuestion::PENDING_STATUSES, true),
            422,
            'This question has already been decided.'
        );

        $mode = $request->validate(['mode' => ['required', Rule::in(['direct', 'publish'])]])['mode'];

        if ($mode === 'direct') {
            $this->resolveDirect($request, $unansweredQuestion);
        } else {
            $this->resolveViaPublish($request, $unansweredQuestion);
        }

        $this->notifications->notify(
            $unansweredQuestion->agent,
            'unanswered_question_resolved',
            'Your question was resolved',
            Str::limit($unansweredQuestion->question_text, 120),
            "/chat/questions/{$unansweredQuestion->id}",
            $unansweredQuestion,
        );

        return response()->json([
            'unanswered_question' => $unansweredQuestion->fresh(['agent', 'product', 'category', 'assignedTo', 'knowledgeItem']),
        ]);
    }

    private function resolveDirect(Request $request, UnansweredQuestion $unansweredQuestion): void
    {
        $data = $request->validate(['resolution_answer_text' => ['required', 'string']]);

        $unansweredQuestion->update([
            'status' => 'resolved_without_knowledge',
            'resolution_answer_text' => $data['resolution_answer_text'],
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);

        $this->auditLog->record('resolved_without_knowledge', $unansweredQuestion);
    }

    private function resolveViaPublish(Request $request, UnansweredQuestion $unansweredQuestion): void
    {
        $organizationId = auth()->user()->organization_id;

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', 'integer', Rule::exists('knowledge_categories', 'id')->where('organization_id', $organizationId)],
            'product_id' => ['nullable', 'integer', Rule::exists('products', 'id')->where('organization_id', $organizationId)],
            'approved_content' => ['required', 'string'],
            'language' => ['nullable', Rule::in(['en', 'ms'])],
            'tags' => ['nullable', 'array'],
            'question_variations' => ['nullable', 'string'],
            'customer_response_example' => ['nullable', 'string'],
            'is_official_fact' => ['nullable', 'boolean'],
            'effective_date' => ['nullable', 'date'],
            // UQ-9 — blocks the Publish action structurally, not merely by a
            // disabled UI button, same "enforced, not just convention"
            // standard AGENTS.md sets for the draft-until-publish rule.
            'confirm_pii_removed' => ['required', 'accepted'],
        ]);

        $knowledgeItem = DB::transaction(function () use ($data, $unansweredQuestion) {
            $item = KnowledgeItem::create([
                'title' => $data['title'],
                'category_id' => $data['category_id'] ?? $unansweredQuestion->category_id,
                'product_id' => $data['product_id'] ?? $unansweredQuestion->product_id,
                'status' => 'draft',
                'created_by' => auth()->id(),
            ]);

            $version = KnowledgeVersion::create([
                'knowledge_item_id' => $item->id,
                'version_number' => 1,
                'approved_content' => $data['approved_content'],
                'language' => $data['language'] ?? (auth()->user()->organization->systemSetting?->enabled_languages[0] ?? 'ms'),
                'tags' => $data['tags'] ?? [],
                'question_variations' => $data['question_variations'] ?? $unansweredQuestion->question_text,
                'customer_response_example' => $data['customer_response_example'] ?? null,
                'is_official_fact' => $data['is_official_fact'] ?? false,
                'creation_method' => 'unanswered_question_resolution',
                'effective_date' => $data['effective_date'] ?? null,
                'created_by' => auth()->id(),
                'approved_by' => auth()->id(),
                'approved_at' => now(),
            ]);

            $item->update(['status' => 'published', 'current_version_id' => $version->id]);

            return $item;
        });

        // docs/adr.md ADR-023 #5 — chunking only ever happens on an
        // already-published version, same trigger KnowledgeItemController::publish() uses.
        ChunkKnowledgeVersion::dispatch($knowledgeItem->currentVersion);
        $this->auditLog->record('created', $knowledgeItem);
        $this->auditLog->record('published', $knowledgeItem, ['version_id' => $knowledgeItem->current_version_id]);

        $unansweredQuestion->update([
            'status' => 'published_as_knowledge',
            'knowledge_item_id' => $knowledgeItem->id,
            'resolved_by' => auth()->id(),
            'resolved_at' => now(),
        ]);

        $this->auditLog->record('resolved_via_publish', $unansweredQuestion, ['knowledge_item_id' => $knowledgeItem->id]);
    }

    /**
     * @return array{0: int|null, 1: float|null}
     */
    private function findBestMatch(array $embedding, ?float $orgThreshold): array
    {
        // pgvector's `<=>` is pgsql-only SQL syntax — same carve-out as
        // RetrievalController; sqlite (tests) never runs real grouping.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return [null, null];
        }

        $threshold = $orgThreshold ?? self::DEFAULT_GROUPING_THRESHOLD;
        $vector = new Vector($embedding);

        // Only rows still "active" (nobody's decided anything yet) are
        // candidates — a resolved/rejected/already-merged question stops
        // absorbing new similar-count increments (ADR-024 #3/#4).
        $match = UnansweredQuestion::query()
            ->select('unanswered_questions.*')
            ->whereIn('status', UnansweredQuestion::PENDING_STATUSES)
            ->whereNull('merged_into_id')
            ->whereNotNull('embedding')
            ->selectRaw('unanswered_questions.embedding <=> ? as distance', [$vector])
            ->orderBy('distance')
            ->first();

        if (! $match) {
            return [null, null];
        }

        $similarity = 1 - $match->distance;

        return $similarity >= $threshold ? [$match->id, $similarity] : [null, null];
    }
}
