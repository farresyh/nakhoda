import { NextRequest, NextResponse } from "next/server";
import { draftRequest, DraftTestError, testSavedDraft } from "@/lib/ai/draftPreview";
import { createRouteAbortSignal, llmAuthErrorResponse } from "@/lib/ai/routeError";

export const maxDuration = 120;
const headers = { "Cache-Control": "private, no-store" };
const error = (message: string, status: number) => NextResponse.json({ message }, { status, headers });

export async function POST(req: NextRequest) {
  // Behind a reverse proxy, Next's internal origin can differ from the
  // browser-visible host. Prefer Fetch Metadata (browser-controlled); older
  // clients must exactly match the origin constructed by the server.
  const site = req.headers.get("Sec-Fetch-Site");
  const origin = req.headers.get("Origin");
  const sameOrigin = origin && origin !== "null" && (site ? site === "same-origin" : origin === req.nextUrl.origin);
  if (!sameOrigin || req.headers.get("X-Nakhoda-Preview") !== "1") {
    return error("Open the preview from the Knowledge Library editor.", 403);
  }
  const input = draftRequest.safeParse(await req.json().catch(() => null));
  if (!input.success) return error("Enter a question of up to 1,000 characters for this saved draft.", 422);
  try {
    return NextResponse.json(await testSavedDraft(req, input.data, createRouteAbortSignal(req.signal)), { headers });
  } catch (err) {
    if (err instanceof DraftTestError) return error(err.message, err.status);
    const denied = llmAuthErrorResponse(err);
    if (denied) { denied.headers.set("Cache-Control", headers["Cache-Control"]); return denied; }
    return error("The draft test could not finish. No changes were published.", 502);
  }
}
