<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeItem;
use App\Models\KnowledgeVersion;
use App\Services\AuditLogService;
use App\Services\KnowledgePublishingService;
use App\Support\RenewalReceiptDeadline;
use App\Support\SavedDraftPreview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Leader-only Knowledge Library CRUD + lifecycle (KNOW-1, KNOW-2, KNOW-6,
 * KNOW-7). Action set per docs/adr.md ADR-021: create, open, edit, archive,
 * publish, unpublish, restore, delete — no "duplicate" (dropped from scope).
 *
 * "Content" fields (approved_content, language, tags, question_variations,
 * customer_response_example, is_official_fact, effective_date) live on
 * KnowledgeVersion, never directly on KnowledgeItem — update() routes them
 * to the right version per ADR-021/110: revise a never-approved draft, or
 * prepare a new version if the latest content was already approved. publish()/unpublish()/
 * archive()/restore() only ever move status and, on publish, current_version_id
 * — that pointer + status='published' stays the sole enforcement mechanism
 * for KNOW-5, never a separately-stored version status.
 */
class KnowledgeItemController extends Controller
{
    private const VERSION_FIELDS = [
        'approved_content', 'language', 'tags', 'question_variations',
        'customer_response_example', 'is_official_fact', 'effective_date', 'renewal_receipt_days',
    ];

    public function __construct(
        private AuditLogService $auditLog,
        private KnowledgePublishingService $publishing,
    ) {}

