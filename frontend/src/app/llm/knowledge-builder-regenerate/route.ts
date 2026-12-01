import { NextRequest, NextResponse } from "next/server";
import { KnowledgeBuilderError, regenerateKnowledgeField } from "@/lib/ai/knowledgeBuilder";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * BUILD-6 (docs/prd.md §8.9), docs/adr.md ADR-035 #5 — regenerate a single
 * field on the existing Knowledge Library edit page, not the builder chat.
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const field = body?.field;
  const currentDraft = body?.currentDraft;

  if (typeof field !== "string" || typeof currentDraft !== "object" || currentDraft === null) {
    return NextResponse.json({ message: "field and currentDraft are required." }, { status: 422 });
  }

  try {
    const result = await regenerateKnowledgeField(request, { field, currentDraft });
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof KnowledgeBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/knowledge-builder-regenerate] unexpected error", error);
    return NextResponse.json({ message: "Could not regenerate that field right now. Please try again." }, { status: 502 });
  }
}
