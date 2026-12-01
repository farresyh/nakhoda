import { NextRequest, NextResponse } from "next/server";
import * as Sentry from "@sentry/nextjs";
import { NoObjectGeneratedError } from "ai";
import { ScenarioBuilderError, generateScenarioBuilderDraft } from "@/lib/ai/scenarioBuilder";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * docs/adr.md ADR-071 #4/#5 — "Generate Draft". Creates the actual
 * `roleplay_scenario` via the existing RoleplayScenarioController::store()
 * (status defaults to 'inactive' there for this creation_method) — see
 * scenarioBuilder.ts's docblock.
 */
export const maxDuration = 300;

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
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof ScenarioBuilderError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    if (NoObjectGeneratedError.isInstance(error)) {
      Sentry.captureException(error);
      return NextResponse.json(
        { message: "This draft is too large or detailed to generate in one go. Try starting a new conversation to split the content into a separate entry." },
        { status: 502 }
      );
    }
    console.error("[llm/scenario-builder-draft] unexpected error", error);
    Sentry.captureException(error);
    return NextResponse.json({ message: "Could not generate a draft right now. Please try again." }, { status: 502 });
  }
}
