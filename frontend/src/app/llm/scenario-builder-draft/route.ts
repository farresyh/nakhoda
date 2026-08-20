import { NextRequest, NextResponse } from "next/server";
import { ScenarioBuilderError, generateScenarioBuilderDraft } from "@/lib/ai/scenarioBuilder";

/**
 * docs/adr.md ADR-071 #4/#5 — "Generate Draft". Creates the actual
 * `roleplay_scenario` via the existing RoleplayScenarioController::store()
 * (status defaults to 'inactive' there for this creation_method) — see
 * scenarioBuilder.ts's docblock.
 */
export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const conversationId = body?.conversationId;

  if (typeof conversationId !== "number") {
    return NextResponse.json({ message: "conversationId is required." }, { status: 422 });
  }

  try {
    const result = await generateScenarioBuilderDraft(request, conversationId);
    return NextResponse.json(result);
  } catch (error) {
    if (error instanceof ScenarioBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/scenario-builder-draft] unexpected error", error);
    return NextResponse.json({ message: "Could not generate a draft right now. Please try again." }, { status: 502 });
  }
}
