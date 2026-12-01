import { NextRequest, NextResponse } from "next/server";
import { RoleplayTurnError, handleRoleplayTurn } from "@/lib/roleplay/completion";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * ROLE-1..7 (docs/prd.md §8.5), docs/adr.md ADR-026 #3/#5. /llm/* namespace
 * (ADR-004/ADR-022 #5) — this is the only completion call Phase 6's
 * turn-by-turn chat makes; the coaching report (slice 3) is a separate
 * route.
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const sessionId = body?.sessionId;
  const message = body?.message;

  if (typeof sessionId !== "number" || typeof message !== "string") {
    return NextResponse.json({ message: "sessionId and message are required." }, { status: 422 });
  }

  try {
    const result = await handleRoleplayTurn(request, { sessionId, message });
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof RoleplayTurnError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/roleplay-turn] unexpected error", error);
    return NextResponse.json({ message: "The customer couldn't respond right now. Please try again." }, { status: 502 });
  }
}
