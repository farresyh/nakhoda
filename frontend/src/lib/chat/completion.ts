import { streamText } from "ai";
import { NextRequest } from "next/server";
import { after } from "next/server";
import { completionModel } from "@/lib/ai/provider";
import { getLlmCredentials } from "@/lib/ai/credentials";
import { runGatekeeper } from "@/lib/chat/gatekeeper";
import { reRankChunks } from "@/lib/chat/reRanker";
import { retryWithJitter } from "@/lib/chat/reliability";
import { generateConversationTitle } from "@/lib/chat/titleGeneration";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";
import { languageInstruction } from "@/lib/roleplay/language";

async function getOrgLanguage(request: NextRequest): Promise<string> {
  try {
    const res = await backendFetch(request, "/api/system-settings", { method: "GET" });
    if (res.ok) {
      const data = await res.json();
      const enabled = data?.enabled_languages ?? null;
      return enabled?.[0] ?? "ms";
    }
  } catch {}
  return "ms";
}

/**
 * Orchestrates one chat turn for /llm/chat (docs/prd.md §8.3/§10/§13,
 * docs/adr.md ADR-023, ADR-038). Six possible outcomes per turn, in order:
 *
 * 0. GET /api/usage/check's pool=chat status is 'blocked' (docs/adr.md
 *    ADR-029/ADR-032) — the org's monthly chat pool is exhausted, zero
 *    cost, runs before the gatekeeper so nothing downstream ever fires.
 * 1. Gatekeeper layer 1 (blocked) — off-topic/prompt-injection, zero cost.
 * 2. Gatekeeper layer 2 (canned) — greeting/small-talk, zero cost.
 * 3. Gatekeeper layer 3 / /api/retrieve's gatekeeper_match — exact/near
 *    question_variations hit, zero embedding+LLM cost.
 * 4. /api/retrieve returns chunks → LLM re-ranker (ADR-038) determines
 *    relevance. If insufficient: one cheap `generateObject` call, instant
 *    JSON, background unanswered_questions record with missing_context.
 * 5. re-ranker sufficient=true — the only outcome that calls the full LLM
 *    for answer generation, streamed to the agent immediately; persistence
 *    happens in the background via `after()` (ADR-023 #7), never blocking
 *    what the agent sees.
 *
 * Every outcome writes a message row up front (write-ahead,
 * response_status='in_progress') before doing anything else — outcomes
 * 0-4 fill it in synchronously; only outcome 5 defers the fill-in to the
 * background. Every outcome also carries the chat pool's `usageStatus`
 * ('ok'/'warning'/'blocked') so the UI can show a non-numeric usage banner
 * regardless of which outcome fired (ADR-032 #3).
 */

type ChatRequestBody = {
  conversationId: number | null;
  message: string;
};

type RetrievedChunk = {
  knowledge_version_id: number;
  chunk_source_field: string;
  chunk_index: number;
  content: string;
  is_official_fact: boolean;
  similarity_score: number;
};

const INSUFFICIENT_KNOWLEDGE_REPLY =
  "I don't have approved knowledge to answer that confidently yet. I've noted the question so your leader can review it — in the meantime, please check with your leader directly for this one.";

// docs/adr.md ADR-029 #9 — never states an exact number to the agent, only
// that the team-wide limit is reached.
export const QUOTA_EXCEEDED_REPLY =
  "Your team's monthly usage limit has been reached for this month. Please contact your leader.";

export type UsageStatus = "ok" | "warning" | "blocked";

// Exported for src/lib/ai/knowledgeBuilder.ts (docs/adr.md ADR-035 #5) — the
// builder's completion calls draw from the same chat pool, no third pool.
export async function checkChatQuota(request: NextRequest): Promise<UsageStatus> {
  // docs/adr.md ADR-032 #1 — Laravel computes the status once; this just
  // reads it. Fails open (treated as "ok") on a network/backend error —
  // usage-metering must never be the reason a real chat turn breaks.
  try {
    const res = await backendFetch(request, "/api/usage/check?pool=chat", { method: "GET" });
    if (!res.ok) return "ok";
    const data: { status: UsageStatus; bypassed: boolean } = await res.json();
    return data.bypassed ? "ok" : data.status;
  } catch (error) {
    console.error("[llm/chat] usage check failed, failing open", error);
    return "ok";
  }
}

