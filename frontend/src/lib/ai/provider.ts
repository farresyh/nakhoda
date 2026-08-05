import { createDeepSeek } from "@ai-sdk/deepseek";

/**
 * Single swap-point for the platform-default completion provider (docs/adr.md
 * ADR-006 "AI Provider Portability", ADR-022 #5). Every completion call in
 * this app (ingestion suggestion now; Phase 4 chat, Phase 6 roleplay/coaching,
 * Phase 8 knowledge builder later) should go through completionModel(), never
 * import an SDK provider directly — swapping providers, or Phase 8 adding
 * per-organization BYOK routing, only ever touches this file.
 */
const deepseek = createDeepSeek({ apiKey: process.env.DEEPSEEK_API_KEY });

export function completionModel() {
  return deepseek("deepseek-chat");
}
