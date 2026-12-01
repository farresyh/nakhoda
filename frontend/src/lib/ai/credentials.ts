import { NextRequest } from "next/server";
import { backendFetch } from "@/lib/server/backendFetch";
import { withChatSignal } from "@/lib/chat/requestBudget";

/**
 * docs/adr.md ADR-035 #1/#2 — real per-request BYOK key routing. Every
 * Next.js-side completion call site (chat, roleplay turn/opening/round-
 * feedback, coaching report, ingestion suggestion) fetches this once at the
 * top of its request and threads the relevant key into completionModel()/
 * roleplayCompletionModel() (src/lib/ai/provider.ts) — never reads env keys
 * directly when byok is active.
 */
export type LlmCredentials = {
  llm_mode: "platform" | "byok";
  deepseek_api_key: string | null;
  openai_api_key: string | null;
  // docs/adr.md ADR-040 #13 — same llm_mode toggle, no separate Groq flag.
  groq_api_key: string | null;
  // docs/adr.md ADR-042 — supersedes ADR-040 #2's Groq pick, same toggle.
  deepinfra_api_key: string | null;
};

const PLATFORM_CREDENTIALS: LlmCredentials = {
  llm_mode: "platform",
  deepseek_api_key: null,
  openai_api_key: null,
  groq_api_key: null,
  deepinfra_api_key: null,
};

export class LlmCredentialAuthError extends Error {
  constructor(
    public readonly status: 401 | 403,
    message = status === 403 ? "This action is not permitted for your account." : "Unauthenticated.",
  ) {
    super(message);
    this.name = "LlmCredentialAuthError";
  }
}

export async function getLlmCredentials(
  request: NextRequest,
  signal?: AbortSignal,
  options?: { failurePolicy: "platform-fallback" | "fail-closed" },
): Promise<LlmCredentials> {
  // The billing policy is an explicit decision, never inferred from whether a
  // caller happens to pass a cancellation signal. Recording passes fail-closed;
  // every other caller keeps the established platform fallback.
  const failClosed = options?.failurePolicy === "fail-closed";
  // Fails open to platform credentials on any network/backend error — same
  // philosophy as checkChatQuota() (docs/adr.md ADR-032 #1) and the
  // gatekeeper (ADR-023 #10): a transient failure to fetch BYOK keys must
  // never be the reason a chat/role-play turn breaks. Worst case for a byok
  // org during an outage is one turn silently billed to the platform
  // instead of them, not a broken feature.
  try {
    // Security Slice 6 MEDIUM fix — this route is now gated by Laravel's
    // 'internal' middleware (docs/adr.md ADR-035 #1/#2 area), since a valid
    // Sanctum session alone doesn't prove the request came from this server
    // rather than the same authenticated user's own browser. This header is
    // the proof; INTERNAL_API_SECRET is never sent to the browser.
    const res = await withChatSignal(signal, () => backendFetch(request, "/api/llm-credentials", {
      method: "GET",
      signal,
      headers: { "X-Internal-Api-Secret": process.env.INTERNAL_API_SECRET ?? "" },
    }));
    if (res.status === 401 || res.status === 403) {
      throw new LlmCredentialAuthError(res.status);
    }
    if (!res.ok) {
      if (failClosed) throw new Error(`Unable to prepare recording credentials (${res.status}).`);
      // Fail open by design on transient backend/server errors (5xx), but never
      // for explicit 401/403 identity/account rejections above.
      console.error(`[ai/credentials] credential lookup returned ${res.status}; using established platform fallback`);

      return PLATFORM_CREDENTIALS;
    }
    return await withChatSignal(signal, () => res.json());
  } catch (error) {
    // Bounded recording callers fail closed; auth/account rejections (401/403)
    // always fail closed across every caller so unauthenticated or deactivated
    // requests can never silently bill platform keys.
    signal?.throwIfAborted();
    if (error instanceof LlmCredentialAuthError || failClosed) throw error;
    console.error("[ai/credentials] credential lookup failed; using established platform fallback");
    return PLATFORM_CREDENTIALS;
  }
}
