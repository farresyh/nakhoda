<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountCredentials;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\ValidationException;

/**
 * Sanctum SPA session auth (docs/adr.md ADR-003) — session/cookie based, no
 * token is ever returned to the client. The frontend must call
 * GET /sanctum/csrf-cookie once before POSTing here.
 *
 * AUTH_INDICATOR_COOKIE exists only so frontend/src/proxy.ts can do an
 * optimistic "is someone logged in" check without a DB call. Laravel's own
 * session cookie is NOT a valid signal for that — it's issued to every
 * visitor, authenticated or not (StartSession runs regardless of login state),
 * so its mere presence doesn't mean logged in; using it that way was a real
 * bug caught by manual testing (logout left a fresh anonymous session cookie
 * behind, so the optimistic check still thought someone was logged in).
 * This cookie carries no session data — httponly is fine since Proxy reads
 * the Cookie header server-side, not via document.cookie — and every real
 * authorization decision still happens server-side regardless of this cookie.
 */
class AuthController extends Controller
{
    public const AUTH_INDICATOR_COOKIE = 'nakhoda_authed';

    public function __construct(private readonly AccountCredentials $credentials) {}

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, remember: false)) {
            throw ValidationException::withMessages([
                'email' => 'These credentials do not match our records.',
            ]);
        }

        $user = Auth::user();

        if ($user->status !== 'active') {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'This account has been deactivated.',
            ]);
        }

        $request->session()->regenerate();
        $request->session()->put(AccountCredentials::SESSION_VERSION, $user->credential_version);

        $user->forceFill(['last_login_at' => now()])->save();

        // ADR-043: match the underlying session lifetime, not forever() — a
        // longer-lived indicator cookie survives past real session expiry and
        // leaves proxy.ts's optimistic check believing the user is still
        // logged in while every API call 401s server-side.
        Cookie::queue(self::AUTH_INDICATOR_COOKIE, '1', config('session.lifetime'));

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

        Cookie::queue(Cookie::forget(self::AUTH_INDICATOR_COOKIE));

        return response()->noContent();
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $this->sessionProfile($request->user()),
        ]);
    }

    private function sessionProfile(User $user): User|array
    {
        if (! $user->must_change_password) {
            return $user->load('organization');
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
            'user' => $user->load('organization'),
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
