import { NextRequest, NextResponse } from "next/server";
import { requireReadySession } from "@/lib/ai/requireReadySession";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";
import {
  ScenarioSuggestInput,
  suggestScenarioBrief,
} from "@/lib/ai/scenarioSuggest";

/**
 * docs/adr.md ADR-089 Slice 1 — Endpoint for AI Scenario Suggestion ("✨ Kembangkan dengan AI").
 * Allows agents and leaders to enhance brief scenarios with rich Malaysian customer personas.
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const authResponse = await requireReadySession(request);
  if (authResponse) return authResponse;

  const body = (await request.json().catch(() => null)) as ScenarioSuggestInput | null;

  try {
    const result = await suggestScenarioBrief(request, body ?? {});
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    console.error("[llm/roleplay-scenario-suggest] unexpected error", error);
    return NextResponse.json(
      { message: "Could not generate scenario suggestion." },
      { status: 502 }
    );
  }
}
