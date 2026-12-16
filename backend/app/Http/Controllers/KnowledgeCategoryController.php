<?php

namespace App\Http\Controllers;

use App\Http\Resources\SharedKnowledgeView;
use App\Models\KnowledgeCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Leader-only knowledge category management (PROD-3). No delete — same
 * active/inactive-only lifecycle as products (PROD-4). Org-scoped
 * automatically via BelongsToOrganization/OrganizationScope, including
 * route-model binding.
 */
class KnowledgeCategoryController extends Controller
{
    public function index(Request $request)
    {
        // docs/adr.md ADR-030 #9 — whitelisted call-site; no-op query when
        // the org isn't in a knowledge_sharing_group.
        return $this->listing($request->user()->organization_id);
    }

    private function listing(int $organizationId): JsonResponse
    {
        return response()->json([
            'knowledge_categories' => KnowledgeCategory::visibleToOrganization($organizationId)
                ->with(SharedKnowledgeView::ORIGIN_RELATION)
                ->orderBy('sort_order')
                ->get()->map(SharedKnowledgeView::category(...)),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $nextSortOrder = (int) KnowledgeCategory::max('sort_order') + 1;

        $category = KnowledgeCategory::create($data + [
            'sort_order' => $nextSortOrder,
            'status' => 'active',
        ]);

        return response()->json(['knowledge_category' => $category], 201);
    }

    public function update(Request $request, KnowledgeCategory $knowledgeCategory)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $knowledgeCategory->update($data);

        return response()->json(['knowledge_category' => $knowledgeCategory]);
    }

    /**
     * PROD-3 "reorder" — accepts the full list of category IDs in their new
     * display order and reassigns sort_order sequentially. IDs belonging to
     * another organization are silently no-ops (OrganizationScope filters
     * them out of the update query), never a leak or a 500.
     */
    public function reorder(Request $request)
    {
        $data = $request->validate([
            'ordered_ids' => ['required', 'array'],
            'ordered_ids.*' => ['integer'],
        ]);

        foreach ($data['ordered_ids'] as $index => $id) {
            KnowledgeCategory::where('id', $id)->update(['sort_order' => $index]);
        }

        return $this->listing($request->user()->organization_id);
    }

    public function activate(KnowledgeCategory $knowledgeCategory)
    {
        $knowledgeCategory->update(['status' => 'active']);

        return response()->json(['knowledge_category' => $knowledgeCategory]);
    }

    public function deactivate(KnowledgeCategory $knowledgeCategory)
    {
        $knowledgeCategory->update(['status' => 'inactive']);

        return response()->json(['knowledge_category' => $knowledgeCategory]);
    }
}
