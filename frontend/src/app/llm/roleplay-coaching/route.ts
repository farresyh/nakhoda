import { NextRequest, NextResponse } from "next/server";
import { RoleplayCoachingError, generateRoleplayCoachingReport } from "@/lib/roleplay/coaching";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";

/**
 * ROLE-8/9 (docs/prd.md §11), docs/adr.md ADR-026 #5. Called once by the
 * frontend right after POST /api/roleplay-sessions/{id}/end succeeds — a
 * single synchronous round-trip, no polling/job status (ADR-026 #5).
 */
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  const body = await request.json().catch(() => null);
  const sessionId = body?.sessionId;

  if (typeof sessionId !== "number") {
    return NextResponse.json({ message: "sessionId is required." }, { status: 422 });
  }

  try {
    const result = await generateRoleplayCoachingReport(request, sessionId);
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof RoleplayCoachingError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/roleplay-coaching] unexpected error", error);
    return NextResponse.json({ message: "Could not generate the coaching report. You can try again." }, { status: 502 });
  }
}
