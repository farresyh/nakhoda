<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeCategory;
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
        return response()->json([
            'knowledge_categories' => KnowledgeCategory::visibleToOrganization(auth()->user()->organization_id)
                ->with('organization')
                ->orderBy('sort_order')
                ->get(),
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

        // Must match index()'s query exactly — a plain ::orderBy()->get() here
        // (fixed OrganizationScope-only) dropped every sibling-org shared
        // category from the response, so the frontend's setCategories(updated)
        // wiped them from the list until a manual refresh re-fetched via index().
        return response()->json([
            'knowledge_categories' => KnowledgeCategory::visibleToOrganization(auth()->user()->organization_id)
                ->with('organization')
                ->orderBy('sort_order')
                ->get(),
        ]);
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
