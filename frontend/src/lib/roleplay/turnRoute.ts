import { type NextRequest, NextResponse } from "next/server";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";
import { RoleplayTurnError } from "@/lib/roleplay/completion";
import { isRoleplayTurnId, ROLEPLAY_MESSAGE_MAX_LENGTH } from "@/lib/roleplay/turnIdentity";
import { executeRoleplayTurn } from "@/lib/roleplay/turnProtocol";

export async function postRoleplayTurn(request: NextRequest, requireTurnId: boolean) {
  const body = await request.json().catch(() => null);
  const sessionId: unknown = body?.sessionId;
  const message = typeof body?.message === "string" ? body.message.trim() : "";
  if (typeof sessionId !== "number" || !Number.isSafeInteger(sessionId) || sessionId < 1 || !message ||
    message.length > ROLEPLAY_MESSAGE_MAX_LENGTH ||
    ((requireTurnId || body?.turnId !== undefined) && !isRoleplayTurnId(body?.turnId))) {
    return NextResponse.json({ message: "A valid session and message are required. Refresh the page if the problem persists." }, { status: 422 });
  }
  // Existing bundles have no replay identity. They can still send a paired
  // turn on a new deployment but need to refresh to retry the same UUID.
  const turnId = isRoleplayTurnId(body?.turnId) ? body.turnId.toLowerCase() : crypto.randomUUID();
  try {
    return NextResponse.json(await executeRoleplayTurn(request, { sessionId, message, turnId }));
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    if (error instanceof RoleplayTurnError) {
      return NextResponse.json({ message: error.message }, { status: error.status });
    }
    console.error("[llm/roleplay-turn] turn failed");
    return NextResponse.json({ message: "Could not confirm the reply. Try the same message again." }, { status: 502 });
  }
}
