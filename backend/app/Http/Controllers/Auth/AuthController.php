<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Password;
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

        $user->forceFill(['last_login_at' => now()])->save();

        // ADR-043: match the underlying session lifetime, not forever() — a
        // longer-lived indicator cookie survives past real session expiry and
        // leaves proxy.ts's optimistic check believing the user is still
        // logged in while every API call 401s server-side.
        Cookie::queue(self::AUTH_INDICATOR_COOKIE, '1', config('session.lifetime'));

        return response()->json([
            'user' => $user->load('organization'),
        ]);
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        Cookie::queue(Cookie::forget(self::AUTH_INDICATOR_COOKIE));

        return response()->noContent();
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $request->user()->load('organization'),
        ]);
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

    /**
     * docs/adr.md ADR-065 #5/#6 — the force-change-on-first-login step for a
     * temporary password issued at account creation or via an admin reset.
     * The flag is only ever cleared by setting a real password here; login
     * and /me both serialize it so the frontend can route the user to the
     * change page. Self-service, any role (leader/agent/platform_admin).
     */
    public function changePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'new_password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => $validated['new_password'],
            'must_change_password' => false,
        ])->save();

        return response()->json([
            'user' => $user->load('organization'),
        ]);
    }

    /**
     * docs/adr.md ADR-068 #1/#4/#6 — self-service forgot-password, request
     * step. Public, no auth. Always the same generic response regardless of
     * whether the email is registered (#4) — Password::sendResetLink()'s own
     * status is deliberately not surfaced, to avoid an email-enumeration
     * leak on a public endpoint. Route carries throttle:6,1 (#6); the
     * broker's own per-email throttle (config/auth.php, 60s) applies inside
     * sendResetLink() regardless.
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        Password::sendResetLink($request->only('email'));

        return response()->json([
            'message' => 'If that email is registered, a password reset link has been sent.',
        ]);
    }

    /**
     * docs/adr.md ADR-068 #1/#7/#8 — self-service forgot-password, reset
     * step. Laravel's built-in broker validates the token (hash + 60min
     * expiry, config/auth.php) and invalidates it on success. Unlike
     * changePassword(), no must_change_password flag is set afterward — the
     * password chosen here is the user's real one, not a temp password to
     * relay (#8).
     */
    public function resetPassword(Request $request)
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            $validated,
            function ($user, $password) {
                $user->forceFill([
                    'password' => $password,
                    'must_change_password' => false,
                ])->save();
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => [__($status)],
            ]);
        }

        return response()->json([
            'message' => 'Your password has been reset.',
        ]);
    }
}
