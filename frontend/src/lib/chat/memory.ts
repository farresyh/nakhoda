import { generateText } from "ai";
import { NextRequest } from "next/server";
import { completionModel } from "@/lib/ai/provider";
import { type AiSdkTokenUsage } from "@/lib/ai/usageReporter";
import { backendFetch } from "@/lib/server/backendFetch";
import { logChatError } from "@/lib/chat/diagnostics";
import { withChatSignal } from "@/lib/chat/requestBudget";

/**
 * docs/adr.md ADR-082 — Knowledge Assistant conversation memory. Two
 * concerns live here: (1) fetching the windowed, `answered`-only history
 * used both as chat context (completion.ts's `messages` array) and as
 * input to (2) the LLM query-condensation step that rewrites a follow-up
 * question ("berapa kos dia") into a standalone retrieval query.
 */

export type HistoryPair = { question: string; answer: string };

const DEFAULT_TURN_WINDOW = 3;

// docs/adr.md ADR-082 #2 — null means "use the platform default (3)", same
// "null = platform default" pattern as unanswered_similarity_threshold.
// Fails open to the default on any network error — this setting is an
// enhancement knob, never worth breaking a chat turn over.
async function resolveChatMemoryTurnWindow(request: NextRequest, signal?: AbortSignal): Promise<number> {
  try {
    const res = await withChatSignal(signal, () => backendFetch(request, "/api/system-settings", { method: "GET", signal }));
    if (res.ok) {
      const data = await withChatSignal(signal, () => res.json());
      return data?.chat_memory_turn_window ?? DEFAULT_TURN_WINDOW;
    }
  } catch { signal?.throwIfAborted(); }
  return DEFAULT_TURN_WINDOW;
}

// docs/adr.md ADR-082 #1/#3/#12 — server-side DB fetch (not client-sent),
// windowed to the last N `answered` pairs via the backend's own
// conversation_id+response_status+created_at composite index. Fails open to
// an empty history on any network error: this degrades a turn back to
// turn-1 (no-memory) behaviour rather than breaking it — the same
// enhancement-not-scaffolding reasoning as the condensation call below.
export async function fetchChatHistory(request: NextRequest, conversationId: number, signal?: AbortSignal): Promise<HistoryPair[]> {
  try {
    const window = await resolveChatMemoryTurnWindow(request, signal);
    const res = await withChatSignal(signal, () => backendFetch(request, `/api/conversations/${conversationId}/messages/history?limit=${window}`, {
      method: "GET",
      signal,
    }));
    if (!res.ok) {
      // Fails open to an empty history — the turn degrades to no-memory
      // behaviour rather than breaking. Logged because a persistent 401/403
      // here silently strips context from every follow-up question.
      logChatError("memory", new Error(`chat history fetch failed (${res.status})`));
      return [];
    }
    const data: { pairs: HistoryPair[] } = await withChatSignal(signal, () => res.json());
    return data.pairs;
  } catch (error) {
    signal?.throwIfAborted();
    logChatError("memory", error);
    return [];

  }
}

const condensationSystemPrompt = `You rewrite a follow-up chat message into a single standalone search query for a knowledge-base retrieval system, using the recent conversation history for context.

Rules:
- If the current message is already standalone (it doesn't rely on a pronoun, ellipsis, or implicit topic only understandable from the history), return it completely unchanged, word for word.
- If it depends on the history (e.g. "how much does it cost", "what about for under-25s"), rewrite it into ONE standalone question that explicitly names what's being asked about, using the history to fill in what's missing.
- Never answer the question. Never introduce a fact, product, or topic not present in the history or the message itself.
- Output ONLY the rewritten (or unchanged) query text — no quotes, no explanation, no prefix.`;

function formatHistoryForPrompt(history: HistoryPair[]): string {
  return history.map((pair) => `Q: ${pair.question}\nA: ${pair.answer}`).join("\n\n");
}

/**
 * docs/adr.md ADR-082 #4/#5 — skip entirely on turn 1 (caller passes an
 * empty `history`, current message is standalone by definition). On any
 * condensation-call failure (network/timeout/malformed output), fails open
 * to the raw current message — the turn proceeds with baseline (pre-ADR)
 * retrieval quality rather than erroring out. Deliberate asymmetry with
 * /api/retrieve itself (completion.ts's hard `throw new ChatError`, no
 * fallback): retrieval is mandatory scaffolding, condensation is only an
 * accuracy enhancement on top of it.
 */
export async function condenseRetrievalQuery(
  history: HistoryPair[],
  currentMessage: string,
  apiKey?: string,
  signal?: AbortSignal,
  onUsage?: (usage: AiSdkTokenUsage) => void | Promise<void>,
): Promise<string> {
  signal?.throwIfAborted();
  if (history.length === 0) return currentMessage;

  try {
    const { text, usage } = await withChatSignal(signal, () => generateText({
      model: completionModel(apiKey),
      abortSignal: signal,
      system: condensationSystemPrompt,
      prompt: `Conversation history:\n${formatHistoryForPrompt(history)}\n\nCurrent message: ${currentMessage}`,
      temperature: 0,
    }));
    if (usage && onUsage) {
      await onUsage(usage);
    }
    const condensed = text.trim();
    return condensed.length > 0 ? condensed : currentMessage;
  } catch (error) {
    signal?.throwIfAborted();
    logChatError("memory", error);
    return currentMessage;
  }
}

// docs/adr.md ADR-082 #1 — turns the fetched history into the `ModelMessage`
// shape streamText's `messages` array expects, in chronological order,
// ready to prepend before the current turn's own message.
export function historyToModelMessages(history: HistoryPair[]): Array<{ role: "user" | "assistant"; content: string }> {
  return history.flatMap((pair) => [
    { role: "user" as const, content: pair.question },
    { role: "assistant" as const, content: pair.answer },
  ]);
}