export class ChatError extends Error {
  constructor(
    message: string,
    public status: number
  ) {
    super(message);
  }
}

async function ensureConversation(request: NextRequest, conversationId: number | null): Promise<number> {
  if (conversationId) return conversationId;

  const res = await backendFetch(request, "/api/conversations", { method: "POST" });
  if (!res.ok) throw new ChatError("Could not start a new conversation.", res.status);
  const { conversation } = await res.json();
  return conversation.id;
}

async function setConversationTitle(request: NextRequest, conversationId: number, title: string) {
  const res = await backendFetch(request, `/api/conversations/${conversationId}`, {
    method: "PUT",
    body: JSON.stringify({ title }),
  });
  if (!res.ok) throw new ChatError("Could not set the conversation title.", res.status);
}

async function createMessage(
  request: NextRequest,
  conversationId: number,
  data: { role: "agent" | "assistant"; content: string | null; response_status?: string | null }
) {
  const res = await backendFetch(request, `/api/conversations/${conversationId}/messages`, {
    method: "POST",
    body: JSON.stringify(data),
  });
  if (!res.ok) throw new ChatError("Could not save the message.", res.status);
  const { message } = await res.json();
  return message;
}

async function fillInMessage(
  request: NextRequest,
  messageId: number,
  data: { content: string; response_status: string }
) {
  const res = await backendFetch(request, `/api/messages/${messageId}`, {
    method: "PUT",
    body: JSON.stringify(data),
  });
  if (!res.ok) throw new ChatError("Could not update the message.", res.status);
  return res.json();
}

async function attachSources(request: NextRequest, messageId: number, sources: Array<Record<string, unknown>>) {
  if (sources.length === 0) return;
  const res = await backendFetch(request, `/api/messages/${messageId}/sources`, {
    method: "POST",
    body: JSON.stringify({ sources }),
  });
  if (!res.ok) throw new ChatError("Could not save the message sources.", res.status);
}

function buildSystemPrompt(chunks: RetrievedChunk[], orgLanguage: string): string {
  const knowledge = chunks.map((chunk) => chunk.is_official_fact ? `[FAKTA RASMI] ${chunk.content}` : chunk.content).join("\n\n");

  return [
    "You are Nakhoda's Knowledge Assistant, helping an insurance agent answer customer questions and handle situations professionally.",
    "Rules you must follow strictly:",
    "- Only use the Approved Knowledge below to answer factual/product questions. Never invent, guess, or use outside knowledge for product facts, prices, coverage, or procedures.",
    // docs/adr.md ADR-037 Slice 1 — language is now the leader-set
    // enabled_languages, not a soft auto-detect; one authoritative source.
    languageInstruction(orgLanguage),
    "- Never state or imply an official approval, suitability decision, underwriting decision, claim outcome, or guarantee. This is guidance only — the agent and their leader/compliance remain the decision-makers.",
    "- If the agent describes a customer scenario, identify what's missing, ask relevant clarifying questions, and suggest a next action grounded in the Approved Knowledge.",
    "- Speak naturally and conversationally, like a knowledgeable senior colleague — never mention \"chunks\", \"documents\", \"sources\", or any internal citation mechanism.",
    "",
    "Approved Knowledge for this question:",
    knowledge,
  ].join("\n");
}

