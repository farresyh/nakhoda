<?php

namespace App\Http\Controllers;

use App\Models\RoleplayTrainingType;
use Illuminate\Http\Request;

/**
 * ROLE-2 (docs/prd.md §8.5), docs/adr.md ADR-026 #6. index() is agent+leader
 * accessible (both need the list for a scenario-create dropdown); store/
 * update/activate/deactivate are leader-only (routes/api.php). No delete —
 * same active/inactive-only lifecycle as products/knowledge_categories.
 */
class RoleplayTrainingTypeController extends Controller
{
    public function index(Request $request)
    {
        return response()->json([
            'roleplay_training_types' => RoleplayTrainingType::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            // ADR-034 — leader-authored sales methodology, verbatim-injected
            // into the roleplay/coaching prompts. Reusable default for every
            // scenario under this training type (Scenario's own field can
            // override it, ADR-034 #2/#3).
            'evaluation_method' => ['nullable', 'string'],
        ]);

        $trainingType = RoleplayTrainingType::create($data + ['status' => 'active']);

        return response()->json(['roleplay_training_type' => $trainingType], 201);
    }

    public function update(Request $request, RoleplayTrainingType $roleplayTrainingType)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'evaluation_method' => ['sometimes', 'nullable', 'string'],
        ]);

        $roleplayTrainingType->update($data);

        return response()->json(['roleplay_training_type' => $roleplayTrainingType]);
    }

    public function activate(RoleplayTrainingType $roleplayTrainingType)
    {
        $roleplayTrainingType->update(['status' => 'active']);

        return response()->json(['roleplay_training_type' => $roleplayTrainingType]);
    }

    public function deactivate(RoleplayTrainingType $roleplayTrainingType)
    {
        $roleplayTrainingType->update(['status' => 'inactive']);

        return response()->json(['roleplay_training_type' => $roleplayTrainingType]);
    }
}
