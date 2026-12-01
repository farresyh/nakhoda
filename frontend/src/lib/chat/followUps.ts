import { generateObject } from "ai";
import { z } from "zod";
import { completionModel } from "@/lib/ai/provider";
import { resolveLanguageName } from "@/lib/roleplay/language";

// docs/adr.md ADR-081 Decision #5 — the caller (the /llm/chat/follow-ups
// route) records this via recordLlmUsage(); shape matches the `usage`
// field generateObject/generateText already return elsewhere in this repo
// (e.g. src/lib/ai/knowledgeBuilder.ts).
export type FollowUpsUsage = {
  inputTokens: number | undefined;
  outputTokens: number | undefined;
  inputTokenDetails: { cacheReadTokens: number | undefined };
};

/**
 * docs/adr.md ADR-081 — dynamic follow-up prompts for the Knowledge
 * Assistant chat. Replaces CHAT-11's static, hardcoded-English suggestion
 * array with 3 suggestions grounded in the answer just given, phrased from
 * the agent's point of view (a follow-up they'd ask the assistant next).
 */

const followUpsSchema = z.object({
  // Flat array, same reasoning as ADR-080 #1's chunk_labels — DeepSeek's
  // compatibility-mode structured output is unreliable with nested shapes.
  suggestions: z.array(z.string()),
});

export type FollowUpsResult = {
  suggestions: string[];
  usage: FollowUpsUsage;
};

const followUpsSystemPrompt = `You are suggesting follow-up questions an insurance agent might ask next, continuing the SAME conversation they just had with their Knowledge Assistant.

You will be given the agent's original question and the answer they just received. Generate exactly 3 short follow-up questions, written from the AGENT's point of view (as if the agent is about to type them to the assistant next) — never from a customer's point of view.

Rules:
- Every suggestion MUST be strictly related to and grounded in the answer just given — a natural next question that goes deeper into the same topic. Never introduce an unrelated product, topic, or a fact not implied by the answer.
- Never invent or assume information not present in the answer.
- Keep each suggestion short (under 12 words) and phrased as a question.
- Speak naturally, like a knowledgeable colleague thinking of what to ask next — never mention "chunks", "documents", "sources", or any internal mechanism.

Return suggestions = a flat array of exactly 3 strings.`;

export async function generateFollowUps(
  question: string,
  answer: string,
  apiKey?: string,
  // docs/adr.md ADR-081 #1 — agent-facing, so it follows the org's
  // configured language (ADR-037 Slice 1) same as the real answer does.
  orgLanguage?: string,
  abortSignal?: AbortSignal,
): Promise<FollowUpsResult> {
  const system = orgLanguage
    ? `${followUpsSystemPrompt}\n\nWrite every suggestion in ${resolveLanguageName(orgLanguage)}, regardless of what language the question or answer are written in.`
    : followUpsSystemPrompt;

  const { object, usage } = await generateObject({
    model: completionModel(apiKey),
    abortSignal,
    schema: followUpsSchema,
    system,
    prompt: `Agent's question: ${question}\n\nAssistant's answer: ${answer}`,
    temperature: 0,
  });

  return { suggestions: object.suggestions, usage };
}
