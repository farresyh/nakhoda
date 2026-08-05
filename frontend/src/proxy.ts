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
const PUBLIC_ROUTES = ["/signin"];

export function proxy(request: NextRequest) {
  const { pathname } = request.nextUrl;
  const isAuthed = request.cookies.has(AUTH_INDICATOR_COOKIE);
  const isPublicRoute = PUBLIC_ROUTES.includes(pathname);

  if (!isAuthed && !isPublicRoute) {
    return NextResponse.redirect(new URL("/signin", request.url));
  }

  if (isAuthed && isPublicRoute) {
    return NextResponse.redirect(new URL("/", request.url));
  }

  return NextResponse.next();
}

export const config = {
  matcher: ["/((?!_next/static|_next/image|favicon.ico|images|api|sanctum).*)"],
};
