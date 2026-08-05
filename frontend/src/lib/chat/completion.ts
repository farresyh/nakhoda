import { streamText } from "ai";
import { NextRequest } from "next/server";
import { after } from "next/server";
import { completionModel } from "@/lib/ai/provider";
import { runGatekeeper } from "@/lib/chat/gatekeeper";
import { retryWithJitter } from "@/lib/chat/reliability";
import { generateConversationTitle } from "@/lib/chat/titleGeneration";
import { backendFetch } from "@/lib/server/backendFetch";

/**
 * Orchestrates one chat turn for /llm/chat (docs/prd.md §8.3/§10/§13,
 * docs/adr.md ADR-023). Five possible outcomes per turn, in order:
 *
 * 1. Gatekeeper layer 1 (blocked) — off-topic/prompt-injection, zero cost.
 * 2. Gatekeeper layer 2 (canned) — greeting/small-talk, zero cost.
 * 3. Gatekeeper layer 3 / /api/retrieve's gatekeeper_match — exact/near
 *    question_variations hit, zero embedding+LLM cost.
 * 4. /api/retrieve's sufficient=false — no LLM call for a factual answer
 *    (CHAT-6/CHAT-8's actual enforcement, not a prompt instruction). Also
 *    records an unanswered_questions row in the background (docs/prd.md
 *    §8.10 UQ-1, docs/adr.md ADR-024 #2).
 * 5. sufficient=true — the only outcome that calls an LLM at all, streamed
 *    to the agent immediately; persistence happens in the background via
 *    `after()` (ADR-023 #7), never blocking what the agent sees.
 *
 * Every outcome writes a message row up front (write-ahead,
 * response_status='in_progress') before doing anything else — outcomes
 * 1-4 fill it in synchronously (fast, no external LLM latency to hide);
 * only outcome 5 defers the fill-in to the background.
 */

type ChatRequestBody = {
  conversationId: number | null;
  message: string;
  scope?: "all" | "general" | "product";
  productId?: number;
  categoryId?: number;
};

type RetrievedChunk = {
  knowledge_version_id: number;
  chunk_source_field: string;
  chunk_index: number;
  content: string;
  content_type: string;
  similarity_score: number;
};

const INSUFFICIENT_KNOWLEDGE_REPLY =
  "I don't have approved knowledge to answer that confidently yet. I've noted the question so your leader can review it — in the meantime, please check with your leader directly for this one.";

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

function buildSystemPrompt(chunks: RetrievedChunk[]): string {
  const knowledge = chunks.map((chunk) => `[${chunk.content_type}] ${chunk.content}`).join("\n\n");

  return [
    "You are Nakhoda's Knowledge Assistant, helping an insurance agent answer customer questions and handle situations professionally.",
    "Rules you must follow strictly:",
    "- Only use the Approved Knowledge below to answer factual/product questions. Never invent, guess, or use outside knowledge for product facts, prices, coverage, or procedures.",
    "- Respond in the same language style as the agent's message (Bahasa Malaysia, English, or a natural mix — match them, don't force one language).",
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
        const title = await generateConversationTitle(body.message);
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

  const respondInstantly = async (content: string, responseStatus: string, sources: Array<Record<string, unknown>> = []) => {
    await fillInMessage(request, assistantMessage.id, { content, response_status: responseStatus });
    await attachSources(request, assistantMessage.id, sources);

    return Response.json(
      {
        type: "instant",
        conversationId,
        message: { id: assistantMessage.id, role: "assistant", content, response_status: responseStatus },
      },
      {
        headers: {
          "X-Conversation-Id": String(conversationId),
          "X-Assistant-Message-Id": String(assistantMessage.id),
        },
      }
    );
  };

  const gatekeeperResult = runGatekeeper(body.message);
  if (gatekeeperResult.action === "blocked") {
    return respondInstantly(gatekeeperResult.message, "blocked");
  }
  if (gatekeeperResult.action === "canned") {
    return respondInstantly(gatekeeperResult.message, "canned");
  }

  const retrieveRes = await backendFetch(request, "/api/retrieve", {
    method: "POST",
    body: JSON.stringify({
      query: body.message,
      scope: body.scope,
      product_id: body.productId,
      category_id: body.categoryId,
    }),
  });
  if (!retrieveRes.ok) throw new ChatError("Retrieval failed.", retrieveRes.status);
  const retrieval: {
    gatekeeper_match: boolean;
    sufficient: boolean;
    knowledge_version_id?: number;
    customer_response_example?: string;
    chunks: RetrievedChunk[];
  } = await retrieveRes.json();

  if (retrieval.gatekeeper_match) {
    return respondInstantly(retrieval.customer_response_example ?? "", "answered", [
      {
        knowledge_version_id: retrieval.knowledge_version_id,
        chunk_source_field: "customer_response_example",
        chunk_index: 0,
        similarity_score: 1,
      },
    ]);
  }

  if (!retrieval.sufficient) {
    // ADR-024 #2 — fired in the background via after(), same as CONV-3's
    // title generation: the embedding call this makes on the Laravel side
    // has real network latency, and this instant-JSON outcome must not
    // wait on it. No retry-with-jitter here (unlike ADR-023 #7's message
    // persistence) — losing one unanswered_questions record to a transient
    // failure isn't the same failure class as losing a message the agent
    // already saw; not worth the extra infra for Phase 5.
    after(async () => {
      try {
        const res = await backendFetch(request, "/api/unanswered-questions", {
          method: "POST",
          body: JSON.stringify({
            conversation_id: conversationId,
            message_id: assistantMessage.id,
            question_text: body.message,
            scope: body.scope,
            product_id: body.productId,
            category_id: body.categoryId,
          }),
        });
        if (!res.ok) throw new Error(`unanswered-questions create failed: ${res.status}`);
      } catch (error) {
        console.error("[llm/chat] failed to record the unanswered question", error);
      }
    });

    return respondInstantly(INSUFFICIENT_KNOWLEDGE_REPLY, "insufficient");
  }

  const result = streamText({
    model: completionModel(),
    system: buildSystemPrompt(retrieval.chunks),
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
          retrieval.chunks.map((chunk) => ({
            knowledge_version_id: chunk.knowledge_version_id,
            chunk_source_field: chunk.chunk_source_field,
            chunk_index: chunk.chunk_index,
            similarity_score: chunk.similarity_score,
          }))
        )
      );
    } catch (error) {
      // Every retry attempt failed — the row stays 'in_progress'. Nothing
      // more to do here; the slice-7 sweep job is the intended backstop.
      console.error("[llm/chat] failed to persist the streamed answer after all retries", error);
    }
  });

  const streamResponse = result.toTextStreamResponse();
  streamResponse.headers.set("X-Conversation-Id", String(conversationId));
  streamResponse.headers.set("X-Chat-Response-Type", "stream");
  streamResponse.headers.set("X-Assistant-Message-Id", String(assistantMessage.id));

  return streamResponse;
}
