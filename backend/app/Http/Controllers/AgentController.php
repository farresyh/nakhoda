<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CredentialDeliveryService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Leader-only agent management (USER-1..USER-5). Not scoped via
 * BelongsToOrganization (see that trait's docblock) — every query here is
 * scoped to auth()->user()->organization_id explicitly instead.
 *
 * docs/adr.md ADR-065 #1/#2 — USER-1's "invite" creates the account and
 * delivers the temp password via the shared CredentialDeliveryService
 * (generate + email + force-change-on-first-login), also still returned
 * once in the response as a fail-safe (ADR-065 #7).
 */
class AgentController extends Controller
{
    public function __construct(private readonly CredentialDeliveryService $credentialDelivery) {}

    public function index(Request $request)
    {
        // USER-4 (docs/adr.md ADR-028 #12) — basic per-agent summary counts,
        // computed here rather than a dedicated endpoint since the whole
        // list is already small (one org's agent roster).
        $agents = User::where('organization_id', $request->user()->organization_id)
            ->where('role', 'agent')
            ->withCount(['conversations', 'endedRoleplaySessions', 'unansweredQuestionsSubmitted'])
            ->withAvg('endedRoleplaySessions as roleplay_avg_score', 'coaching_score')
            ->orderBy('name')
            ->get();

        return response()->json(['agents' => $agents]);
    }

    /**
     * Phase 5 (docs/prd.md §8.10 UQ-5) — the assign dropdown on the
     * unanswered-questions review screen needs the org's leader roster;
     * nothing before this phase needed to list leaders rather than agents.
     */
    public function leaders(Request $request)
    {
        $leaders = User::where('organization_id', $request->user()->organization_id)
            ->where('role', 'leader')
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json(['leaders' => $leaders]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
        ]);

        // docs/adr.md ADR-029 #11/ADR-032 #5 — hard block (422), unlike
        // usage-quota's soft-warn-then-block: agent-count is deterministic
        // and entirely under the leader's own control. Active agents only
        // — deactivating one frees its slot back up (ADR-032 #5).
        $organization = $request->user()->organization;
        $activeAgentCount = User::where('organization_id', $organization->id)
            ->where('role', 'agent')
            ->where('status', 'active')
            ->count();
        // docs/adr.md ADR-044 #11 — null agent_limit (tier=custom,
        // "Unlimited") means never blocked; a bare >= comparison would
        // treat null as 0 and block every org on this tier immediately.
        abort_if(
            $organization->agent_limit !== null && $activeAgentCount >= $organization->agent_limit,
            422,
            "Your team's agent limit for your current plan has been reached. Contact your leader or account manager to increase it."
        );

        $agent = User::create([
            'organization_id' => $request->user()->organization_id,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Str::random(32), // overwritten below by issueTemporaryPassword(); users.password is NOT NULL
            'role' => 'agent',
            'status' => 'active',
        ]);

        $temporaryPassword = $this->credentialDelivery->issueTemporaryPassword($agent);

        return response()->json([
            'agent' => $agent,
            'temporary_password' => $temporaryPassword,
        ], 201);
    }

    public function update(Request $request, User $agent)
    {
        $this->authorizeSameOrganizationAgent($request, $agent);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($agent->id)],
        ]);

        $agent->update($data);

        return response()->json(['agent' => $agent]);
    }

    public function deactivate(Request $request, User $agent)
    {
        $this->authorizeSameOrganizationAgent($request, $agent);

        $agent->update(['status' => 'inactive']);

        return response()->json(['agent' => $agent]);
    }

    public function reactivate(Request $request, User $agent)
    {
        $this->authorizeSameOrganizationAgent($request, $agent);

        $agent->update(['status' => 'active']);

        return response()->json(['agent' => $agent]);
    }

    // docs/adr.md ADR-065 #5 — leader can reset a password for an agent in
    // their own org only (cross-org/leader-on-leader is platform-admin-only,
    // see PlatformUserController::resetPassword).
    public function resetPassword(Request $request, User $agent)
    {
        $this->authorizeSameOrganizationAgent($request, $agent);

        $temporaryPassword = $this->credentialDelivery->issueTemporaryPassword($agent);

        return response()->json([
            'agent' => $agent,
            'temporary_password' => $temporaryPassword,
        ]);
    }

    private function authorizeSameOrganizationAgent(Request $request, User $agent): void
    {
        abort_if(
            $agent->organization_id !== $request->user()->organization_id || ! $agent->isAgent(),
            404
        );
    }
}
