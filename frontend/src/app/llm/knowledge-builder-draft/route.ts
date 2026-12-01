import { NextRequest, NextResponse } from "next/server";
import * as Sentry from "@sentry/nextjs";
import { NoObjectGeneratedError } from "ai";
import { KnowledgeBuilderError, generateKnowledgeBuilderDraft } from "@/lib/ai/knowledgeBuilder";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * BUILD-3/4/7 (docs/prd.md §8.9), docs/adr.md ADR-035 #5 — "Generate Draft".
 * Creates the actual draft `knowledge_item` via the existing
 * KnowledgeItemController::store() — see knowledgeBuilder.ts's docblock.
 */
export const maxDuration = 300;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const conversationId = body?.conversationId;

  if (typeof conversationId !== "number") {
    return NextResponse.json({ message: "conversationId is required." }, { status: 422 });
  }

  try {
    const result = await generateKnowledgeBuilderDraft(request, conversationId);
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof KnowledgeBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    if (NoObjectGeneratedError.isInstance(error)) {
      // Tracked so a recurring pattern here (not just a one-off) tells us
      // 16000 (knowledgeBuilder.ts's maxOutputTokens) needs revisiting.
      Sentry.captureException(error);
      return NextResponse.json(
        { message: "This draft is too large or detailed to generate in one go. Try starting a new conversation to split the content into a separate entry." },
        { status: 502 }
      );
    }
    console.error("[llm/knowledge-builder-draft] unexpected error", error);
    Sentry.captureException(error);
    return NextResponse.json({ message: "Could not generate a draft right now. Please try again." }, { status: 502 });
  }
}
