import { NextRequest, NextResponse } from "next/server";
import { handleCategorySuggest } from "@/lib/ai/categorySuggest";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * POST /llm/category-suggest (docs/adr.md ADR-036 #4) — one-shot category
 * suggestion for the manual Add Knowledge form, reuses the same completion
 * pattern as Phase 3's ingestionSuggestion.ts (ADR-004 / ADR-022 #5).
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);

  if (typeof body?.title !== "string" || typeof body?.approved_content !== "string") {
    return NextResponse.json({ message: "title and approved_content are required." }, { status: 422 });
  }

  try {
    return await handleCategorySuggest(request, { title: body.title, approved_content: body.approved_content });
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    console.error("[llm/category-suggest] unexpected error", error);
    return NextResponse.json({ message: "Could not generate a category suggestion." }, { status: 502 });
  }
}
