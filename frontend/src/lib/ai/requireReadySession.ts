import { type NextRequest, NextResponse } from "next/server";
import { AiAccessError } from "@/lib/ai/accessError";
import { isRecord, readAiAccess } from "@/lib/ai/accessCheck";

/** For the AI handlers whose first identity check is the onboarding-safe GET /me. */
export async function requireReadySession(request: NextRequest): Promise<NextResponse | null> {
  try {
    const { user } = await readAiAccess(request, "/api/me");
    if (!isRecord(user)) throw AiAccessError.fromStatus();
    if (user.must_change_password === true) {
      return NextResponse.json({ code: "PASSWORD_CHANGE_REQUIRED", message: "Set a new password to continue." }, { status: 403 });
    }
    if (user.must_change_password !== false) throw AiAccessError.fromStatus();
    return null;
  } catch (cause) {
    request.signal?.throwIfAborted();
    const error = cause instanceof AiAccessError ? cause : AiAccessError.fromStatus();
    return NextResponse.json({ message: error.message }, { status: error.status });
  }
}
