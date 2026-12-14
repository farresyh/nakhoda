import { generateObject, generateText, type ModelMessage } from "ai";
import { NextRequest } from "next/server";
import { z } from "zod";
import { COMPLETION_MODEL_ID, completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { createRouteAbortSignal, DEFAULT_LONG_LLM_TIMEOUT_MS } from "@/lib/ai/routeError";
import { recordAiSdkUsageSafe } from "@/lib/ai/usageReporter";
import { backendFetch } from "@/lib/server/backendFetch";
import { checkChatQuota, QUOTA_EXCEEDED_REPLY, type UsageStatus } from "@/lib/chat/completion";

/**
 * docs/adr.md ADR-071 — Scenario Builder, the second mode of "Teach the
 * Assistant". Deliberately mirrors knowledgeBuilder.ts's shape as closely
 * as possible (ADR-071's Rationale — one mental model for the whole
 * surface, not two):
 *
 * - Reuses `conversations`/`messages` with `mode='scenario_builder'` — no
 *   new table (ADR-071 #1).
 * - The clarifying-question turn is a plain non-streaming `generateText()`,
 *   no gatekeeper/no sufficiency gate — same reasoning as Knowledge
 *   Builder (leader authoring content, leader decides when it's ready,
 *   ADR-071 #3).
 * - "Generate Draft" (ADR-071 #4/#5) is `generateObject` against the
 *   transcript, then an immediate `POST` to the EXISTING
 *   `RoleplayScenarioController::store()` with `creation_method=
 *   ai_scenario_builder` + `source_conversation_id` set — the controller
 *   defaults `status` to `inactive` for this creation_method (ADR-071 #4),
 *   so the leader lands on the real `/roleplay-scenarios` page (ADR-071
 *   #6) and reviews via the Edit modal + Activate toggle that already
 *   exist there — zero new review UI.
 * - Draws from the same chat usage pool as Knowledge Assistant/Builder
 *   (ADR-032) — no third pool, `checkChatQuota()` reused as-is.
 */

export class ScenarioBuilderError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

type ScenarioBuilderTurnBody = {
  conversationId: number | null;
  message: string;
};

type BuilderMessage = { role: "agent" | "assistant"; content: string | null };

async function ensureConversation(request: NextRequest, conversationId: number | null): Promise<number> {
  if (conversationId) return conversationId;

  const res = await backendFetch(request, "/api/conversations", {
    method: "POST",
    body: JSON.stringify({ mode: "scenario_builder" }),
  });
  if (!res.ok) throw new ScenarioBuilderError("Could not start a new scenario-builder conversation.", res.status);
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
  if (!res.ok) throw new ScenarioBuilderError("Could not save the message.", res.status);
  const { message } = await res.json();
  return message;
}

async function loadConversation(request: NextRequest, conversationId: number): Promise<{ messages: BuilderMessage[] }> {
  const res = await backendFetch(request, `/api/conversations/${conversationId}`);
  if (!res.ok) throw new ScenarioBuilderError("Could not load the conversation.", res.status);
  const { conversation } = await res.json();
  return conversation;
}

const SYSTEM_PROMPT = [
  "You are helping a leader at an insurance/sales agency author a new role-play training scenario for their team, through a short conversation.",
  "Ask short, specific clarifying questions — one or two at a time, never a long list — covering: the situation/backstory (what has already happened before the role-play starts), the simulated customer's personality (e.g. skeptical, price-sensitive, rushed), the difficulty level (easy/medium/hard), and which product (if any) this scenario is about.",
  "Once you have enough to draft something genuinely useful, tell the leader they can click \"Generate Draft\" whenever ready — you never generate the actual draft inside the chat yourself, that happens through a separate action once they're ready.",
  "Keep every reply short and conversational, like a helpful colleague, not a form.",
].join("\n");

export async function handleScenarioBuilderTurn(request: NextRequest, body: ScenarioBuilderTurnBody) {
  if (!body.message || !body.message.trim()) {
    throw new ScenarioBuilderError("message is required.", 422);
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

  await recordAiSdkUsageSafe(
    request,
    { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "knowledge_builder" },
    usage,
    "llm/scenario-builder",
  );

  const message = await createMessage(request, conversationId, {
    role: "assistant",
    content: text,
    response_status: "answered",
  });

  return { conversationId, message, usageStatus };
}

const draftSchema = z.object({
  title: z.string().describe("A short, specific title for this role-play scenario."),
  situation_brief: z
    .string()
    .describe(
      "The concrete backstory the AI customer will act from — what has already happened before the role-play starts, e.g. 'Customer already has a competitor policy, wants to compare price, skeptical of insurance agents.'"
    ),
  customer_personality: z.string().describe("A short label for the simulated customer's personality, e.g. 'skeptical' or 'rushed'."),
  difficulty: z.enum(["easy", "medium", "hard"]),
  training_type_name: z.string().nullable().describe("Best-guess training type name from the org's existing training types, or null if none fit."),
  product_name: z.string().nullable().describe("Best-guess product name from the org's existing products, or null if none fit."),
});

type NamedOption = { id: number; name: string };

function resolveByName(name: string | null, options: NamedOption[]): number | null {
  if (!name) return null;
  const match = options.find((option) => option.name.trim().toLowerCase() === name.trim().toLowerCase());
  return match?.id ?? null;
}

export async function generateScenarioBuilderDraft(request: NextRequest, conversationId: number) {
  const conversation = await loadConversation(request, conversationId);
  if (conversation.messages.length === 0) {
    throw new ScenarioBuilderError("Chat with the assistant a little before generating a draft.", 422);
  }
  const transcript = conversation.messages
    .map((m) => `${m.role === "agent" ? "Leader" : "Assistant"}: ${m.content ?? ""}`)
    .join("\n");

  const [meRes, trainingTypesRes, productsRes] = await Promise.all([
    backendFetch(request, "/api/me"),
    backendFetch(request, "/api/roleplay-training-types"),
    backendFetch(request, "/api/products"),
  ]);
  const { user }: { user: { organization_id: number } } = meRes.ok
    ? await meRes.json()
    : { user: { organization_id: -1 } };
  // RoleplayTrainingTypeController::index() has no cross-org sharing
  // behavior (org-scoped via BelongsToOrganization only) — unlike products,
  // no client-side org filter needed here.
  const { roleplay_training_types: trainingTypes }: { roleplay_training_types: NamedOption[] } = trainingTypesRes.ok
    ? await trainingTypesRes.json()
    : { roleplay_training_types: [] };
  // docs/adr.md ADR-030/ADR-044 #14 — /api/products also returns
  // knowledge_sharing_group siblings' own products for display (same
  // reasoning as knowledgeBuilder.ts's category/product fetch) — a new
  // scenario can only ever be attached to THIS org's own product
  // (RoleplayScenarioController::store()'s Rule::exists()->where(
  // 'organization_id', ...) enforces this server-side too), so filter
  // here up front to avoid the AI picking a shared org's product name.
  const { products: allProducts }: { products: (NamedOption & { organization_id: number })[] } = productsRes.ok
    ? await productsRes.json()
    : { products: [] };
  const products = allProducts.filter((p) => p.organization_id === user.organization_id);

  const credentials = await getLlmCredentials(request, "leader", ["deepseek"]);
  const { object: draft, usage } = await generateObject({
    model: completionModel(credentials.deepseek),
    abortSignal: createRouteAbortSignal(request.signal, DEFAULT_LONG_LLM_TIMEOUT_MS),
    schema: draftSchema,
    // Same explicit cap as knowledgeBuilder.ts's generateObject call, for
    // parity — this schema's fields are shorter so the risk is lower here,
    // but it's the identical generateObject-against-a-long-transcript
    // shape, so it gets the identical guard rather than assuming it's fine.
    maxOutputTokens: 16000,
    prompt: [
      "Based on the chat below between a leader and an AI scenario-building assistant, produce a structured role-play training scenario.",
      `Existing training types in this organization: ${trainingTypes.map((t) => t.name).join(", ") || "(none yet)"}.`,
      `Existing products in this organization: ${products.map((p) => p.name).join(", ") || "(none yet)"}.`,
      "Only pick a training_type_name/product_name from those exact lists if one truly fits — otherwise return null, don't invent a new one.",
      "---",
      transcript,
    ].join("\n"),
  });

  await recordAiSdkUsageSafe(
    request,
    { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "knowledge_builder" },
    usage,
    "llm/scenario-builder-draft",
  );

  const createRes = await backendFetch(request, "/api/roleplay-scenarios", {
    method: "POST",
    body: JSON.stringify({
      title: draft.title,
      training_type_id: resolveByName(draft.training_type_name, trainingTypes),
      product_id: resolveByName(draft.product_name, products),
      customer_personality: draft.customer_personality,
      difficulty: draft.difficulty,
      situation_brief: draft.situation_brief,
      creation_method: "ai_scenario_builder",
      source_conversation_id: conversationId,
    }),
  });
  if (!createRes.ok) {
    throw new ScenarioBuilderError("The draft was generated but could not be saved.", createRes.status);
  }

  return createRes.json();
}
