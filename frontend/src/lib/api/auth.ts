/**
 * Auth-only API client (docs/adr.md ADR-072). AuthContext and every pre-auth
 * page (/signin, /forgot-password, /reset-password) import ONLY from this
 * file (plus ./client) — never from ./rest, which carries the rest of the
 * app's endpoint surface and must not be reachable from the pre-auth bundle.
 */

import { apiFetch, ensureCsrfCookie, parseErrorResponse } from "./client";

// organization_id/organization are null for role="platform_admin" only
// (docs/adr.md ADR-044 #1) — every leader/agent always has both.
export type AuthUser = {
  id: number;
  organization_id: number | null;
  name: string;
  email: string;
  role: "leader" | "agent" | "platform_admin";
  status: "active" | "inactive";
  // docs/adr.md ADR-065 #5/#6 — set while the account still owes a
  // password change (temporary password from creation/reset). The frontend
  // routes such a user to /change-password on login.
  must_change_password: boolean;
  organization: {
    id: number;
    name: string;
    display_name: string;
    vertical: string;
    // docs/adr.md ADR-046 #6 — sidebar/page gating for org-specific feature
    // modules (e.g. JW Agency's calculator suite), null for platform_admin.
    enabled_modules: string[] | null;
  } | null;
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

// docs/adr.md ADR-065 #6 — force-change-on-first-login; clears the
// must_change_password flag server-side. Any authenticated role.
export async function changePassword(currentPassword: string, newPassword: string): Promise<AuthUser> {
  const res = await apiFetch("/api/change-password", {
    method: "POST",
    body: JSON.stringify({
      current_password: currentPassword,
      new_password: newPassword,
      new_password_confirmation: newPassword,
    }),
  });
  if (!res.ok) await parseErrorResponse(res);
  const data = await res.json();
  return data.user;
}

export async function logout(): Promise<void> {
  await apiFetch("/api/logout", { method: "POST" });
}

// docs/adr.md ADR-068 #1/#4 — request step. Always resolves (backend returns
// the same generic message regardless of whether the email is registered),
// so there's no "email not found" branch to handle here by design.
export async function forgotPassword(email: string): Promise<void> {
  await ensureCsrfCookie();
  const res = await apiFetch("/api/forgot-password", {
    method: "POST",
    body: JSON.stringify({ email }),
  });
  if (!res.ok) await parseErrorResponse(res);
}

// docs/adr.md ADR-068 #1/#7 — reset step; token + email come from the
// emailed link's query string. Throws (invalid/expired token, weak password)
// via the same ApiError path as every other form on this page.
export async function resetPassword(token: string, email: string, password: string): Promise<void> {
  await ensureCsrfCookie();
  const res = await apiFetch("/api/reset-password", {
    method: "POST",
    body: JSON.stringify({
      token,
      email,
      password,
      password_confirmation: password,
    }),
  });
  if (!res.ok) await parseErrorResponse(res);
}

export async function getMe(): Promise<AuthUser | null> {
  const res = await apiFetch("/api/me");
  if (!res.ok) return null;
  const data = await res.json();
  return data.user;
}

export async function updateMe(name: string): Promise<AuthUser> {
  const res = await apiFetch("/api/me", {
    method: "PUT",
    body: JSON.stringify({ name }),
  });
  if (!res.ok) await parseErrorResponse(res);
  const data = await res.json();
  return data.user;
}
