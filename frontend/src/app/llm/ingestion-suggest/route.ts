import { NextRequest, NextResponse } from "next/server";
import { IngestionSuggestionError, suggestAndEnrichDraft } from "@/lib/ai/ingestionSuggestion";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * Deliberately NOT under /api/* — that path is claimed end-to-end by
 * next.config.ts's rewrite to Laravel (ADR-003). This is the first
 * Next.js-side Route Handler in the app; /llm/* is the namespace for every
 * completion call this app makes (docs/adr.md ADR-004/ADR-022 #5) — Phase 4
 * chat, Phase 6 roleplay/coaching, and Phase 8 knowledge builder are expected
 * to live alongside this one.
 */
export const maxDuration = 300;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const sourceDocumentId = body?.sourceDocumentId;

  if (typeof sourceDocumentId !== "number") {
    return NextResponse.json({ message: "sourceDocumentId is required." }, { status: 422 });
  }

  try {
    const result = await suggestAndEnrichDraft(request, sourceDocumentId);
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof IngestionSuggestionError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/ingestion-suggest] unexpected error", error);
    return NextResponse.json({ message: "AI suggestion failed. The raw-text draft is still available to edit manually." }, { status: 502 });
  }
}
