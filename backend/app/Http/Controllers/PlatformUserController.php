<?php

namespace App\Http\Controllers;

use App\Models\Organization;
use App\Models\User;
use App\Services\AccountCredentials;
use App\Services\LeaderAcpAccess;

/**
 * docs/adr.md ADR-044 #2, ADR-065 #5 — behind /api/platform/*'s
 * `platform_admin` middleware only. `User` carries no BelongsToOrganization
 * scope (see that trait's docblock / AgentController's own note), so
 * route-model binding here already reaches any org's user with no scope
 * bypass needed — unlike the org-scoped models ADR-044 #2 describes.
 */
class PlatformUserController extends Controller
{
    public function __construct(private readonly AccountCredentials $credentials) {}

    // docs/adr.md ADR-065 #5 — the org-detail page needs the user roster so
    // the platform admin can pick who to reset. `User` carries no
    // BelongsToOrganization scope (see that trait's docblock), so the
    // explicit organization_id filter is the established pattern here
    // (same as AgentController). must_change_password rides along — it's how
    // the page can tell who still owes a password change.
    public function users(Organization $organization, LeaderAcpAccess $access)
    {
        $users = User::where('organization_id', $organization->id)
            ->with('latestAcpDecision')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role', 'status', 'must_change_password']);

        return response()->json(['users' => $users->map(fn (User $member) => [
            ...$member->withoutRelations()->toArray(),
            'acp_assignment' => $access->assignment($member, $organization),
        ])]);
    }

    public function resetPassword(User $user)
    {
        $delivery = $this->credentials->sendTo($user);

        return response()->json([
            'user' => $user,
            'credential_delivery' => $delivery,
        ]);
    }
}
