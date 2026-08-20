<?php

namespace App\Http\Controllers;

use App\Models\RoleplayScenario;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * ROLE-4/12 (docs/prd.md §8.5), docs/adr.md ADR-017, ADR-026 #7. A single
 * agent+leader-accessible resource, not split leader-only vs agent routes —
 * ownership (created_by) is what scopes behavior, not the route:
 *
 * - store(): a leader creates a shared scenario (created_by=null); an agent
 *   creates their own private one (created_by=self). Same endpoint, no
 *   approval/draft-publish gate (unlike Knowledge Library — a scenario is a
 *   training situation, not a governed fact).
 * - index(): a leader sees every scenario in the org (including every
 *   agent's private ones, for audit — ADR-026 #7); an agent sees only shared
 *   ones plus their own (RoleplayScenario::visibleTo()). Both also see
 *   active/shared scenarios from sibling orgs in the same sharing group
 *   (ADR-044 #14, visibleToOrganization() — a sibling's private scenarios
 *   never appear here regardless of role, applySharedConstraints() on the
 *   model already excludes them at the query level).
 * - update()/activate()/deactivate(): a leader may only touch shared
 *   (created_by=null) scenarios; an agent may only touch their own. Neither
 *   may touch another agent's private scenario — a leader's visibility into
 *   it is read-only (index() only).
 *
 * docs/adr.md ADR-071 #4 — the one exception to "no approval/draft-publish
 * gate" above: store() with creation_method=ai_scenario_builder defaults
 * status to 'inactive' instead of 'active', so an unreviewed AI draft can't
 * be Started by anyone until the leader reviews it and flips the existing
 * Activate toggle. Every other creation_method (including the implicit
 * 'manual' default) is completely unaffected.
 */
class RoleplayScenarioController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $query = RoleplayScenario::visibleToOrganization($user->organization_id)
            ->with(['trainingType', 'product', 'creator']);

        if (! $user->isLeader()) {
            $query->visibleTo($user);
        }

        return response()->json([
            'roleplay_scenarios' => $query->orderBy('title')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $organizationId = $user->organization_id;

        $data = $request->validate([
            // ADR-039 #7 — training type is optional; blank = uncategorized
            // scenario (shows as "—" in the UI). No methodology inherits from
            // it anymore — methodology is a single embedded default.
            'training_type_id' => ['nullable', Rule::exists('roleplay_training_types', 'id')->where('organization_id', $organizationId)],
            'product_id' => ['nullable', Rule::exists('products', 'id')->where('organization_id', $organizationId)],
            'title' => ['required', 'string', 'max:255'],
            'customer_personality' => ['required', 'string', 'max:255'],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
            'situation_brief' => ['required', 'string'],
            // ADR-071 #4/#5 — Scenario Builder's only new inputs. Every
            // existing caller (manual leader/agent create) omits both, so
            // creation_method defaults 'manual' and status stays 'active'
            // exactly as before.
            'creation_method' => ['nullable', Rule::in(['manual', 'ai_scenario_builder'])],
            'source_conversation_id' => ['nullable', Rule::exists('conversations', 'id')->where('organization_id', $organizationId)],
        ]);

        $creationMethod = $data['creation_method'] ?? 'manual';

        $scenario = RoleplayScenario::create($data + [
            'created_by' => $user->isLeader() ? null : $user->id,
            // ADR-071 #4 — an AI-drafted scenario starts inactive so it
            // can't be Started by anyone until the leader reviews and
            // Activates it via the existing toggle; every other create path
            // is unchanged.
            'status' => $creationMethod === 'ai_scenario_builder' ? 'inactive' : 'active',
            'creation_method' => $creationMethod,
        ]);

        return response()->json(['roleplay_scenario' => $scenario->load(['trainingType', 'product', 'creator'])], 201);
    }

    public function update(Request $request, RoleplayScenario $roleplayScenario)
    {
        $this->authorizeEdit($request, $roleplayScenario);

        $organizationId = $request->user()->organization_id;

        $data = $request->validate([
            'training_type_id' => ['sometimes', 'nullable', Rule::exists('roleplay_training_types', 'id')->where('organization_id', $organizationId)],
            'product_id' => ['sometimes', 'nullable', Rule::exists('products', 'id')->where('organization_id', $organizationId)],
            'title' => ['sometimes', 'string', 'max:255'],
            'customer_personality' => ['sometimes', 'string', 'max:255'],
            'difficulty' => ['sometimes', Rule::in(['easy', 'medium', 'hard'])],
            'situation_brief' => ['sometimes', 'string'],
        ]);

        $roleplayScenario->update($data);

        return response()->json(['roleplay_scenario' => $roleplayScenario->load(['trainingType', 'product', 'creator'])]);
    }

    public function activate(Request $request, RoleplayScenario $roleplayScenario)
    {
        $this->authorizeEdit($request, $roleplayScenario);

        $roleplayScenario->update(['status' => 'active']);

        return response()->json(['roleplay_scenario' => $roleplayScenario]);
    }

    public function deactivate(Request $request, RoleplayScenario $roleplayScenario)
    {
        $this->authorizeEdit($request, $roleplayScenario);

        $roleplayScenario->update(['status' => 'inactive']);

        return response()->json(['roleplay_scenario' => $roleplayScenario]);
    }

    /**
     * Shared (created_by=null) → leader only. Private → owning agent only.
     * Never the other way around, and never a different agent — a leader's
     * access to another agent's private scenario is read-only (index()).
     */
    private function authorizeEdit(Request $request, RoleplayScenario $roleplayScenario): void
    {
        $user = $request->user();

        if ($roleplayScenario->created_by === null) {
            abort_if(! $user->isLeader(), 403, 'Only a leader can edit a shared scenario.');
        } else {
            abort_if($roleplayScenario->created_by !== $user->id, 403, 'Not your scenario.');
        }
    }
}
