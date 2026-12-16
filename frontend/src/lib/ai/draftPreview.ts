import { after, type NextRequest } from "next/server";
import { generateText } from "ai";
import { z } from "zod";
import { backendFetch } from "@/lib/server/backendFetch";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { recordAiSdkUsageSafe, type AiSdkTokenUsage } from "@/lib/ai/usageReporter";
import { runGatekeeper } from "@/lib/chat/gatekeeper";
import { reRankChunks } from "@/lib/chat/reRanker";
import { buildSystemPrompt } from "@/lib/chat/groundedPrompt";
import { insufficientKnowledgeReply, missingProductReply } from "@/lib/chat/fixedReplies";
import { getOrgLanguage } from "@/lib/chat/completion";

export const draftRequest = z.object({
  itemId: z.number().int().positive().max(Number.MAX_SAFE_INTEGER),
  versionId: z.number().int().positive().max(Number.MAX_SAFE_INTEGER),
  revision: z.string().regex(/^[a-f0-9]{64}$/),
  question: z.string().trim().min(1).max(1000),
}).strict();

const evidence = z.object({
  title: z.string(), version_number: z.number().int().positive(), is_official_fact: z.boolean(),
  excerpts: z.array(z.object({ field: z.literal("approved_content"), index: z.number().int().nonnegative(), content: z.string().min(1) })).max(30),
});

export type DraftTestResult = {
  status: "answered" | "insufficient" | "clarify" | "canned" | "blocked";
  answer: string;
  title: string;
  version: number;
  sources: { index: number; content: string }[];
};

export class DraftTestError extends Error {
  constructor(public status: number, message: string) { super(message); }
}

export async function testSavedDraft(req: NextRequest, input: z.infer<typeof draftRequest>, signal: AbortSignal): Promise<DraftTestResult> {
  const path = `/api/leader/knowledge-items/${input.itemId}/draft-preview`;
  async function snapshot(verifyOnly = false) {
    const res = await backendFetch(req, path, {
      method: "POST", cache: "no-store", signal,
      body: JSON.stringify({ revision: input.revision, version_id: input.versionId, verify_only: verifyOnly }),
    });
    if (!res.ok) {
      const known: Record<number, string> = {
        401: "Sign in again to test this draft.", 403: "This preview is for the owning team's leader.",
        404: "This draft is unavailable.", 409: "The draft changed. Reload the editor and test again.",
        422: "This draft is not eligible for preview (maximum 12,000 characters).",
        429: "Preview or chat usage limit reached. Try again later.",
      };
      throw new DraftTestError(known[res.status] ? res.status : 503, known[res.status] ?? "Could not verify the saved draft.");
    }
    return res;
  }
  const draft = evidence.parse(await (await snapshot()).json());
  const base = { title: draft.title, version: draft.version_number, sources: [] };
  const gate = runGatekeeper(input.question);
  if (gate.action !== "proceed") return { ...base, status: gate.action, answer: gate.message };
  const lang = await getOrgLanguage(req, signal);
  if (!draft.excerpts.length) return { ...base, status: "insufficient", answer: insufficientKnowledgeReply(lang) };
  const credentials = await getLlmCredentials(req, "leader", ["deepseek"], signal);
  const usageMeta = { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "knowledge_builder" as const };
  // Next owns these continuations after the response. A stalled reporter
  // never stalls preview and receives a separate bounded write budget.
  function report(usage: AiSdkTokenUsage, tag: string) {
    after(() => recordAiSdkUsageSafe(req, usageMeta, usage, tag, AbortSignal.timeout(3000)));
  }
  const verdict = await reRankChunks(input.question, draft.excerpts.map(({ content }, index) => ({ index, content })),
    credentials.deepseek, lang, signal, {
      reportUsage: usage => report(usage, "draft-preview:selection"),
    });
  if (!verdict.sufficient) {
    await snapshot(true);
    return { ...base, status: verdict.missing_product_name ? "clarify" : "insufficient",
      answer: verdict.missing_product_name ? missingProductReply(lang) : insufficientKnowledgeReply(lang) };
  }
  const sources = verdict.relevant_chunk_indices.map(i => draft.excerpts[i]);
  const result = await generateText({
    model: completionModel(credentials.deepseek), abortSignal: signal, maxRetries: 0, maxOutputTokens: 1400,
    system: buildSystemPrompt(sources.map(s => ({ content: s.content, is_official_fact: draft.is_official_fact })), lang),
    prompt: input.question,
  });
  report(result.usage, "draft-preview:answer");
  if (result.finishReason !== "stop" || !result.text.trim()) throw new DraftTestError(502, "The model did not finish its answer. Try again.");
  // Do not present work completed against a discarded, replaced or edited snapshot.
  await snapshot(true);
  return { ...base, status: "answered", answer: result.text, sources: sources.map(({ index, content }) => ({ index, content })) };
}
