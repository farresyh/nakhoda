import { NextRequest } from "next/server";
import { LlmUsagePayload, recordLlmUsage } from "@/lib/llmUsage";

export type AiSdkTokenUsage = {
  inputTokens?: number;
  outputTokens?: number;
  inputTokenDetails?: { cacheReadTokens?: number };
};

export async function recordLlmUsageSafe(
  request: NextRequest,
  payload: LlmUsagePayload,
  tag: string,
  signal?: AbortSignal,
): Promise<void> {
  try {
    await recordLlmUsage(request, payload, signal);
  } catch (error) {
    console.error(`[${tag}] failed to record llm usage`, error);
  }
}

export async function recordAiSdkUsageSafe(
  request: NextRequest,
  meta: Pick<LlmUsagePayload, "provider" | "model" | "purpose">,
  usage: AiSdkTokenUsage | undefined,
  tag: string,
  signal?: AbortSignal,
): Promise<void> {
  if (!usage) return;
  await recordLlmUsageSafe(
    request,
    {
      ...meta,
      prompt_tokens: usage.inputTokens,
      cached_tokens: usage.inputTokenDetails?.cacheReadTokens,
      completion_tokens: usage.outputTokens,
    },
    tag,
    signal,
  );
}
