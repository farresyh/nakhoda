import { type NextRequest, NextResponse } from "next/server";
import { backendFetch } from "@/lib/server/backendFetch";

/** For the AI handlers whose first identity check is the onboarding-safe GET /me. */
export async function requireReadySession(request: NextRequest): Promise<NextResponse | null> {
  const response = await backendFetch(request, "/api/me");
  if (!response.ok) return NextResponse.json({ message: "Unauthenticated." }, { status: 401 });
  const payload = await response.json().catch(() => null);
  if (!payload?.user) return NextResponse.json({ message: "Unauthenticated." }, { status: 401 });
  if (payload.user.must_change_password === true) {
    return NextResponse.json({ code: "PASSWORD_CHANGE_REQUIRED", message: "Set a new password to continue." }, { status: 403 });
  }
  return null;
}
