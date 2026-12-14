import type { NextRequest } from "next/server";
import { readAiAccess } from "@/lib/ai/accessCheck";
import { AiAccessError } from "@/lib/ai/accessError";

type Provider = "deepseek" | "openai";
export type LlmCredentials<P extends Provider> = Record<P, string | undefined>;

/** ADR-115: only verified platform mode may hand an SDK an undefined key. */
export async function getLlmCredentials<P extends Provider>(
  request: NextRequest,
  audience: "member" | "leader",
  providers: readonly [P, ...P[]],
  signal?: AbortSignal,
): Promise<LlmCredentials<P>> {
  const path = audience === "leader" ? "/api/leader/llm-credentials" : "/api/llm-credentials";
  const data = await readAiAccess(request, path, signal);
  if (data.llm_mode !== "platform" && data.llm_mode !== "byok") throw AiAccessError.fromStatus();
  const keys = {} as LlmCredentials<P>;
  for (const provider of providers) {
    const key = data[`${provider}_api_key`];
    if (data.llm_mode === "platform" && key === null) {
      keys[provider] = undefined;
    } else if (data.llm_mode === "byok" && typeof key === "string" && key.trim()) {
      keys[provider] = key.trim();
    } else if (data.llm_mode === "byok" && (key === null || (typeof key === "string" && !key.trim()))) {
      throw new AiAccessError(503, "The organization's AI key is not configured for this feature. Please ask your leader to check AI settings.");
    } else {
      throw AiAccessError.fromStatus();
    }
  }
  return keys;
}
