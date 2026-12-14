import type { NextRequest } from "next/server";
import { withChatSignal } from "@/lib/chat/requestBudget";
import { backendFetch } from "@/lib/server/backendFetch";
import { AiAccessError } from "@/lib/ai/accessError";
import { createRouteAbortSignal } from "@/lib/ai/routeError";

export function isRecord(value: unknown): value is Record<string, unknown> {
  return value !== null && typeof value === "object" && !Array.isArray(value);
}

/** Read a fresh Laravel decision. A short service outage is not an expired login. */
export async function readAiAccess(
  request: NextRequest,
  path: "/api/me" | "/api/llm-credentials" | "/api/leader/llm-credentials",
  budget?: AbortSignal,
): Promise<Record<string, unknown>> {
  // Chat and recording already own an end-to-end deadline. Keep its identity.
  // Standalone tools receive a bounded lookup as well as browser cancellation.
  const caller = budget ?? request.signal;
  const lookup = budget ?? createRouteAbortSignal(request.signal, 10_000);
  try {
    const response = await withChatSignal(lookup, () => backendFetch(request, path, {
      method: "GET", cache: "no-store", signal: lookup,
      headers: path !== "/api/me" ? { "X-Internal-Api-Secret": process.env.INTERNAL_API_SECRET ?? "" } : undefined,
    }));
    if (!response.ok) throw AiAccessError.fromStatus(response.status);
    const payload: unknown = await withChatSignal(lookup, () => response.json());
    if (!isRecord(payload)) throw AiAccessError.fromStatus();
    return payload;
  } catch (cause) {
    caller?.throwIfAborted();
    if (cause instanceof AiAccessError) throw cause;
    throw AiAccessError.fromStatus();
  }
}
