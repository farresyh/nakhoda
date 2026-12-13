import { NextRequest } from "next/server";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * docs/adr.md ADR-069 #4 — POST /api/llm-usage-logs, called from each LLM
 * call-site's existing after() fire-and-forget spot (ADR-023 #7's
 * write-ahead pattern), never awaited before the response is sent. Callers
 * wrap this in their own try/catch (fail-open, confirmed with the founder —
 * a usage-log failure must never be the reason a real chat/roleplay/
 * transcription response breaks).
 *
 * transcription_long isn't a valid purpose here — that path runs entirely
 * in Laravel (DeepInfraTranscriptionService, a queued job), which writes
 * its LlmUsageLog row directly in PHP with no HTTP round-trip.
 */
export type LlmUsagePurpose = "chat" | "roleplay_turn" | "coaching" | "transcription_short" | "knowledge_builder";

export type LlmUsagePayload = {
  provider: string;
  model: string;
  purpose: LlmUsagePurpose;
  prompt_tokens?: number;
  cached_tokens?: number;
  completion_tokens?: number;
  audio_seconds?: number;
};

export async function recordLlmUsage(request: NextRequest, payload: LlmUsagePayload, signal?: AbortSignal): Promise<void> {
  const res = await backendFetch(request, "/api/llm-usage-logs", {
    method: "POST",
    signal,
    body: JSON.stringify(payload),
  });
  if (!res.ok) throw new Error(`llm-usage-logs create failed: ${res.status}`);
}