    public function index(Request $request)
    {
        // docs/adr.md ADR-030 #9 — the only place besides /api/retrieve and
        // product/category listing whitelisted to see across a
        // knowledge_sharing_group; a no-op query when the org isn't grouped.
        $query = KnowledgeItem::query()
            ->visibleToOrganization(auth()->user()->organization_id)
            ->with(['category', 'product', 'currentVersion', 'organization']);

        if ($search = $request->query('search')) {
            // pgsql in production/dev (ADR-005); sqlite in tests (phpunit.xml)
            // doesn't understand ILIKE, and LIKE is already case-insensitive there.
            $operator = $query->getConnection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where('title', $operator, "%{$search}%");
        }
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }
        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', $categoryId);
        }
        if ($productId = $request->query('product_id')) {
            $query->where('product_id', $productId);
        }
        if ($sourceDocumentId = $request->query('source_document_id')) {
            $query->where('knowledge_items.source_document_id', $sourceDocumentId);
        }
        // language/source_type (KNOW-2) live on knowledge_versions, not
        // knowledge_items, and a never-published draft has no
        // current_version_id yet (ADR-021 #1 — only set on publish()), so a
        // naive join on current_version_id would silently drop every draft
        // from a filtered result. Match against each item's latest version
        // instead (highest version_number) — the same "what a leader would
        // see/edit right now" version KnowledgeItem::latestVersion() defines.
        if ($language = $request->query('language')) {
            $this->whereLatestVersion($query, 'language', $language);
        }
        if ($sourceType = $request->query('source_type')) {
            $this->whereLatestVersion($query, 'creation_method', $sourceType);
        }

        $sort = (string) $request->query('sort', '-updated_at');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');
        $query->orderBy(in_array($column, ['title', 'status', 'updated_at'], true) ? $column : 'updated_at', $direction);

        return response()->json([
            'knowledge_items' => $query->paginate(20),
        ]);
    }

    /**
     * Restrict $query to items whose latest knowledge_versions row (highest
     * version_number, org-scope already enforced by the outer
     * visibleToOrganization() on knowledge_items) has $column = $value.
     * A correlated subquery rather than a join — a join on the max-version
     * row would still be 1:1 per item, but this avoids duplicating the
     * "latest version" definition as both a join target and a WHERE, and
     * keeps knowledge_versions' own OrganizationScope out of it (irrelevant
     * here since knowledge_item_id already ties each version to an item
     * whose org visibility was already decided).
     */
    private function whereLatestVersion($query, string $column, string $value): void
    {
        $query->whereIn('knowledge_items.id', function ($sub) use ($column, $value) {
            $sub->select('kv.knowledge_item_id')
                ->from('knowledge_versions as kv')
                ->joinSub(
                    DB::table('knowledge_versions')
                        ->select('knowledge_item_id')
                        ->selectRaw('MAX(version_number) as version_number')
                        ->groupBy('knowledge_item_id'),
                    'latest',
                    function ($join) {
                        $join->on('kv.knowledge_item_id', '=', 'latest.knowledge_item_id')
                            ->on('kv.version_number', '=', 'latest.version_number');
                    }
                )
                ->where("kv.{$column}", $value);
        });
    }

    public function show(Request $request, int $knowledgeItem)
    {
        // docs/adr.md ADR-030 #5 — a leader can read (never edit) a shared
        // item from a sibling org in their knowledge_sharing_group; the
        // write endpoints (update/publish/etc.) stay on the untouched
        // default route-model-bound scope, so this widened read can't be
        // used to bypass the read-only governance rule.
        $knowledgeItem = KnowledgeItem::visibleToOrganization($request->user()->organization_id)
            ->with(['category', 'product', 'currentVersion', 'createdBy', 'organization'])
            ->findOrFail($knowledgeItem);

        // Shared readers see only the released version, not a sibling's pending edit.
        $owns = $knowledgeItem->organization_id === $request->user()->organization_id;
        $latest = $owns ? $knowledgeItem->latestVersion() : $knowledgeItem->currentVersion;

        return response()->json([
            'knowledge_item' => $knowledgeItem,
            'pending_version' => $owns && $knowledgeItem->current_version_id && $latest?->id !== $knowledgeItem->current_version_id ? $latest : null,
            'latest_version' => $latest,
            'preview_revision' => $owns ? SavedDraftPreview::revision($knowledgeItem, $latest) : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    /**
     * KNOW-9: full version history. Each version's state (current/pending/
     * superseded/draft) is computed here for display, never stored — same
     * derived-state rule as pendingVersion() (ADR-021 #1).
     */
    public function versions(KnowledgeItem $knowledgeItem)
    {
        $versions = $knowledgeItem->versions()->orderByDesc('version_number')->get();
        $currentVersionNumber = $knowledgeItem->currentVersion?->version_number;

        $annotated = $versions->map(function (KnowledgeVersion $version) use ($knowledgeItem, $currentVersionNumber) {
            $state = match (true) {
                $version->id === $knowledgeItem->current_version_id => 'current',
                is_null($currentVersionNumber) => 'draft',
                $version->version_number > $currentVersionNumber => 'pending',
                default => 'superseded',
            };

            return [...$version->toArray(), 'state' => $state];
        });

        return response()->json(['versions' => $annotated]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category_id' => ['nullable', Rule::exists('knowledge_categories', 'id')->where('organization_id', $request->user()->organization_id)],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('organization_id', $request->user()->organization_id)],
            'approved_content' => ['required_without:renewal_receipt_days', 'nullable', 'string'],
            'renewal_receipt_days' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.RenewalReceiptDeadline::MAX_DAYS],
            'language' => ['nullable', Rule::in(['en', 'ms'])],
            'tags' => ['nullable', 'array'],
            'question_variations' => ['nullable', 'string'],
            'customer_response_example' => ['nullable', 'string'],
            'is_official_fact' => ['nullable', 'boolean'],
            'effective_date' => ['nullable', 'date'],
            // docs/adr.md ADR-035 #5 — AI Knowledge Builder is the second
            // real caller of this endpoint (besides the manual-create UI);
            // 'manual' stays the default so every existing caller/test is
            // unaffected. source_conversation_id is BUILD-4's "leader
            // notes" — the builder conversation this draft came from.
            // Security Slice 6 LOW fix: org-scoping alone let a leader pass
            // any conversation_id in their org (another leader's, or a plain
            // knowledge_assistant chat) as the attribution source — also
            // require it be this leader's own knowledge_builder conversation,
            // matching how ConversationController::store() actually creates one.
            'creation_method' => ['nullable', Rule::in(['manual', 'document_upload', 'ai_knowledge_builder', 'unanswered_question_resolution'])],
            'source_conversation_id' => [
                'nullable',
                Rule::exists('conversations', 'id')
                    ->where('organization_id', $request->user()->organization_id)
                    ->where('agent_id', $request->user()->id)
                    ->where('mode', 'knowledge_builder'),
            ],
            'source_document_id' => [
                'nullable',
                Rule::exists('source_documents', 'id')
                    ->where('organization_id', $request->user()->organization_id),
            ],
        ]);

        $language = $data['language'] ?? ($request->user()->organization->systemSetting?->enabled_languages[0] ?? 'ms');
        if (isset($data['renewal_receipt_days'])) {
            abort_if(($data['creation_method'] ?? 'manual') !== 'manual' || isset($data['source_document_id']), 422,
                'Create a deadline rule as a separate manual knowledge item.');
            $data = $this->canonicalDeadline($data, (int) $data['renewal_receipt_days'], $language);
        }

        $item = DB::transaction(function () use ($data, $request, $language) {
            $item = KnowledgeItem::create([
                'title' => $data['title'],
                'category_id' => $data['category_id'] ?? null,
                'product_id' => $data['product_id'] ?? null,
                'source_document_id' => $data['source_document_id'] ?? null,
                'status' => 'draft',
                'created_by' => $request->user()->id,
            ]);

            KnowledgeVersion::create([
                'knowledge_item_id' => $item->id,
                'version_number' => 1,
                'approved_content' => $data['approved_content'],
                'language' => $language,
                'renewal_receipt_days' => $data['renewal_receipt_days'] ?? null,
                'tags' => $data['tags'] ?? [],
                'question_variations' => $data['question_variations'] ?? null,
                'customer_response_example' => $data['customer_response_example'] ?? null,
                'is_official_fact' => $data['is_official_fact'] ?? false,
                'creation_method' => $data['creation_method'] ?? 'manual',
                'source_conversation_id' => $data['source_conversation_id'] ?? null,
                'effective_date' => $data['effective_date'] ?? null,
                'created_by' => $request->user()->id,
            ]);

            return $item;
        });

        $this->auditLog->record('created', $item);
        $item->load(['category', 'product', 'currentVersion']);

        return response()->json(['knowledge_item' => $item], 201);
    }

    public function update(Request $request, KnowledgeItem $knowledgeItem)
    {
        $data = $request->validate([
            'title' => ['sometimes', 'string', 'max:255'],
            'category_id' => ['sometimes', 'nullable', Rule::exists('knowledge_categories', 'id')->where('organization_id', $request->user()->organization_id)],
            'product_id' => ['sometimes', 'nullable', Rule::exists('products', 'id')->where('organization_id', $request->user()->organization_id)],
            'approved_content' => ['sometimes', 'string'],
            'renewal_receipt_days' => ['sometimes', 'required', 'integer', 'min:0', 'max:'.RenewalReceiptDeadline::MAX_DAYS],
            'language' => ['sometimes', Rule::in(['en', 'ms'])],
            'tags' => ['sometimes', 'array'],
            'question_variations' => ['sometimes', 'nullable', 'string'],
            'customer_response_example' => ['sometimes', 'nullable', 'string'],
            'is_official_fact' => ['sometimes', 'boolean'],
            'effective_date' => ['sometimes', 'nullable', 'date'],
        ]);

        $itemFields = array_intersect_key($data, array_flip(['title', 'category_id', 'product_id']));
        $versionFields = array_intersect_key($data, array_flip(self::VERSION_FIELDS));

        $this->publishing->withLockedItem($knowledgeItem, function (KnowledgeItem $knowledgeItem) use ($itemFields, $versionFields, $request) {
            abort_if($knowledgeItem->status === 'archived', 422, 'This item is archived — restore it before editing.');
            if ($itemFields) {
                if ($knowledgeItem->currentVersion?->renewal_receipt_days !== null && $knowledgeItem->hasBeenPublished()) {
                    abort_if(isset($itemFields['title']) && $itemFields['title'] !== $knowledgeItem->title, 422,
                        'The title of a published deadline rule cannot be changed. Create a new rule instead.');
                }
                $knowledgeItem->update($itemFields);
            }
            if ($versionFields) {
                $this->applyVersionEdit($knowledgeItem, $versionFields, $request->user()->id);
            }

            // ADR-022 #3/#5 — this is also where an ingestion draft flips
            // from "extracted" (raw text only) to "completed" (AI-enriched),
            // whether this edit came from the Next.js auto-suggestion
            // round-trip or a leader editing the raw draft by hand first.
            if ($knowledgeItem->source_document_id && $knowledgeItem->sourceDocument?->status === 'extracted') {
                $knowledgeItem->sourceDocument->update(['status' => 'completed']);
            }
        });

        $this->auditLog->record('edited', $knowledgeItem);
        $knowledgeItem->refresh()->load(['category', 'product', 'currentVersion']);

        return response()->json(['knowledge_item' => $knowledgeItem]);
    }

    /**
     * Draft -> published (first publish, promotes the item's one version), or
     * published-with-a-pending-edit -> published (promotes that pending
     * version). Either way current_version_id moves to the version being
     * published and it gets stamped approved_by/approved_at (AUDIT-3).
     */
    public function publish(KnowledgeItem $knowledgeItem)
    {
        $this->publishing->publishExisting($knowledgeItem);

        return response()->json(['knowledge_item' => $knowledgeItem->refresh()->load(['category', 'product', 'currentVersion'])]);
    }

    /**
     * Published -> draft. current_version_id is left untouched (ADR-021 #1)
     * — the assistant simply stops being able to serve this item at all once
     * status isn't 'published' (KNOW-5), regardless of what the pointer says.
     */
    public function unpublish(KnowledgeItem $knowledgeItem)
    {
        $this->publishing->unpublish($knowledgeItem);

        return response()->json(['knowledge_item' => $knowledgeItem->refresh()->load(['category', 'product', 'currentVersion'])]);
    }

    /**
     * Draft or published -> archived. Retires the item without deleting it
     * or its version history (ADR-021 #3) — the only way back is restore().
     */
    public function archive(KnowledgeItem $knowledgeItem)
    {
        $this->publishing->archive($knowledgeItem);

        return response()->json(['knowledge_item' => $knowledgeItem->refresh()->load(['category', 'product', 'currentVersion'])]);
    }

    /**
     * Archived -> draft, never straight back to published (ADR-021 #4) — the
     * leader must explicitly re-review and re-publish stale content.
     */
    public function restore(KnowledgeItem $knowledgeItem)
    {
        $this->publishing->withLockedItem($knowledgeItem, function (KnowledgeItem $locked) {
            abort_if($locked->status !== 'archived', 422, 'Only an archived item can be restored.');
            $locked->update(['status' => 'draft']);
            $this->auditLog->record('restored', $locked);
        });

        return response()->json(['knowledge_item' => $knowledgeItem->refresh()->load(['category', 'product', 'currentVersion'])]);
    }

    /**
     * Hard-deletes a not-yet-published pending version outright (ADR-021 #2)
     * — it was never live, so unlike everything else in this controller it
     * carries no audit-trail obligation to preserve.
     */
    public function discardPendingVersion(KnowledgeItem $knowledgeItem)
    {
        $this->publishing->withLockedItem($knowledgeItem, function (KnowledgeItem $locked) {
            $pending = $locked->pendingVersion();
            abort_if(! $pending || $pending->approved_at !== null, 422, 'There is no pending edit to discard.');
            $pendingId = $pending->id;
            $pending->delete();
            $this->auditLog->record('discarded_draft', $locked, ['version_id' => $pendingId]);
        });

        return response()->json(['knowledge_item' => $knowledgeItem->refresh()->load(['category', 'product', 'currentVersion'])]);
    }

    /**
     * DOC-9 (docs/adr.md ADR-022 #4) — cheap pg_trgm heuristic over
     * title+content, called by the Next.js ingestion review screen after a
     * draft has been AI-enriched (a filename-based title is too weak to
     * compare against). sqlite (tests) has no pg_trgm, so this falls back to
     * a crude substring check there — same guard pattern as the ILIKE/LIKE
     * split in index() — real matching only ever runs on pgsql (ADR-005).
     */
    public function similar(KnowledgeItem $knowledgeItem)
    {
        $latest = $knowledgeItem->latestVersion();
        $needle = trim($knowledgeItem->title.' '.($latest?->approved_content ?? ''));

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $matches = KnowledgeItem::query()
                ->where('id', '!=', $knowledgeItem->id)
                ->get()
                ->filter(fn (KnowledgeItem $candidate) => $candidate->title !== '' && str_contains(strtolower($needle), strtolower($candidate->title)))
                ->values();

            return response()->json(['similar_items' => $matches]);
        }

        // HAVING on a SELECT alias with no GROUP BY doesn't filter per-row in
        // Postgres — it collapses to a single aggregate row. Filtering has to
        // happen in WHERE against the raw expression instead; ORDER BY can
        // reference the "score" alias though (Postgres allows that, unlike HAVING).
        $similarityExpr = "similarity(knowledge_items.title || ' ' || coalesce(knowledge_versions.approved_content, ''), ?)";
        $matches = KnowledgeItem::query()
            ->where('knowledge_items.id', '!=', $knowledgeItem->id)
            ->leftJoin('knowledge_versions', 'knowledge_versions.id', '=', 'knowledge_items.current_version_id')
            ->selectRaw("knowledge_items.*, {$similarityExpr} as score", [$needle])
            ->whereRaw("{$similarityExpr} > 0.2", [$needle])
            ->orderByDesc('score')
            ->limit(5)
            ->get();

        return response()->json(['similar_items' => $matches]);
    }

    /**
     * The one new action DOC-5's "merge" adds (docs/adr.md ADR-022 #4) — only
     * for a draft that's never been published (an ingestion draft, by
     * construction): its latest version's content becomes the basis for a
     * pending-version edit on $target via the same applyVersionEdit() every
     * other edit path uses, then the source draft is hard-deleted (safe, per
     * ADR-021 #3 — it was never live). $target keeps its own
     * source_document_id if it already has one (first document's provenance
     * wins); otherwise it inherits the source draft's.
     */
    public function mergeInto(KnowledgeItem $knowledgeItem, KnowledgeItem $target)
    {
        abort_if($knowledgeItem->id === $target->id, 422, 'Cannot merge an item into itself.');

        DB::transaction(function () use ($knowledgeItem, $target) {
            // Both own-org inputs use the same parent lock as a single-item
            // action; every merge takes them in deterministic order.
            $items = KnowledgeItem::query()->whereKey([$knowledgeItem->id, $target->id])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $knowledgeItem = $items->get($knowledgeItem->id);
            $target = $items->get($target->id);
            abort_unless($knowledgeItem && $target, 404);
            abort_if($knowledgeItem->hasBeenPublished(), 422, 'Only an unpublished draft can be merged into another item.');
            abort_if($target->status === 'archived', 422, 'Restore the target item before merging into it.');

            $latest = $knowledgeItem->latestVersion();
            abort_if(! $latest, 422, 'This draft has no content to merge.');
            abort_if($latest->renewal_receipt_days !== null || $target->latestVersion()?->renewal_receipt_days !== null,
                422, 'Deadline rules cannot be merged into or from ordinary knowledge items.');

            $versionFields = [];
            foreach (self::VERSION_FIELDS as $field) {
                $versionFields[$field] = $latest->{$field};
            }

            $this->applyVersionEdit($target, $versionFields, auth()->id());

            if (! $target->source_document_id && $knowledgeItem->source_document_id) {
                $target->update(['source_document_id' => $knowledgeItem->source_document_id]);
            }

            $this->auditLog->record('merged', $target, ['from_knowledge_item_id' => $knowledgeItem->id]);

            $knowledgeItem->delete();
            $this->auditLog->record('deleted', $knowledgeItem, ['merged_into_id' => $target->id]);
        });

        return response()->json(['knowledge_item' => $target->refresh()->load(['category', 'product', 'currentVersion'])]);
    }

    public function destroy(KnowledgeItem $knowledgeItem)
    {
        $this->publishing->withLockedItem($knowledgeItem, function (KnowledgeItem $locked) {
            abort_if($locked->hasBeenPublished(), 422, 'This item was published at least once — archive it instead of deleting.');
            $locked->delete();
            $this->auditLog->record('deleted', $locked);
        });

        return response()->json(['message' => 'Knowledge item deleted.']);
    }

    /** Revise pending text in place, never the bytes of an approved version. */
    private function applyVersionEdit(KnowledgeItem $knowledgeItem, array $versionFields, int $userId): void
    {
        $latest = $knowledgeItem->latestVersion();
        abort_if(! $latest, 422, 'This item has no version to edit.');

        if ($latest->renewal_receipt_days !== null) {
            $versionFields = $this->canonicalDeadline(
                $versionFields,
                (int) ($versionFields['renewal_receipt_days'] ?? $latest->renewal_receipt_days),
                $versionFields['language'] ?? $latest->language,
            );
        } else {
            abort_if(isset($versionFields['renewal_receipt_days']), 422,
                'Create a separate deadline item. This document cannot be converted.');
        }

        if ($latest->approved_at === null && (int) $latest->id !== (int) $knowledgeItem->current_version_id) {
            $latest->update($versionFields);

            return;
        }

        $carriedOver = [];
        foreach (self::VERSION_FIELDS as $field) {
            $carriedOver[$field] = $latest->{$field};
        }

        KnowledgeVersion::create(array_merge($carriedOver, $versionFields, [
            'knowledge_item_id' => $knowledgeItem->id,
            'version_number' => $latest->version_number + 1,
            'creation_method' => 'manual',
            'created_by' => $userId,
        ]));
    }

    private function canonicalDeadline(array $fields, int $days, string $language): array
    {
        return array_replace($fields, [
            'renewal_receipt_days' => $days,
            'language' => $language,
            'approved_content' => RenewalReceiptDeadline::ruleText($days, $language),
            'question_variations' => null,
            'customer_response_example' => null,
            'effective_date' => null,
        ]);
    }
}
