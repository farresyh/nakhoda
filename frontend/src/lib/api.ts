/**
 * Sanctum SPA client (docs/adr.md ADR-003). Every call goes through this
 * app's own relative paths (/api, /sanctum) — never the backend URL directly
 * — so next.config.ts's rewrite proxy applies and the browser treats the
 * session cookie as same-origin.
 */

function getCookie(name: string): string | undefined {
  return document.cookie
    .split("; ")
    .find((row) => row.startsWith(`${name}=`))
    ?.split("=")[1];
}

async function ensureCsrfCookie(): Promise<void> {
  await fetch("/sanctum/csrf-cookie", { credentials: "include" });
}

export class ApiError extends Error {
  constructor(
    message: string,
    public status: number,
    public errors?: Record<string, string[]>
  ) {
    super(message);
  }
}

async function apiFetch(path: string, options: RequestInit = {}): Promise<Response> {
  const headers = new Headers(options.headers);
  headers.set("Accept", "application/json");
  if (options.body) headers.set("Content-Type", "application/json");

  const xsrfToken = getCookie("XSRF-TOKEN");
  if (xsrfToken) headers.set("X-XSRF-TOKEN", decodeURIComponent(xsrfToken));

  return fetch(path, { ...options, headers, credentials: "include" });
}

type ErrorPayload = { message?: string; errors?: Record<string, string[]> };

async function parseErrorResponse(res: Response): Promise<never> {
  const data: ErrorPayload = await res.json().catch(() => ({}));
  const firstFieldError = data.errors ? Object.values(data.errors)[0]?.[0] : undefined;
  throw new ApiError(firstFieldError ?? data.message ?? "Something went wrong.", res.status, data.errors);
}

export type AuthUser = {
  id: number;
  organization_id: number;
  name: string;
  email: string;
  role: "leader" | "agent";
  status: "active" | "inactive";
  language_preference: string | null;
  organization: {
    id: number;
    name: string;
    display_name: string;
    vertical: string;
  };
};

export async function login(email: string, password: string): Promise<AuthUser> {
  await ensureCsrfCookie();
  const res = await apiFetch("/api/login", {
    method: "POST",
    body: JSON.stringify({ email, password }),
  });
  if (!res.ok) await parseErrorResponse(res);
  const data = await res.json();
  return data.user;
}

export async function logout(): Promise<void> {
  await apiFetch("/api/logout", { method: "POST" });
}

export async function getMe(): Promise<AuthUser | null> {
  const res = await apiFetch("/api/me");
  if (!res.ok) return null;
  const data = await res.json();
  return data.user;
}
