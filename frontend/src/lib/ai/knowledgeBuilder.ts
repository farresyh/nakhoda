import { generateObject, generateText, type ModelMessage } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal, DEFAULT_LONG_LLM_TIMEOUT_MS } from "@/lib/ai/routeError";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";
import { checkChatQuota, QUOTA_EXCEEDED_REPLY, type UsageStatus } from "@/lib/chat/completion";

/**
 * BUILD-1..9 (docs/prd.md §8.9, docs/adr.md ADR-035 #5) — AI Knowledge
 * Builder. Deliberately reuses as much of Phase 2/4's existing machinery as
 * possible rather than building a second knowledge-creation pipeline:
 *
 * - Reuses `conversations`/`messages` (Phase 4) with `mode='knowledge_builder'`
 *   — no new table (BUILD-1).
 * - The clarifying-question chat itself is a plain non-streaming
 *   `generateText()` turn, same shape as roleplay's turns — no gatekeeper
 *   (this is a leader authoring content, not an agent asking a question the
 *   gatekeeper's off-topic/greeting rules were built to filter), no
 *   sufficiency gate (there's no "insufficient" concept here).
 * - "Generate Draft" (BUILD-3) is `generateObject` against the transcript,
 *   then an immediate `POST` to the EXISTING `KnowledgeItemController::store()`
 *   (`creation_method=ai_knowledge_builder`, `source_conversation_id` set) —
 *   the leader lands on Phase 2's existing edit/publish/version-history page
 *   with zero new UI needed there (BUILD-5/7/8 come for free).
 * - Draws from the same chat usage pool as Knowledge Assistant (ADR-032) —
 *   no third pool, `checkChatQuota()` reused as-is.
 */

export class KnowledgeBuilderError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

type KnowledgeBuilderTurnBody = {
  conversationId: number | null;
  message: string;
};

type BuilderMessage = { role: "agent" | "assistant"; content: string | null };

async function ensureConversation(request: NextRequest, conversationId: number | null): Promise<number> {
  if (conversationId) return conversationId;

  const res = await backendFetch(request, "/api/conversations", {
    method: "POST",
    body: JSON.stringify({ mode: "knowledge_builder" }),
  });
  if (!res.ok) throw new KnowledgeBuilderError("Could not start a new knowledge-builder conversation.", res.status);
  const { conversation } = await res.json();
  return conversation.id;
}

async function createMessage(
  request: NextRequest,
  conversationId: number,
  data: { role: "agent" | "assistant"; content: string | null; response_status?: string }
) {
  const res = await backendFetch(request, `/api/conversations/${conversationId}/messages`, {
    method: "POST",
    body: JSON.stringify(data),
  });
  if (!res.ok) throw new KnowledgeBuilderError("Could not save the message.", res.status);
  const { message } = await res.json();
  return message;
}

async function loadConversation(request: NextRequest, conversationId: number): Promise<{ messages: BuilderMessage[] }> {
  const res = await backendFetch(request, `/api/conversations/${conversationId}`);
  if (!res.ok) throw new KnowledgeBuilderError("Could not load the conversation.", res.status);
  const { conversation } = await res.json();
  return conversation;
}

const SYSTEM_PROMPT = [
  "You are helping a leader at an insurance/sales agency author a new knowledge base entry for their team, through a short conversation.",
  "Ask short, specific clarifying questions — one or two at a time, never a long list — covering: the scope (general knowledge, or specific to one product), which product (if any), the intended use (a factual detail agents must get right, vs. sales guidance/how to phrase something to a customer), and any exact wording the leader wants used.",
  "Once you have enough to draft something genuinely useful, tell the leader they can click \"Generate Draft\" whenever ready — you never generate the actual draft inside the chat yourself, that happens through a separate action once they're ready.",
  "Keep every reply short and conversational, like a helpful colleague, not a form.",
].join("\n");

