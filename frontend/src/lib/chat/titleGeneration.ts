import { generateText } from "ai";
import { completionModel } from "@/lib/ai/provider";

/**
 * CONV-3 (docs/prd.md §8.4) — a short, cheap completion call (not the
 * per-turn `streamText()` call), derived from just the agent's first
 * message so it can fire immediately without waiting for the assistant's
 * answer. Never blocks the chat turn itself — callers should fire this in
 * the background (Next.js 16 `after()`) the same way the reliability
 * persistence step does (docs/adr.md ADR-023 #7).
 */
export async function generateConversationTitle(firstMessage: string, deepseekApiKey?: string): Promise<string> {
  const { text } = await generateText({
    model: completionModel(deepseekApiKey),
    prompt: [
      "Summarize the following chat message as a concise 3-6 word title for a chat history list.",
      "No quotes, no trailing punctuation, no explanation — just the title itself.",
      "---",
      firstMessage,
    ].join("\n"),
  });

  return text.trim().replace(/^["']|["']$/g, "");
}
