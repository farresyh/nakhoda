<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountCredentials;
use App\Services\LeaderAcpAccess;
use App\Services\OrganizationSignInNotice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Sanctum SPA session auth (docs/adr.md ADR-003) — session/cookie based, no
 * token is ever returned to the client. The frontend must call
 * GET /sanctum/csrf-cookie once before POSTing here.
 */
class AuthController extends Controller
{
    public function __construct(private readonly AccountCredentials $credentials, private readonly LeaderAcpAccess $acp) {}

    public function login(Request $request, OrganizationSignInNotice $notice)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        // SessionGuard runs this callback only after it verifies the password.
        // Reject a blocked identity before it can create a logged-in session.
        $denied = null;
        $accepted = Auth::guard('web')->attemptWhen($credentials, function (User $user) use (&$denied): bool {
            if ($user->status === 'active' && ! $user->organizationBlocksAccess()) {
                return true;
            }

            $denied = $user;

            return false;
        });

        if (! $accepted) {
            if ($denied === null) {
                throw ValidationException::withMessages([
                    'email' => 'These credentials do not match our records.',
                ]);
            }

            $this->logout($request);

            if ($denied->status !== 'active') {
                throw ValidationException::withMessages([
                    'email' => 'This account has been deactivated.',
                ]);
            }

            $copy = $notice->forBlockedMember($denied);

            return response()->json([
                // Existing portal versions read only this field.
                'message' => $copy['title'].' '.$copy['body'],
                'sign_in_notice' => $copy,
            ], 403, ['Cache-Control' => 'private, no-store']);
        }

        $user = Auth::user();
        $request->session()->regenerate();
        $request->session()->put(AccountCredentials::SESSION_VERSION, $user->credential_version);

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json([
            'user' => $this->sessionProfile($user),
        ]);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $this->sessionProfile($request->user()),
        ]);
    }

    private function sessionProfile(User $user): array
    {
        if (! $user->must_change_password) {
            $user->loadMissing('organization');
            // Snapshot first: never serialize the individual grant/audit relation with /me.
            $profile = $user->withoutRelation('latestAcpDecision')->toArray();
            $profile['capabilities'] = ['majestic_acp' => $this->acp->allows($user)];

            return $profile;
        }

        return [
            ...$user->only(['id', 'organization_id', 'name', 'email', 'role', 'status', 'must_change_password']),
            'organization' => null,
        ];
    }

    // ADR-048 companion piece — real save for /profile, replacing the old
    // TailAdmin scaffold's console.log stub. Name only: email/role/org are
    // account-level (email doubles as login identity under Sanctum, role/org
    // are admin-managed), not user-self-editable here.
    public function update(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $user->forceFill($validated)->save();

        return response()->json([
            'user' => $this->sessionProfile($user),
        ]);
    }

    /** ADR-111: finish an old first-login flow without granting product access first. */
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string', 'min:8', 'different:current_password', 'confirmed'],
        ]);

        $user = $this->credentials->change($request->user(), $validated['current_password'], $validated['new_password']);

        if ($request->hasSession() && Auth::guard('web')->id() === $user->id) {
            // Sanctum saves the web guard's password hash after this
            // response. Point it at the saved identity, not the pre-change
            // model, so the browser that just changed it stays signed in.
            Auth::guard('web')->setUser($user);
            $request->session()->regenerate(true);
            $request->session()->put(AccountCredentials::SESSION_VERSION, $user->credential_version);
        }

        return response()->json(['user' => $this->sessionProfile($user)]);
    }

    /** Public response is intentionally identical even when email delivery fails. */
    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);
        $this->credentials->requestRecovery($data['email']);

        return response()->json([
            'message' => 'If that email is registered, a password reset link has been sent.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $this->credentials->redeem($validated['email'], $validated['token'], $validated['password']);
        if ($user === null) {
            throw ValidationException::withMessages([
                'email' => ['This link is invalid or expired. Request a new one.'],
            ]);
        }

        // If the account reset its password from a signed-in or pending
        // browser, sign out only that account and require the new credential.
        if ($request->hasSession() && Auth::guard('web')->id() === $user->id) {
            $this->logout($request);
        }

        return response()->json([
            'message' => 'Your password has been reset.',
        ]);
    }
}
