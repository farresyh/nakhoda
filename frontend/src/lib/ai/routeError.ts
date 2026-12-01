import { NextResponse } from "next/server";
import { LlmCredentialAuthError } from "@/lib/ai/credentials";

export function llmAuthErrorResponse(error: unknown): NextResponse | null {
  if (typeof LlmCredentialAuthError === "function" && error instanceof LlmCredentialAuthError) {
    return NextResponse.json({ message: error.message }, { status: error.status });
  }
  return null;
}
