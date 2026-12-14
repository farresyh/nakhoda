import { NextRequest, NextResponse } from "next/server";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal, llmAuthErrorResponse } from "@/lib/ai/routeError";
import { generateFollowUps } from "@/lib/chat/followUps";
import { getOrgLanguage } from "@/lib/chat/completion";
import { recordLlmUsage } from "@/lib/llmUsage";
import { logChatError } from "@/lib/chat/diagnostics";
import { COMPLETION_MODEL_ID } from "@/lib/ai/provider";

/**
 * docs/adr.md ADR-081 — client-initiated, fired after the main answer
 * stream (/llm/chat) finishes. Deliberately NOT part of that stream (see
 * ADR-081 Decision #1) and NOT quota-gated (Decision #5) — this only ever
 * fires downstream of a turn that already passed checkChatQuota() and
 * reached response_status='answered'. Cost is still recorded (purpose
 * 'chat', folded into the same figure as the main turn per the founder's
 * explicit call, not a new enum value).
 *
 * Ephemeral by design — no persistence, nothing to fetch back later. On any
 * failure the caller gets a non-2xx and silently shows nothing (ADR-081 #7,
 * no retry, no fallback to a static list).
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);

  if (typeof body?.question !== "string" || !body.question.trim() || typeof body?.answer !== "string" || !body.answer.trim()) {
    return NextResponse.json({ message: "question and answer are required." }, { status: 422 });
  }

  try {
    const [credentials, orgLanguage] = await Promise.all([getLlmCredentials(request, "member", ["deepseek"]), getOrgLanguage(request)]);
    const { suggestions, usage } = await generateFollowUps(
      body.question,
      body.answer,
      credentials.deepseek,
      orgLanguage,
      createRouteAbortSignal(request.signal),
    );

    // docs/adr.md ADR-081 #5 — fail-open, isolated try/catch: a usage-log
    // failure must never turn an otherwise-successful suggestions response
    // into an error. Folded into the existing 'chat' purpose, not a new
    // enum value (founder's explicit call during grilling).
    try {
      await recordLlmUsage(request, {
        provider: "deepseek",
        model: COMPLETION_MODEL_ID,
        purpose: "chat",
        prompt_tokens: usage.inputTokens,
        cached_tokens: usage.inputTokenDetails.cacheReadTokens,
        completion_tokens: usage.outputTokens,
      });
    } catch (error) {
      logChatError("followup_usage", error);
    }

    return NextResponse.json({ suggestions });
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    logChatError("followups", error);
    return NextResponse.json({ message: "Could not generate follow-up suggestions." }, { status: 502 });
  }
}
