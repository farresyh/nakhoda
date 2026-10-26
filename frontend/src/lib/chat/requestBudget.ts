// One budget for request parsing, preparation and completion. Never renew it at
// stream start; auxiliary paid work also keeps this original deadline.
export function createChatRequestBudget(requestSignal?: AbortSignal, deadlineMs = 240_000) {
  const abort = new AbortController();
  const startedAt = Date.now();
  const deadlineAt = startedAt + deadlineMs;
  const signal = AbortSignal.any([
    abort.signal,
    AbortSignal.timeout(deadlineMs),
    ...(requestSignal ? [requestSignal] : []),
  ]);
  // ADR-098 — the one deadline, expressed as "time left" so a consumer (the
  // stream) can bound itself without minting a second, fresh window.
  const remainingMs = () => Math.max(0, deadlineAt - Date.now());
  return { abort, signal, deadlineAt, remainingMs };
}

export type ChatRequestBudget = ReturnType<typeof createChatRequestBudget>;

// Bound even a non-cooperative preparation/body reader. Check again after a
// resolved operation, because a fake/transport can return data while aborting.
export async function withChatSignal<T>(signal: AbortSignal | undefined, operation: () => PromiseLike<T> | T): Promise<T> {
  if (!signal) return operation();
  signal.throwIfAborted();
  let onAbort: () => void = () => {};
  const aborted = new Promise<never>((_, reject) => {
    onAbort = () => reject(signal.reason);
    signal.addEventListener("abort", onAbort, { once: true });
  });
  try {
    const value = await Promise.race([operation(), aborted]);
    signal.throwIfAborted();
    return value;
  } finally {
    signal.removeEventListener("abort", onAbort);
  }
}
