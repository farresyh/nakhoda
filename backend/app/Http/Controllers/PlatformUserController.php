<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CredentialDeliveryService;

/**
 * docs/adr.md ADR-044 #2, ADR-065 #5 — behind /api/platform/*'s
 * `platform_admin` middleware only. `User` carries no BelongsToOrganization
 * scope (see that trait's docblock / AgentController's own note), so
 * route-model binding here already reaches any org's user with no scope
 * bypass needed — unlike the org-scoped models ADR-044 #2 describes.
 */
class PlatformUserController extends Controller
{
    public function __construct(private readonly CredentialDeliveryService $credentialDelivery) {}

    public function resetPassword(User $user)
    {
        $temporaryPassword = $this->credentialDelivery->issueTemporaryPassword($user);

        return response()->json([
            'user' => $user,
            'temporary_password' => $temporaryPassword,
        ]);
    }
}
