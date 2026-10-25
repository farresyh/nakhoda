/**
 * docs/adr.md ADR-023 #7 — background retry-with-jitter for the "persist
 * the finished answer" follow-up call, used only for the streaming
 * (sufficient=true) path. Deliberately no fail-closed: the answer has
 * already reached the agent by the time this runs (called from `after()`,
 * docs/prd.md §10's "streams first, persists after" reliability note), so
 * there is nothing left to block — only the persistence itself is retried.
 *
 * 6 attempts, doubling from 1s (1s/2s/4s/8s/16s/32s ≈ 63s total) with ±15%
 * jitter so many concurrent failures don't all retry in lockstep the moment
 * Laravel comes back up. If every attempt fails, the write-ahead message
 * row is simply left at response_status='in_progress' — the Phase-4-slice-7
 * sweep job (not built yet) is the intended eventual backstop, not this
 * function.
 */
export async function retryWithJitter<T>(
  fn: () => Promise<T>,
  { attempts = 6, baseDelayMs = 1000, shouldRetry = () => true }: {
    attempts?: number;
    baseDelayMs?: number;
    /** A permanent rejection (e.g. 409 conflict) must not pay the full backoff. */
    shouldRetry?: (error: unknown) => boolean;
  } = {}
): Promise<T> {
  let lastError: unknown;

  for (let attempt = 0; attempt < attempts; attempt++) {
    try {
      return await fn();
    } catch (error) {
      lastError = error;
      if (attempt === attempts - 1 || !shouldRetry(error)) break;
      const jitter = 0.85 + Math.random() * 0.3;
      const delayMs = baseDelayMs * 2 ** attempt * jitter;
      await new Promise((resolve) => setTimeout(resolve, delayMs));
    }
  }

  throw lastError;
}
