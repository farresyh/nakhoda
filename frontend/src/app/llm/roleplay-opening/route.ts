import { NextRequest, NextResponse } from "next/server";
import { RoleplayTurnError, generateRoleplayOpening } from "@/lib/roleplay/completion";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * The customer's opening line for a freshly-started (zero-message) session
 * — see generateRoleplayOpening()'s docblock. Called once automatically by
 * RoleplaySessionChat right after a session loads with no messages yet, not
 * triggered by anything the agent types.
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const sessionId = body?.sessionId;

  if (typeof sessionId !== "number") {
    return NextResponse.json({ message: "sessionId is required." }, { status: 422 });
  }

  try {
    const customer_message = await generateRoleplayOpening(request, sessionId);
    return NextResponse.json({ customer_message });
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof RoleplayTurnError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/roleplay-opening] unexpected error", error);
    return NextResponse.json({ message: "The customer couldn't start the conversation right now. Please try again." }, { status: 502 });
  }
}