export async function handleChatMessage(request: NextRequest, body: ChatRequestBody): Promise<Response> {
  if (!body.message || !body.message.trim()) {
    throw new ChatError("message is required.", 422);
  }

  const isNewConversation = !body.conversationId;
  const conversationId = await ensureConversation(request, body.conversationId);

  if (isNewConversation) {
    // CONV-3 — fired in the background, never blocks the turn itself. Best
    // effort: if title generation or the follow-up PUT fails, the
    // conversation is simply left untitled, same as if this had never run.
    after(async () => {
      try {
        const titleCredentials = await getLlmCredentials(request);
        const title = await generateConversationTitle(body.message, titleCredentials.deepseek_api_key ?? undefined);
        await setConversationTitle(request, conversationId, title);
      } catch (error) {
        console.error("[llm/chat] conversation title generation failed", error);
      }
    });
  }

  await createMessage(request, conversationId, { role: "agent", content: body.message });
  const assistantMessage = await createMessage(request, conversationId, {
    role: "assistant",
    content: null,
    response_status: "in_progress",
  });

  const respondInstantly = async (
    content: string,
    responseStatus: string,
    sources: Array<Record<string, unknown>> = [],
    usageStatus: UsageStatus = "ok"
  ) => {
    await fillInMessage(request, assistantMessage.id, { content, response_status: responseStatus });
    await attachSources(request, assistantMessage.id, sources);

    return Response.json(
      {
        type: "instant",
        conversationId,
        message: { id: assistantMessage.id, role: "assistant", content, response_status: responseStatus },
        // docs/adr.md ADR-032 #3 — the agent-facing UI reads this to show a
        // non-numeric "usage running high" banner at warning; never send
        // used/limit here, only the computed status (ADR-029 #9).
        usageStatus,
      },
      {
        headers: {
          "X-Conversation-Id": String(conversationId),
          "X-Assistant-Message-Id": String(assistantMessage.id),
          "X-Usage-Status": usageStatus,
        },
      }
    );
  };

  // docs/adr.md ADR-029 (Consequence)/ADR-032 #8 — runs before the
  // gatekeeper, ahead of any LLM/embedding cost. quota_exceeded joins the
  // zero-cost blocked/canned/gatekeeper_match class of outcomes.
  const chatUsageStatus = await checkChatQuota(request);
  if (chatUsageStatus === "blocked") {
    return respondInstantly(QUOTA_EXCEEDED_REPLY, "quota_exceeded", [], "blocked");
  }

  const gatekeeperResult = runGatekeeper(body.message);
  if (gatekeeperResult.action === "blocked") {
    return respondInstantly(gatekeeperResult.message, "blocked", [], chatUsageStatus);
  }
  if (gatekeeperResult.action === "canned") {
    return respondInstantly(gatekeeperResult.message, "canned", [], chatUsageStatus);
  }

  const retrieveRes = await backendFetch(request, "/api/retrieve", {
    method: "POST",
    body: JSON.stringify({
      query: body.message,
    }),
  });
  if (!retrieveRes.ok) throw new ChatError("Retrieval failed.", retrieveRes.status);
  const retrieval: {
    gatekeeper_match: boolean;
    knowledge_version_id?: number;
    customer_response_example?: string;
    chunks: RetrievedChunk[];
  } = await retrieveRes.json();

  if (retrieval.gatekeeper_match) {
    return respondInstantly(
      retrieval.customer_response_example ?? "",
      "gatekeeper_match",
      [
        {
          knowledge_version_id: retrieval.knowledge_version_id,
          chunk_source_field: "customer_response_example",
          chunk_index: 0,
          similarity_score: 1,
        },
      ],
      chatUsageStatus
    );
  }

  // ADR-038 — sufficiency is now an LLM semantic judgment, not a numeric
  // threshold comparison. The re-ranker reads all retrieved chunks and
  // determines which (if any) are genuinely relevant to the question.
  const credentials = await getLlmCredentials(request);
  const reRankResult = await reRankChunks(
    body.message,
    retrieval.chunks.map((chunk, i) => ({
      index: i,
      content: chunk.content,
      similarity_score: chunk.similarity_score,
    })),
    credentials.deepseek_api_key ?? undefined,
  );

  // docs/adr.md ADR-038 follow-up #52 — log every re-ranker verdict
  // (sufficient AND insufficient), not just the insufficient ones
  // unanswered_questions already records. Fire-and-forget, same pattern as
  // the other after() blocks in this function — a logging failure must
  // never delay or break the agent's actual answer.
  after(async () => {
    try {
      const res = await backendFetch(request, `/api/messages/${assistantMessage.id}/re-ranker-log`, {
        method: "POST",
        body: JSON.stringify({
          question_text: body.message,
          model: "deepseek-chat",
          sufficient: reRankResult.sufficient,
          relevant_chunk_indices: reRankResult.relevant_chunk_indices,
          reasoning: reRankResult.reasoning,
          chunk_similarity_scores: retrieval.chunks.map((chunk) => chunk.similarity_score),
        }),
      });
      if (!res.ok) throw new Error(`re-ranker-log create failed: ${res.status}`);
    } catch (error) {
      console.error("[llm/chat] failed to record the re-ranker log", error);
    }
  });

  if (!reRankResult.sufficient) {
    // ADR-038 #6 — record the missing context from the re-ranker so the
    // leader knows exactly what knowledge gap needs to be filled, not just
    // "score below cut-off". Fired in the background via after(), same as
    // the old ADR-024 #2 path — no retry-with-jitter here, losing one record
    // to a transient failure isn't the same failure class as losing a
    // message the agent already saw.
    after(async () => {
      try {
        const res = await backendFetch(request, "/api/unanswered-questions", {
          method: "POST",
          body: JSON.stringify({
            conversation_id: conversationId,
            message_id: assistantMessage.id,
            question_text: body.message,
            missing_context: reRankResult.reasoning,
          }),
        });
        if (!res.ok) throw new Error(`unanswered-questions create failed: ${res.status}`);
      } catch (error) {
        console.error("[llm/chat] failed to record the unanswered question", error);
      }
    });

    return respondInstantly(INSUFFICIENT_KNOWLEDGE_REPLY, "insufficient", [], chatUsageStatus);
  }

  // ADR-038 #5 — only the chunks identified as relevant by the re-ranker
  // are used for answer generation and recorded as message_sources.
  const relevantChunks = reRankResult.relevant_chunk_indices.map((i) => retrieval.chunks[i]);

  const orgLanguage = await getOrgLanguage(request);
  const result = streamText({
    model: completionModel(credentials.deepseek_api_key ?? undefined),
    system: buildSystemPrompt(relevantChunks, orgLanguage),
    prompt: body.message,
  });

  after(async () => {
    try {
      const text = await result.text;
      await retryWithJitter(() => fillInMessage(request, assistantMessage.id, { content: text, response_status: "answered" }));
      await retryWithJitter(() =>
        attachSources(
          request,
          assistantMessage.id,
          relevantChunks.map((chunk) => ({
            knowledge_version_id: chunk.knowledge_version_id,
            chunk_source_field: chunk.chunk_source_field,
            chunk_index: chunk.chunk_index,
            similarity_score: chunk.similarity_score,
          }))
        )
      );
    } catch (error) {
      console.error("[llm/chat] failed to persist the streamed answer after all retries", error);
    }
  });

  // docs/adr.md ADR-069 #4 — its own isolated try/catch, independent of the
  // message-persistence after() above: a usage-log failure must never be
  // conflated with (or block) persisting the actual answer.
  after(async () => {
    try {
      const usage = await result.usage;
      await retryWithJitter(() =>
        recordLlmUsage(request, {
          provider: "deepseek",
          model: "deepseek-chat",
          purpose: "chat",
          prompt_tokens: usage.inputTokens,
          cached_tokens: usage.inputTokenDetails.cacheReadTokens,
          completion_tokens: usage.outputTokens,
        })
      );
    } catch (error) {
      console.error("[llm/chat] failed to record llm usage", error);
    }
  });

  const streamResponse = result.toTextStreamResponse();
  streamResponse.headers.set("X-Conversation-Id", String(conversationId));
  streamResponse.headers.set("X-Chat-Response-Type", "stream");
  streamResponse.headers.set("X-Assistant-Message-Id", String(assistantMessage.id));
  streamResponse.headers.set("X-Usage-Status", chatUsageStatus);

  return streamResponse;
}
