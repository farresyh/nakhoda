const CHAT_STAGES = [
  "request", "retrieval", "reranker", "generation", "persistence",
  "failure_save", "usage", "title", "quota", "web_search",
  "reranker_log", "unanswered", "selection", "followups", "followup_usage", "memory",
] as const;

export type ChatStage = typeof CHAT_STAGES[number];

const ERROR_CLASSES = [
  "Error", "TypeError", "AbortError", "TimeoutError", "AI_APICallError",
  "AI_RetryError", "AI_NoObjectGeneratedError", "InvalidReRankerResultError", "unknown",
] as const;

const UPSTREAM_CODES = [
  "rate_limit_exceeded", "insufficient_quota", "invalid_api_key", "authentication_error",
  "permission_denied", "billing_hard_limit_reached", "quota_exceeded",
  "rate_limit_error", "server_error", "overloaded_error",
] as const;

type ErrorMetadata = {
  stage: ChatStage;
  error_class: typeof ERROR_CLASSES[number];
  upstream_status?: number;
  upstream_code?: typeof UPSTREAM_CODES[number];
  /**
   * ADR-098 — the join key between a log line and the row it belongs to.
   * Without it no log line can be matched to a turn, which is why the last
   * forensic round had to reconstruct 22 failures from aggregates.
   */
  message_id?: number;
};

function read(value: unknown, key: string): unknown {
  // Ignore accessors entirely, including inherited ones. Bound prototype walks
  // and tolerate revoked/hostile proxies without coercing or inspecting them.
  try {
    for (let depth = 0; depth <= 3 && value !== null && typeof value === "object"; depth++) {
      const descriptor = Object.getOwnPropertyDescriptor(value, key);
      if (descriptor) return Object.hasOwn(descriptor, "value") ? descriptor.value : undefined;
      value = Object.getPrototypeOf(value);
    }
  } catch {
    // Metadata is best-effort; never fall back to the exception text.
  }
  return undefined;
}

function nativeErrorName(error: unknown): unknown {
  try {
    // DOMException.name is an accessor: invoke only the platform's own
    // brand-checking getter, never an accessor supplied by the thrown value.
    return Object.getOwnPropertyDescriptor(DOMException.prototype, "name")?.get?.call(error);
  } catch {
    return undefined;
  }
}

/** Never pass the original exception (or its message/stack) to the logger. */
export function logChatError(stage: ChatStage, error: unknown, context?: { message_id?: number }): void {
  try {
    const name = read(error, "name") ?? nativeErrorName(error);
    const metadata: ErrorMetadata = {
      stage: CHAT_STAGES.find(value => value === stage) ?? "request",
      error_class: ERROR_CLASSES.find(value => value === name) ?? "unknown",
    };
    const messageId = context?.message_id;
    if (typeof messageId === "number" && Number.isInteger(messageId) && messageId > 0) {
      metadata.message_id = messageId;
    }
    // At most three RetryError links; the outer class still identifies the failure.
    const seen = new Set<unknown>();
    for (let depth = 0; depth <= 3 && !seen.has(error); depth++) {
      seen.add(error);
      const status = read(error, "statusCode") ?? read(error, "status");
      if (metadata.upstream_status === undefined && typeof status === "number"
        && Number.isInteger(status) && status >= 400 && status <= 599) {
        metadata.upstream_status = status;
      }
      const code = read(error, "code") ?? read(read(read(error, "data"), "error"), "code");
      const safeCode = UPSTREAM_CODES.find(value => value === code);
      if (metadata.upstream_code === undefined && safeCode !== undefined) metadata.upstream_code = safeCode;
      if (depth === 3 || read(error, "name") !== "AI_RetryError") break;
      error = read(error, "lastError") ?? read(error, "cause");
    }
    console.error("[chat:error]", metadata);
  } catch {
    // A broken logging sink must not break chat or expose the original error.
  }
}
