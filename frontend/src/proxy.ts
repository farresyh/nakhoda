import { NextRequest, NextResponse } from "next/server";

/**
 * Next.js 16 renamed Middleware to Proxy (same mechanism) — see
 * node_modules/next/dist/docs/01-app/01-getting-started/16-proxy.md.
 *
 * This is an OPTIMISTIC check only, per Next's own guidance: Proxy must not do
 * session/DB lookups. Real authorization is always enforced by Laravel
 * (auth:sanctum + account.active + leader middleware, docs/adr.md ADR-003) —
 * this only avoids flashing a protected page before a client-side redirect
 * would kick in.
 *
 * Deliberately NOT checking Laravel's own session cookie here — it's issued
 * to every visitor (StartSession runs whether or not you're logged in), so
 * its presence doesn't mean "authenticated". Login/logout instead set/clear a
 * dedicated `nakhoda_authed` indicator cookie (AuthController) specifically
 * for this check. Caught by manual testing: using the session cookie made
 * logout appear to silently no-op, since a fresh anonymous session cookie
 * gets issued immediately after and this check couldn't tell the difference.
 */
const AUTH_INDICATOR_COOKIE = "nakhoda_authed";
// docs/adr.md ADR-068 — /forgot-password and /reset-password are the whole
// point for a logged-out visitor; omitting them here sent every unauthed
// request straight back to /signin before the page could ever render (a real
// production bug caught live, not a hypothetical — see docs/progress.md).
const SIGN_IN_ROUTES = ["/signin", "/platform/login"];
const RECOVERY_ROUTES = ["/forgot-password", "/reset-password"];

// docs/progress.md follow-up #12/#15 — the platform console is an alias of
// the same app (no separate deployment), so a bare visit to its root would
// otherwise land on the product side (/signin). This host check only reroutes
// the ROOT path of the console domain to the platform side; everything else
// keeps its normal routing (role gating is client-side, ADR-044 #3/#5).
const CONSOLE_HOST = "console.appnakhoda.com";

export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const hostname = request.nextUrl.hostname;
  const isAuthed = request.cookies.has(AUTH_INDICATOR_COOKIE);
  const isPublicRoute = SIGN_IN_ROUTES.includes(pathname);

  // Recovery must work in an already signed-in browser as well as a signed
  // out one. The credential URL is single-use, but shouldn't be cached or
  // sent as a referrer; the form also clears it from the URL after capture.
  if (RECOVERY_ROUTES.includes(pathname)) {
    const response = NextResponse.next();
    response.headers.set("Cache-Control", "private, no-store");
    response.headers.set("Referrer-Policy", "no-referrer");
    return response;
  }

  // docs/adr.md ADR-044 #3/#5 — this still can't tell WHICH role the
  // authed cookie belongs to (no DB lookup here, same constraint as
  // above), only which "side" a URL belongs to, so it sends an unauthed
  // /platform/* visitor to the admin console's own login instead of the
  // product's. The precise role check (does this authed user actually
  // have role=platform_admin, and the reverse) happens client-side in
  // (guarded)/layout.tsx and (admin)/layout.tsx — this is coarse routing,
  // not the real gate.
  const consoleLanding = hostname === CONSOLE_HOST && pathname === "/";
  const isPlatformRoute = pathname.startsWith("/platform") || consoleLanding;
  const signInPath = isPlatformRoute ? "/platform/login" : "/signin";
  const authedHomePath = isPlatformRoute ? "/platform/organizations" : "/";

  if (!isAuthed && !isPublicRoute) {
    return NextResponse.redirect(new URL(signInPath, request.url));
  }

  if (isAuthed && isPublicRoute) {
    return NextResponse.redirect(new URL(authedHomePath, request.url));
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/((?!_next/static|_next/image|favicon.ico|images|api|sanctum).*)"],
};
