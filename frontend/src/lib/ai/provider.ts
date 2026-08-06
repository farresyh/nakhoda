import { createDeepSeek } from "@ai-sdk/deepseek";
import { createOpenAI } from "@ai-sdk/openai";

/**
 * Single swap-point for the platform-default completion provider (docs/adr.md
 * ADR-006 "AI Provider Portability", ADR-022 #5). Every completion call in
 * this app (ingestion suggestion, Phase 4 chat, Phase 6 coaching report,
 * Phase 8 knowledge builder later) should go through completionModel(), never
 * import an SDK provider directly — swapping providers, or Phase 8 adding
 * per-organization BYOK routing, only ever touches this file.
 */
const deepseek = createDeepSeek({ apiKey: process.env.DEEPSEEK_API_KEY });

export function completionModel() {
  return deepseek("deepseek-chat");
}

/**
 * Roleplay-turn-only override (docs/adr.md ADR-027) — GPT-4o, deliberately
 * NOT completionModel(). A separate swap-point, not a parameter on
 * completionModel(), because this is a beta-test exception for exactly one
 * call site (ROLE-1..6's simulated-customer turn), not a platform-default
 * change — coaching report generation stays on completionModel() (DeepSeek).
 * Uses its own OPENAI_ROLEPLAY_API_KEY, deliberately separate from the
 * OpenAI key(s) used for embeddings, for cost-tracking separation.
 */
const openaiRoleplay = createOpenAI({ apiKey: process.env.OPENAI_ROLEPLAY_API_KEY });

export function roleplayCompletionModel() {
  return openaiRoleplay("gpt-4o");
}
