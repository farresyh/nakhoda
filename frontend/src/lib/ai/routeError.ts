import { NextResponse } from "next/server";
import { LlmCredentialAuthError } from "@/lib/ai/credentials";

export const DEFAULT_INTERACTIVE_LLM_TIMEOUT_MS = 90_000;
export const DEFAULT_LONG_LLM_TIMEOUT_MS = 240_000;

export function llmAuthErrorResponse(error: unknown): NextResponse | null {
  if (typeof LlmCredentialAuthError === "function" && error instanceof LlmCredentialAuthError) {
    return NextResponse.json({ message: error.message }, { status: error.status });
  }
  return null;
}

export function createRouteAbortSignal(
  requestSignal?: AbortSignal,
  timeoutMs: number = DEFAULT_INTERACTIVE_LLM_TIMEOUT_MS,
): AbortSignal {
  const deadlineSignal = AbortSignal.timeout(timeoutMs);
  return requestSignal ? AbortSignal.any([requestSignal, deadlineSignal]) : deadlineSignal;
}
