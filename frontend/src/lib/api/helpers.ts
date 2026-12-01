/**
 * Shared helpers and base response types for authenticated feature-module API
 * clients — docs/adr.md ADR-072. NEVER import this module or its domain
 * siblings from AuthContext, root layout.tsx, or any pre-auth route.
 */

import { apiFetch, parseErrorResponse } from "./client";

export async function leaderFetch<T>(path: string, options: RequestInit = {}): Promise<T> {
  const res = await apiFetch(path, options);
  if (!res.ok) await parseErrorResponse(res);
  // 204 No Content has no body by HTTP spec — fetch() enforces this even if
  // the server tried to write one, so res.json() would throw
  // "Unexpected end of JSON input" here. Every DELETE endpoint in these clients
  // returns 204; callers of those never read the resolved value anyway.
  if (res.status === 204) return undefined as T;
  return res.json();
}

// docs/adr.md ADR-030 — present only on a row shared in from another
// organization's knowledge_sharing_group; absent/undefined for own-org rows.
export type SharingGroupOrigin = {
  id: number;
  display_name: string;
};

export type Paginated<T> = {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
};

// Phase 5 (docs/prd.md §8.10, docs/adr.md ADR-024). USER-1..USER-5's
// AgentController gained `leaders()` alongside this phase — the assign
// dropdown's data source (UQ-5).
export type TeamLeader = { id: number; name: string; email: string };
