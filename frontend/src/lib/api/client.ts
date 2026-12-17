/**
 * Sanctum SPA client (docs/adr.md ADR-003). Every call goes through this
 * app's own relative paths (/api, /sanctum) — never the backend URL directly
 * — so next.config.ts's rewrite proxy applies and the browser treats the
 * session cookie as same-origin.
 *
 * docs/adr.md ADR-072 — this file (and auth.ts, which imports from it) is
 * the ONLY api client code allowed to be reachable from AuthContext/root
 * layout. Never import from ./rest here, and never let a pre-auth page
 * import ./rest directly — that reintroduces the shared-chunk leak ADR-072
 * fixed.
 */

function getCookie(name: string): string | undefined {
  return document.cookie
    .split("; ")
    .find((row) => row.startsWith(`${name}=`))
    ?.split("=")[1];
}

const CSRF_COOKIE = "XSRF-TOKEN";

/** Only a cue to check an existing browser session; never proof of sign-in. */
export function hasCsrfCookie(): boolean {
  return getCookie(CSRF_COOKIE) !== undefined;
}

export async function ensureCsrfCookie(): Promise<void> {
  await fetch("/sanctum/csrf-cookie", { credentials: "include" });
}

export type SignInNotice = { title: string; body: string };

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors?: Record<string, string[]>,
    public signInNotice?: SignInNotice
  ) {
    super(message);
  }
}

export async function apiFetch(path: string, options: RequestInit = {}): Promise<Response> {
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  // FormData (file uploads) must NOT get an explicit Content-Type — the
  // browser sets its own multipart boundary. Only JSON string bodies do.
  if (options.body && typeof options.body === "string") headers.set("Content-Type", "application/json");

  const xsrfToken = getCookie(CSRF_COOKIE);
  if (xsrfToken) headers.set("X-XSRF-TOKEN", decodeURIComponent(xsrfToken));

  return fetch(path, { ...options, headers, credentials: "include" });
}

type ErrorPayload = { message?: string; errors?: Record<string, string[]>; sign_in_notice?: Partial<SignInNotice> };

export async function parseErrorResponse(res: Response): Promise<never> {
  const data: ErrorPayload = await res.json().catch(() => ({}));
  const firstFieldError = data.errors ? Object.values(data.errors)[0]?.[0] : undefined;
  const notice = data.sign_in_notice;
  const signInNotice = res.status === 403 && typeof notice?.title === "string" && typeof notice.body === "string"
    ? { title: notice.title, body: notice.body } : undefined;
  throw new ApiError(firstFieldError ?? data.message ?? "Something went wrong.", res.status, data.errors, signInNotice);
}
