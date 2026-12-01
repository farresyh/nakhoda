import { NextRequest, NextResponse } from "next/server";
import { ScenarioBuilderError, handleScenarioBuilderTurn } from "@/lib/ai/scenarioBuilder";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * docs/adr.md ADR-071 #1/#3. /llm/* namespace (ADR-004/ADR-022 #5).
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
    const result = await handleScenarioBuilderTurn(request, { conversationId, message });
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof ScenarioBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/scenario-builder-turn] unexpected error", error);
    return NextResponse.json({ message: "The assistant couldn't respond right now. Please try again." }, { status: 502 });
  }
}
