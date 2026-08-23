<?php

namespace App\Http\Controllers;

use App\Models\ClientRecord;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * docs/adr.md ADR-077 — Client Tracker, generic for every org (not
 * module-gated). Agent+leader accessible via the bare route group — #2's
 * visibility split is enforced inside each method, same pattern as
 * SupportTicketController (ADR-070 #1):
 *
 * - index(): agent sees own records only; leader sees the whole org, eager
 *   loaded with the owner so the leader-only Owner column can render.
 * - store(): anyone can create their own record (created_by = the caller).
 * - update()/destroy(): owner-only — a leader is NOT the owner of an
 *   agent's record, so those 403 even though the leader can read them
 *   (view-only, enforced server-side, not just hidden in the UI).
 *
 * Route-model binding is already org-confined by OrganizationScope — a
 * record belonging to another organization 404s before these methods run.
 */
class ClientRecordController extends Controller
{
    public function index(Request $request)
    {
        $query = ClientRecord::with('creator:id,name');

        if ($request->user()->isAgent()) {
            $query->where('created_by', $request->user()->id);
        }

        // ADR-077 #5 — server-side search/filter over the org-scoped set;
        // pagination itself stays client-side (DataTable primitive).
        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('client_name', 'like', "%{$search}%")
                    ->orWhere('ic_number', 'like', "%{$search}%")
                    ->orWhere('certificate_number', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%");
            });
        }

        if ($policyStatus = $request->query('policy_status')) {
            $query->where('policy_status', $policyStatus);
        }

        if ($paymentStatus = $request->query('payment_status')) {
            $query->where('payment_status', $paymentStatus);
        }

        return response()->json([
            'client_records' => $query->orderByDesc('date')->orderByDesc('created_at')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $record = ClientRecord::create($data + ['created_by' => $request->user()->id]);

        return response()->json(['client_record' => $record->load('creator:id,name')], 201);
    }

    public function update(Request $request, ClientRecord $clientRecord)
    {
        abort_if($clientRecord->created_by !== $request->user()->id, 403, 'Not your client record.');

        $data = $this->validated($request, forUpdate: true);

        $clientRecord->update($data);

        return response()->json(['client_record' => $clientRecord->load('creator:id,name')]);
    }

    public function destroy(Request $request, ClientRecord $clientRecord)
    {
        abort_if($clientRecord->created_by !== $request->user()->id, 403, 'Not your client record.');

        $clientRecord->delete();

        return response()->json(status: 204);
    }

    /**
     * Shared validation for store()/update(). Every field except
     * client_name/date is optional (ADR-077 #4).
     */
    private function validated(Request $request, bool $forUpdate = false): array
    {
        $base = $forUpdate ? 'sometimes' : 'required';
        $optional = $forUpdate ? 'nullable' : 'nullable';

        return $request->validate([
            'client_name' => [$base, 'string', 'max:255'],
            'date' => [$base, 'date'],
            'ic_number' => [$optional, 'string', 'max:20'],
            'certificate_number' => [$optional, 'string', 'max:255'],
            'phone_number' => [$optional, 'string', 'max:20'],
            'payment_status' => [$optional, Rule::in(['done', 'pending'])],
            'monthly_sen' => [$optional, 'integer', 'min:0'],
            'payment_collected' => [$optional, Rule::in([1, 2, 3])],
            'payment_method' => [$optional, Rule::in(['biro_angkasa', 'card', 'bank'])],
            'due_date' => [$optional, 'date'],
            'issue_date' => [$optional, 'date'],
            'policy_status' => [$optional, Rule::in(['inforce', 'lapsed', 'pending'])],
            'wasiat' => [$optional, 'boolean'],
            'birthday' => [$optional, 'date'],
            'area' => [$optional, 'string', 'max:255'],
            'school_name' => [$optional, 'string', 'max:255'],
            'retired' => [$optional, 'boolean'],
        ]);
    }
}
