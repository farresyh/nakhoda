/**
 * Browser-side caller for /llm/chat. Not src/lib/api.ts (that file only
 * talks to Laravel via the /api/* proxy, ADR-003) — same "the one Next.js-
 * side call in this file" carve-out api.ts's triggerIngestionSuggestion
 * already documents, just split into its own module because this one needs
 * to read a streaming body, not just check res.ok.
 */

// docs/adr.md ADR-080 #2 — surfaced to the agent, label only (never raw
// chunk content). #3's identity fields let a later selection be re-fetched
// server-side by id instead of trusting anything echoed back by the client.
export type DisambiguationOption = {
  id: number;
  knowledge_version_id: number;
  chunk_source_field: string;
  chunk_index: number;
  label: string;
};

export type SendChatMessageInput = {
  conversationId: number | null;
  message: string;
  // docs/adr.md ADR-080 #3 — present only when the agent picked a
  // disambiguation option instead of typing a new free-text question.
  selectedChunk?: Omit<DisambiguationOption, "label">;
  // docs/adr.md ADR-080 #4 — id of the original response_status=
  // 'disambiguation' message being responded to.
  disambiguationMessageId?: number;
  // docs/adr.md ADR-087 #1 — present when the agent opted into web search.
  webSearch?: {
    originalMessageId?: number;
  };
};

// docs/adr.md ADR-032 #3 — never carries used/limit, only the computed
// status (ADR-029 #9's "no exact numbers to the agent").
export type UsageStatus = "ok" | "warning" | "blocked";

export type InstantChatResult = {
  type: "instant";
  conversationId: number;
  assistantMessageId: number;
  content: string;
  responseStatus: string;
  // docs/adr.md ADR-080 #2 — only present when responseStatus==='disambiguation'.
  disambiguationOptions: DisambiguationOption[] | null;
  // docs/adr.md ADR-087 #1 — only present when responseStatus==='web_search_answered'.
  webSearchSources?: Array<{ title: string; url: string }> | null;
  usageStatus: UsageStatus;
};

export type StreamChatResult = {
  type: "stream";
  conversationId: number;
  assistantMessageId: number;
  usageStatus: UsageStatus;
  responseStatus: "answered" | "sync_failed";
  failureCode?: "generation_failed" | "persistence_failed";
};

export class ChatStreamError extends Error {
  constructor(message: string, public readonly context?: { conversationId: number; assistantMessageId: number; usageStatus: UsageStatus }) {
    super(message);
    this.name = "ChatStreamError";
  }
}

export async function sendChatMessage(
  input: SendChatMessageInput,
  onChunk: (textSoFar: string) => void
): Promise<InstantChatResult | StreamChatResult> {
  const res = await fetch("/llm/chat", {
    method: "POST",
    headers: { "Content-Type": "application/json", "X-Chat-Protocol": "1" },
    credentials: "include",
    body: JSON.stringify({
      conversationId: input.conversationId,
      message: input.message,
      selectedChunk: input.selectedChunk,
      disambiguationMessageId: input.disambiguationMessageId,
      webSearch: input.webSearch,
    }),
  });

  const conversationId = Number(res.headers.get("X-Conversation-Id"));
  const assistantMessageId = Number(res.headers.get("X-Assistant-Message-Id"));
  const usageStatus = (res.headers.get("X-Usage-Status") as UsageStatus | null) ?? "ok";

  if (!res.ok) {
    const data = await res.json().catch(() => ({ message: "Something went wrong." }));
    throw new Error(data.message ?? "Something went wrong.");
  }

  if (res.headers.get("X-Chat-Response-Type") === "stream") {
    const context = { conversationId, assistantMessageId, usageStatus };
    const fail = (message: string): never => { throw new ChatStreamError(message, context); };
    if (res.headers.get("X-Chat-Protocol") !== "1" || !res.headers.get("Content-Type")?.startsWith("application/x-ndjson")) {
      await res.body?.cancel();
      fail("Chat was updated. Refresh this page before trying again.");
    }
    if (!Number.isSafeInteger(conversationId) || conversationId < 1 || !Number.isSafeInteger(assistantMessageId) || assistantMessageId < 1 || !res.body) {
      await res.body?.cancel();
      fail("Invalid chat response. Please refresh this page.");
    }
    const reader = res.body!.getReader();
    const decoder = new TextDecoder("utf-8", { fatal: true });
    let full = "", buffer = "";
    const terminal: { value: "complete" | "generation_failed" | "persistence_failed" | null } = { value: null };
    const parseLine = (line: string) => {
      if (!line.trim()) return;
      if (terminal.value) fail("Invalid chat completion sequence.");
      let event: { type?: unknown; text?: unknown; code?: unknown };
      try { event = JSON.parse(line); } catch { fail("Invalid chat response."); }
      if (!event! || typeof event !== "object") fail("Invalid chat response.");
      if (event!.type === "text" && typeof event!.text === "string") {
        full += event!.text;
        onChunk(full);
      } else if (event!.type === "complete" && full.trim()) {
        terminal.value = "complete";
      } else if (event!.type === "error" && (event!.code === "generation_failed" || event!.code === "persistence_failed")) {
        terminal.value = event!.code;
      } else fail("Invalid chat response.");
    };
    try {
      while (true) {
        const { done, value } = await reader.read();
        buffer += done ? decoder.decode() : decoder.decode(value, { stream: true });
        let newline: number;
        while ((newline = buffer.indexOf("\n")) !== -1) {
          if (newline > 1_048_576) fail("Invalid chat frame size.");
          parseLine(buffer.slice(0, newline));
          buffer = buffer.slice(newline + 1);
        }
        if (buffer.length > 1_048_576) fail("Invalid chat frame size.");
        if (done) break;
      }
      if (buffer.trim()) return fail("The reply is incomplete. Please review before trying again.");
      if (terminal.value === "complete") return { type: "stream", ...context, responseStatus: "answered" };
      if (terminal.value === "generation_failed" || terminal.value === "persistence_failed") {
        return { type: "stream", ...context, responseStatus: "sync_failed", failureCode: terminal.value };
      }
      return fail("The reply is incomplete. Please review before trying again.");
    } catch (error) {
      await reader.cancel().catch(() => {});
      if (error instanceof ChatStreamError) throw error;
      fail("The reply is incomplete. Please review before trying again.");
    } finally { reader.releaseLock(); }
  }

  const data = await res.json();
  onChunk(data.message.content);
  return {
    type: "instant",
    conversationId,
    assistantMessageId,
    content: data.message.content,
    responseStatus: data.message.response_status,
    disambiguationOptions: data.message.disambiguation_options ?? null,
    webSearchSources: data.message.web_search_sources ?? null,
    usageStatus: data.usageStatus ?? usageStatus,
  };
}

/**
 * docs/adr.md ADR-081 — client-initiated, fired after the main answer
 * stream above has already finished. Ephemeral: on any failure this
 * silently returns an empty array (ADR-081 #7 — no retry, no fallback to a
 * static list, no error surfaced to the agent).
 */
export async function fetchFollowUpSuggestions(question: string, answer: string): Promise<string[]> {
  try {
    const res = await fetch("/llm/chat/follow-ups", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "include",
      body: JSON.stringify({ question, answer }),
    });
    if (!res.ok) return [];
    const data = await res.json();
    return Array.isArray(data.suggestions) ? data.suggestions : [];
  } catch {
    return [];
  }
}
