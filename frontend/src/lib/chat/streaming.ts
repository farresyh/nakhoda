// ADR-092: text is provisional until an explicit durable-completion event.
export type ChatStreamPart = { type: string; text?: string; finishReason?: string; error?: unknown };
type FailureCode = "generation_failed" | "persistence_failed";

type Options = {
  parts: AsyncIterable<ChatStreamPart>;
  abort: AbortController;
  signal?: AbortSignal;
  persist: (text: string) => Promise<void>;
  fail: () => Promise<void>;
  log: (stage: "generation" | "persistence" | "failure_save", error: unknown) => void;
  headers: HeadersInit;
  /** ADR-098 — the REQUEST's remaining time, never a fresh window. */
  deadlineMs?: number;
};

export function createChatStreamResponse(options: Options): Response {
  const signal = options.signal ?? options.abort.signal;
  const encoder = new TextEncoder();
  let cancelled = false;
  let completed = false;
  let persisting = false;
  let failure: Promise<void> | undefined;
  const markFailure = () => failure ??= options.fail().catch(error => options.log("failure_save", error));
  // ADR-098 — the only deadline is the request budget's remainder. A second,
  // fresh 240 s window here used to stretch the writable lifetime to ~480 s,
  // past the 5-minute sweep eligibility.
  const timer = setTimeout(
    () => options.abort.abort(new DOMException("Chat deadline", "TimeoutError")),
    options.deadlineMs ?? Number.POSITIVE_INFINITY,
  );
  let rejectAbort: (error: unknown) => void = () => {};
  const aborted = new Promise<never>((_, reject) => { rejectAbort = reject; });
  // A rejection is always observed, including cancellation before first pull.
  void aborted.catch(() => {});
  const onAbort = () => rejectAbort(new DOMException("Chat interrupted", "AbortError"));
  signal.addEventListener("abort", onAbort, { once: true });
  if (signal.aborted) onAbort();
  const iterator = options.parts[Symbol.asyncIterator]();
  async function* events() {
    let stage: "generation" | "persistence" = "generation";
    let text = "", finished = false;
    try {
      while (true) {
        const next = await Promise.race([iterator.next(), aborted]);
        if (next.done) break;
        const part = next.value;
        if (part.type === "error" || part.type === "abort") throw part.error ?? new Error("Incomplete generation");
        if (part.type === "text-delta") {
          if (finished || typeof part.text !== "string") throw new Error("Invalid text sequence");
          text += part.text;
          yield { type: "text", text: part.text };
        } else if (part.type === "finish") {
          if (finished || part.finishReason !== "stop") throw new Error("Incomplete generation");
          finished = true;
        }
      }
      if (!finished || !text.trim() || signal.aborted) throw new Error("Incomplete generation");
      stage = "persistence";
      persisting = true;
      await Promise.race([options.persist(text), aborted]);
      if (cancelled || signal.aborted) throw new Error("Interrupted completion");
      completed = true;
      yield { type: "complete" };
    } catch (error) {
      options.log(stage, error);
      options.abort.abort();
      // ADR-098 — a cancelled persistence write is not a failed turn: the save
      // may still land, and the sweep closes the row if it does not. Racing a
      // failure marker into an in-flight answer is how an answer gets lost.
      const interruptedPersistence = stage === "persistence" && cancelled
        && error instanceof Error && error.name === "AbortError";
      if (!interruptedPersistence) {
        // Start the marker, deliver the frame, then wait: the agent must not
        // wait on bookkeeping to learn that the turn failed.
        const marker = markFailure();
        if (!cancelled) yield { type: "error", code: (stage === "generation" ? "generation_failed" : "persistence_failed") satisfies FailureCode };
        await marker;
      }
    } finally {
      clearTimeout(timer);
      signal.removeEventListener("abort", onAbort);
      // Do not await a provider iterator that might not honor cancellation.
      void iterator.return?.().catch(() => {});
    }
  }
  const source = events();
  const body = new ReadableStream<Uint8Array>({
    async pull(controller) {
      const next = await source.next();
      if (cancelled) return;
      if (next.done) controller.close();
      else controller.enqueue(encoder.encode(JSON.stringify(next.value) + "\n"));
    },
    async cancel() {
      cancelled = true;
      options.abort.abort();
      clearTimeout(timer);
      signal.removeEventListener("abort", onAbort);
      // ADR-098 — once persistence has started, the answer's fate is being
      // written; a disconnect must not race a failure marker into that write.
      // If the save never lands, the sweep closes the row.
      if (!completed && !persisting) await markFailure();
      void source.return(undefined).catch(() => {});
    },
  });
  const headers = new Headers(options.headers);
  headers.set("Content-Type", "application/x-ndjson; charset=utf-8");
  headers.set("Cache-Control", "no-store");
  headers.set("X-Chat-Protocol", "1");
  headers.set("X-Chat-Response-Type", "stream");
  return new Response(body, { headers });
}
