import { NextRequest, NextResponse } from "next/server";
import { KnowledgeBuilderError, generateKnowledgeBuilderDraft } from "@/lib/ai/knowledgeBuilder";

/**
 * BUILD-3/4/7 (docs/prd.md §8.9), docs/adr.md ADR-035 #5 — "Generate Draft".
 * Creates the actual draft `knowledge_item` via the existing
 * KnowledgeItemController::store() — see knowledgeBuilder.ts's docblock.
 */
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
    if (error instanceof KnowledgeBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/knowledge-builder-draft] unexpected error", error);
    return NextResponse.json({ message: "Could not generate a draft right now. Please try again." }, { status: 502 });
  }
}
