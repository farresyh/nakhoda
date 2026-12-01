import { generateText } from "ai";
import { completionModel } from "@/lib/ai/provider";
import { type AiSdkTokenUsage } from "@/lib/ai/usageReporter";
import { withChatSignal } from "@/lib/chat/requestBudget";

/**
 * CONV-3 (docs/prd.md §8.4) — a short, cheap completion call (not the
 * per-turn `streamText()` call), derived from just the agent's first
 * message so it can fire immediately without waiting for the assistant's
 * answer. Never blocks the chat turn itself — callers should fire this in
 * the background (Next.js 16 `after()`) the same way the reliability
 * persistence step does (docs/adr.md ADR-023 #7).
 */
export async function generateConversationTitle(
  firstMessage: string,
  deepseekApiKey?: string,
  signal?: AbortSignal,
  onUsage?: (usage: AiSdkTokenUsage) => void | Promise<void>,
): Promise<string> {
  const { text, usage } = await withChatSignal(signal, () => generateText({
    model: completionModel(deepseekApiKey),
    abortSignal: signal,
    prompt: [
      "Summarize the following chat message as a concise 3-6 word title for a chat history list.",
      "No quotes, no trailing punctuation, no explanation — just the title itself.",
      "---",
      firstMessage,
    ].join("\n"),
  }));

  if (usage && onUsage) {
    await onUsage(usage);
  }

  return text.trim().replace(/^["']|["']$/g, "");
}
