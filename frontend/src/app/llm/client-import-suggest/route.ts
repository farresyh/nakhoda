import { NextRequest, NextResponse } from "next/server";
import { backendFetch } from "@/lib/server/backendFetch";
import { llmAuthErrorResponse } from "@/lib/ai/routeError";
import {
  ClientImportSuggestRequest,
  suggestClientImportNormalizations,
} from "@/lib/ai/clientImportNormalizer";

// docs/adr.md ADR-088 — Client Tracker CSV AI Semantic Normalizer endpoint.
// Zero-PII: only unmapped headers and unique enum values are processed.
export const maxDuration = 120;

export async function POST(request: NextRequest) {
  // Authentication check — user must be logged in
  const meRes = await backendFetch(request, "/api/me");
  if (!meRes.ok) {
    return NextResponse.json({ message: "Unauthenticated." }, { status: 401 });
  }

  const body = (await request.json().catch(() => null)) as ClientImportSuggestRequest | null;
  if (!body || !Array.isArray(body.unmappedHeaders) || !Array.isArray(body.unmappedEnumValues)) {
    return NextResponse.json(
      { message: "Invalid payload. unmappedHeaders and unmappedEnumValues are required arrays." },
      { status: 422 }
    );
  }

  try {
    const result = await suggestClientImportNormalizations(request, body);
    return NextResponse.json(result);
  } catch (error) {
    const authResponse = llmAuthErrorResponse(error);
    if (authResponse) return authResponse;
    console.error("[llm/client-import-suggest] unexpected error", error);
    return NextResponse.json(
      { message: "Could not generate AI import suggestions." },
      { status: 502 }
    );
  }
}
