<?php

namespace App\Http\Controllers;

use App\Models\KnowledgeSharingGroup;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-045 — moves ADR-030 #8's PM-manual (`tinker`) sharing-group
 * membership process into the Platform Admin Panel. Behind /api/platform/*'s
 * `platform_admin` middleware only, same as PlatformOrganizationController.
 *
 * CRUD for the group entity itself only (name, roster). Assigning an org TO
 * a group happens on PlatformOrganizationController::assignSharingGroup()
 * instead (ADR-045 #1 — one actual-assign call site, not duplicated here).
 */
class PlatformSharingGroupController extends Controller
{
    public function index()
    {
        $groups = KnowledgeSharingGroup::query()
            ->with(['organizations' => fn ($query) => $query->select(['id', 'name', 'code', 'knowledge_sharing_group_id'])])
            ->orderBy('name')
            ->get();

        return response()->json(['sharing_groups' => $groups]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('knowledge_sharing_groups', 'name')],
        ]);

        $group = KnowledgeSharingGroup::create($data);

        return response()->json(['sharing_group' => $group], 201);
    }

    public function update(Request $request, KnowledgeSharingGroup $sharingGroup)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('knowledge_sharing_groups', 'name')->ignore($sharingGroup->id)],
        ]);

        $sharingGroup->update($data);

        return response()->json(['sharing_group' => $sharingGroup]);
    }

    /**
     * docs/adr.md ADR-045 #2/Consequence — the FK's nullOnDelete already
     * does the actual detach; this only needs to capture the roster BEFORE
     * delete() runs (once the group row is gone, the FK cascade has already
     * nulled every member's knowledge_sharing_group_id, so the relation
     * query would return nothing after the fact).
     */
    public function destroy(KnowledgeSharingGroup $sharingGroup)
    {
        $detachedOrganizations = $sharingGroup->organizations()->select(['id', 'name', 'code'])->get();

        $sharingGroup->delete();

        return response()->json(['detached_organizations' => $detachedOrganizations]);
    }
}
