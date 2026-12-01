import { createDeepSeek } from "@ai-sdk/deepseek";
import { createOpenAI } from "@ai-sdk/openai";

/**
 * Single swap-point for the platform-default completion provider (docs/adr.md
 * ADR-006 "AI Provider Portability", ADR-022 #5). Every completion call in
 * this app (ingestion suggestion, Phase 4 chat, Phase 6 coaching report,
 * Phase 8 knowledge builder) should go through completionModel(), never
 * import an SDK provider directly — swapping providers only ever touches
 * this file.
 *
 * `apiKey` (docs/adr.md ADR-035 #1/#2) — pass the org's own decrypted BYOK
 * DeepSeek key (from getLlmCredentials(), src/lib/ai/credentials.ts) when
 * `llm_mode=byok`; omitted, falls back to the platform's module-level
 * client exactly as before ADR-035 — zero behavior change for platform-mode
 * orgs (the overwhelming majority today).
 */
const deepseek = createDeepSeek({ apiKey: process.env.DEEPSEEK_API_KEY });

/**
 * The one owner of the completion model id (docs/adr.md ADR-006 portability).
 *
 * It is pinned to an explicit provider id rather than the `deepseek-chat` alias:
 * the provider no longer lists that alias in `GET /models` (checked 2026-10-26 —
 * only `deepseek-flash` and `deepseek-v4-pro` are listed), so an alias that
 * silently re-points is a model swap nobody chose. Every usage record and the
 * re-ranker log also carry this constant, so what telemetry says was billed and
 * what was actually requested cannot drift apart.
 */
export const COMPLETION_MODEL_ID = "deepseek-flash";
export const ROLEPLAY_MODEL_ID = "gpt-4o";
export const WEB_SEARCH_MODEL_ID = "gpt-4o-mini";
export const TRANSCRIPTION_MODEL_ID = "gpt-transcribe";

export function completionModel(apiKey?: string) {
  const client = apiKey ? createDeepSeek({ apiKey }) : deepseek;
  return client(COMPLETION_MODEL_ID);
}

/**
 * Roleplay-turn-only override (docs/adr.md ADR-027) — GPT-4o, deliberately
 * NOT completionModel(). A separate swap-point, not a parameter on
 * completionModel(), because this is a beta-test exception for exactly one
 * call site (ROLE-1..6's simulated-customer turn), not a platform-default
 * change — coaching report generation stays on completionModel() (DeepSeek).
 * Uses its own OPENAI_ROLEPLAY_API_KEY, deliberately separate from the
 * OpenAI key(s) used for embeddings, for cost-tracking separation — a BYOK
 * org's own `apiKey` covers both instead (ADR-035 #1's "one OpenAI key per
 * org" decision; that internal platform-side split doesn't apply to them).
 */
const openaiRoleplay = createOpenAI({ apiKey: process.env.OPENAI_ROLEPLAY_API_KEY });

export function roleplayCompletionModel(apiKey?: string) {
  const client = apiKey ? createOpenAI({ apiKey }) : openaiRoleplay;
  return client(ROLEPLAY_MODEL_ID);
}