export async function handleKnowledgeBuilderTurn(request: NextRequest, body: KnowledgeBuilderTurnBody) {
  if (!body.message || !body.message.trim()) {
    throw new KnowledgeBuilderError("message is required.", 422);
  }

  const usageStatus: UsageStatus = await checkChatQuota(request);
  const conversationId = await ensureConversation(request, body.conversationId);

  if (usageStatus === "blocked") {
    const message = await createMessage(request, conversationId, {
      role: "assistant",
      content: QUOTA_EXCEEDED_REPLY,
      response_status: "quota_exceeded",
    });
    return { conversationId, message, usageStatus };
  }

  await createMessage(request, conversationId, { role: "agent", content: body.message });
  const conversation = await loadConversation(request, conversationId);
  const history: ModelMessage[] = conversation.messages.map((m) => ({
    role: m.role === "agent" ? "user" : "assistant",
    content: m.content ?? "",
  }));

  const credentials = await getLlmCredentials(request, "leader", ["deepseek"]);
  const { text, usage } = await generateText({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal),
    system: SYSTEM_PROMPT,
    messages: history,
  });

  // docs/adr.md ADR-069 #4 — fail-open, same reasoning as completion.ts's
  // isolated usage-logging block: must never affect the reply that was
  // just generated.
  try {
    await recordLlmUsage(request, {
      provider: "deepseek",
      model: COMPLETION_MODEL_ID,
      purpose: "knowledge_builder",
      prompt_tokens: usage.inputTokens,
      cached_tokens: usage.inputTokenDetails.cacheReadTokens,
      completion_tokens: usage.outputTokens,
    });
  } catch (error) {
    console.error("[llm/knowledge-builder] failed to record llm usage", error);
  }

  const message = await createMessage(request, conversationId, {
    role: "assistant",
    content: text,
    response_status: "answered",
  });

  return { conversationId, message, usageStatus };
}

const draftSchema = z.object({
  title: z.string().describe("A short, specific title for this knowledge item."),
  content: z.string().describe("The full, well-organized approved content — this becomes the knowledge item's body."),
  category_name: z.string().nullable().describe("Best-guess category name from the org's existing categories, or null if none fit."),
  product_name: z.string().nullable().describe("Best-guess product name from the org's existing products, or null if none fit."),
  language: z.enum(["en", "ms"]),
  is_official_fact: z.boolean(),
  tags: z.array(z.string()),
  question_variations: z.string().nullable().describe("A few example questions an agent might ask that this answers, one per line."),
  customer_response_example: z.string().nullable().describe("An example of how an agent could phrase this to a customer."),
});

type NamedOption = { id: number; name: string };

function resolveByName(name: string | null, options: NamedOption[]): number | null {
  if (!name) return null;
  const match = options.find((option) => option.name.trim().toLowerCase() === name.trim().toLowerCase());
  return match?.id ?? null;
}

