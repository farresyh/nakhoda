import { NextRequest } from "next/server";

/**
 * Server-side (Route Handler) counterpart to src/lib/api.ts, which is
 * browser-only. next.config.ts's rewrite proxy only applies to requests the
 * browser sends to this app's own origin — a fetch() made from inside a
 * Route Handler is a plain outbound request that never goes through that
 * rewrite, so it must hit BACKEND_URL directly and forward the leader's own
 * Sanctum cookies by hand (this process has no session of its own).
 *
 * First caller: src/app/llm/ingestion-suggest/route.ts (docs/adr.md ADR-022
 * #5) — the first Next.js-side LLM completion call, and the first place this
 * app talks to Laravel from the server rather than the browser.
 */
const BACKEND_URL = process.env.BACKEND_URL ?? "http://localhost:8000";

function getCookieValue(cookieHeader: string | null, name: string): string | undefined {
  return cookieHeader
    ?.split("; ")
    .find((row) => row.startsWith(`${name}=`))
    ?.split("=")[1];
}

export async function backendFetch(
  incoming: NextRequest,
  path: string,
  options: RequestInit = {}
): Promise<Response> {
  const cookieHeader = incoming.headers.get("cookie");
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  if (options.body) headers.set("Content-Type", "application/json");
  if (cookieHeader) headers.set("Cookie", cookieHeader);
  // Sanctum's EnsureFrontendRequestsAreStateful only treats a request as
  // cookie-authenticated (vs. requiring a bearer token) when its
  // Referer/Origin host matches SANCTUM_STATEFUL_DOMAINS — a plain server-side
  // fetch() sets neither by default, so without this every call here 401s
  // even with a valid forwarded session cookie. Found by testing this for
  // real, not by inspection — see docs/adr.md ADR-022.
  headers.set("Referer", incoming.nextUrl.origin);
  headers.set("Origin", incoming.nextUrl.origin);

  const xsrfToken = getCookieValue(cookieHeader, "XSRF-TOKEN");
  if (xsrfToken) headers.set("X-XSRF-TOKEN", decodeURIComponent(xsrfToken));

  return fetch(`${BACKEND_URL}${path}`, { ...options, headers });
}
