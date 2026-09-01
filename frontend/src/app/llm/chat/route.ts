import { NextRequest, NextResponse } from "next/server";
import { ChatError, handleChatMessage } from "@/lib/chat/completion";

/**
 * Phase 4 Knowledge Assistant chat turn (docs/prd.md §8.3). Same /llm/*
 * namespace as ingestion-suggest (ADR-004/ADR-022 #5) — deliberately not
 * under /api/*, which next.config.ts's rewrite claims end-to-end (ADR-003).
 * Returns either a normal JSON body (blocked/canned/gatekeeper-match/
 * insufficient — all instant, no LLM call) or a streamed plain-text body
 * with X-Chat-Response-Type: stream (the only outcome that calls an LLM) —
 * see src/lib/chat/completion.ts for the full branching logic.
 */
export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);

  if (typeof body?.message !== "string") {
    return NextResponse.json({ message: "message is required." }, { status: 422 });
  }

  try {
    return await handleChatMessage(request, {
      conversationId: typeof body.conversationId === "number" ? body.conversationId : null,
      message: body.message,
      // docs/adr.md ADR-080 #3/#4 — present only when the agent picked a
      // disambiguation option rather than typing free text.
      selectedChunk: body.selectedChunk && typeof body.selectedChunk === "object" ? body.selectedChunk : undefined,
      disambiguationMessageId: typeof body.disambiguationMessageId === "number" ? body.disambiguationMessageId : undefined,
      // docs/adr.md ADR-087 #1 — present when the agent opted into web search.
      webSearch: body.webSearch && typeof body.webSearch === "object" ? body.webSearch : undefined,
    });
  } catch (error) {
    if (error instanceof ChatError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/chat] unexpected error", error);
    return NextResponse.json({ message: "The Knowledge Assistant hit an unexpected error. Please try again." }, { status: 502 });
  }
}