export async function generateKnowledgeBuilderDraft(request: NextRequest, conversationId: number) {
  const conversation = await loadConversation(request, conversationId);
  if (conversation.messages.length === 0) {
    throw new KnowledgeBuilderError("Chat with the assistant a little before generating a draft.", 422);
  }
  const transcript = conversation.messages
    .map((m) => `${m.role === "agent" ? "Leader" : "Assistant"}: ${m.content ?? ""}`)
    .join("\n");

  const [meRes, categoriesRes, productsRes] = await Promise.all([
    backendFetch(request, "/api/me"),
    backendFetch(request, "/api/leader/knowledge-categories"),
    backendFetch(request, "/api/leader/products"),
  ]);
  // These three carry the org id and the org's own category/product names. A
  // non-ok here used to be papered over (org id -1, empty lists), which produced
  // a draft with no category and no product and nothing in the logs — the leader
  // had to notice the gap themselves.
  if (!meRes.ok || !categoriesRes.ok || !productsRes.ok) {
    throw new KnowledgeBuilderError(
      "Could not load your categories and products, so the draft was not generated. Try again.",
      502
    );
  }
  const { user }: { user: { organization_id: number } } = await meRes.json();
  const { knowledge_categories: allCategories }: { knowledge_categories: (NamedOption & { organization_id: number })[] } =
    await categoriesRes.json();
  const { products: allProducts }: { products: (NamedOption & { organization_id: number })[] } = await productsRes.json();
  // docs/adr.md ADR-030 #9 — both endpoints also return knowledge_sharing_group
  // siblings' own categories/products for display, but a new knowledge item
  // can only ever be attached to THIS org's own records (KnowledgeItemController::
  // store()'s Rule::exists()->where('organization_id', ...) enforces this
  // server-side too) — filtering here up front avoids the AI ever picking a
  // shared org's product/category name and getting a confusing 422 back.
  const categories = allCategories.filter((c) => c.organization_id === user.organization_id);
  const products = allProducts.filter((p) => p.organization_id === user.organization_id);

  const credentials = await getLlmCredentials(request, "leader", ["deepseek"]);
  const { object: draft, usage } = await generateObject({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal, DEFAULT_LONG_LLM_TIMEOUT_MS),
    schema: draftSchema,
    // A leader pasting a large source document (seen in production: a
    // 51K-char paste) pushes the model toward an equally large `content`
    // field to stay faithful to it. Without an explicit cap, the AI SDK
    // falls back to the provider's own default (historically ~4096 tokens
    // for DeepSeek), which truncates mid-JSON and fails schema validation
    // — the exact "could not generate a draft" failure this guards
    // against. 16000 tokens (~200s at DeepSeek's ~80 tok/s, live-measured)
    // stays under Vercel's 300s function timeout with room to spare.
    maxOutputTokens: 16000,
    prompt: [
      "Based on the chat below between a leader and an AI knowledge-building assistant, produce a structured knowledge base entry.",
      `Existing categories in this organization: ${categories.map((c) => c.name).join(", ") || "(none yet)"}.`,
      `Existing products in this organization: ${products.map((p) => p.name).join(", ") || "(none yet)"}.`,
      "Only pick a category_name/product_name from those exact lists if one truly fits — otherwise return null, don't invent a new one.",
      "---",
      transcript,
    ].join("\n"),
  });

  // docs/adr.md ADR-069 #4 — fail-open, same reasoning as
  // handleKnowledgeBuilderTurn's usage-logging block above.
  try {
    await recordLlmUsage(request, {
      provider: "deepseek",
      model: COMPLETION_MODEL_ID,
      purpose: "knowledge_builder",
      prompt_tokens: usage.inputTokens,
      cached_tokens: usage.inputTokenDetails.cacheReadTokens,
      completion_tokens: usage.outputTokens,
    });
  } catch (error) {
    console.error("[llm/knowledge-builder] failed to record llm usage", error);
  }

  const createRes = await backendFetch(request, "/api/leader/knowledge-items", {
    method: "POST",
    body: JSON.stringify({
      title: draft.title,
      category_id: resolveByName(draft.category_name, categories),
      product_id: resolveByName(draft.product_name, products),
      approved_content: draft.content,
      language: draft.language,
      is_official_fact: draft.is_official_fact,
      tags: draft.tags,
      question_variations: draft.question_variations,
      customer_response_example: draft.customer_response_example,
      creation_method: "ai_knowledge_builder",
      source_conversation_id: conversationId,
    }),
  });
  if (!createRes.ok) {
    throw new KnowledgeBuilderError("The draft was generated but could not be saved.", createRes.status);
  }

  return createRes.json();
}

// BUILD-6 — regenerate one field of an already-created draft, from the
// existing edit page (EditKnowledgeItemClient.tsx), not the builder chat.
const REGENERATABLE_FIELDS: Record<string, string> = {
  title: "title",
  approved_content: "main approved content",
  question_variations: "question variations an agent might ask, one per line",
  customer_response_example: "example of how an agent could phrase this to a customer",
};

export async function regenerateKnowledgeField(
  request: NextRequest,
  body: { field: string; currentDraft: Record<string, unknown> }
) {
  if (!(body.field in REGENERATABLE_FIELDS)) {
    throw new KnowledgeBuilderError("Unsupported field.", 422);
  }

  const credentials = await getLlmCredentials(request, "leader", ["deepseek"]);
  const { text, usage } = await generateText({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal),
    system:
      "You regenerate one field of a knowledge base draft at a time. Return ONLY the new value as plain text — no quotes, no markdown, no explanation, no field name prefix.",
    prompt: [
      `Regenerate the "${REGENERATABLE_FIELDS[body.field]}" field, staying consistent with the rest of this draft:`,
      JSON.stringify(body.currentDraft, null, 2),
    ].join("\n\n"),
  });

  // docs/adr.md ADR-069 #4 — fail-open, same reasoning as the other two
  // usage-logging blocks above.
  try {
    await recordLlmUsage(request, {
      provider: "deepseek",
      model: COMPLETION_MODEL_ID,
      purpose: "knowledge_builder",
      prompt_tokens: usage.inputTokens,
      cached_tokens: usage.inputTokenDetails.cacheReadTokens,
      completion_tokens: usage.outputTokens,
    });
  } catch (error) {
    console.error("[llm/knowledge-builder] failed to record llm usage", error);
  }

  return { value: text.trim() };
}
