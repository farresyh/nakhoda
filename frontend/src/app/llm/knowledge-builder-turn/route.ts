import { NextRequest, NextResponse } from "next/server";
import { KnowledgeBuilderError, handleKnowledgeBuilderTurn } from "@/lib/ai/knowledgeBuilder";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * BUILD-1/2 (docs/prd.md §8.9), docs/adr.md ADR-035 #5. /llm/* namespace
 * (ADR-004/ADR-022 #5).
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const conversationId = body?.conversationId ?? null;
  const message = body?.message;

  if (typeof message !== "string" || (conversationId !== null && typeof conversationId !== "number")) {
    return NextResponse.json({ message: "message is required." }, { status: 422 });
  }

  try {
    const result = await handleKnowledgeBuilderTurn(request, { conversationId, message });
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof KnowledgeBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/knowledge-builder-turn] unexpected error", error);
    return NextResponse.json({ message: "The assistant couldn't respond right now. Please try again." }, { status: 502 });
  }
}
