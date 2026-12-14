import { createChatStreamResponse } from "@/lib/chat/streaming";
import { ChatRequestBudget, withChatSignal } from "@/lib/chat/requestBudget";
import { persistenceSignal } from "@/lib/chat/writeBudget";
import { recordTurnFailure } from "@/lib/chat/turnFailure";
import { logChatError } from "@/lib/chat/diagnostics";
import { streamText } from "ai";
import { NextRequest } from "next/server";
import { after } from "next/server";
import { COMPLETION_MODEL_ID, completionModel, WEB_SEARCH_MODEL_ID } from "@/lib/ai/provider";
import { getLlmCredentials, LlmCredentials } from "@/lib/ai/credentials";
import { recordAiSdkUsageSafe } from "@/lib/ai/usageReporter";
import { runGatekeeper } from "@/lib/chat/gatekeeper";
import { reRankChunks } from "@/lib/chat/reRanker";
import { retryWithJitter } from "@/lib/chat/reliability";
import { generateConversationTitle } from "@/lib/chat/titleGeneration";
import { recordLlmUsage } from "@/lib/llmUsage";
import { backendFetch } from "@/lib/server/backendFetch";
import { languageInstruction } from "@/lib/roleplay/language";
import { disambiguationIntroReply, insufficientKnowledgeReply, missingProductReply, webSearchPrivacyReply } from "@/lib/chat/fixedReplies";
import { condenseRetrievalQuery, fetchChatHistory, historyToModelMessages, HistoryPair } from "@/lib/chat/memory";
import { sanitizeSearchQuery, performOpenAiWebSearch, WebSearchCitation } from "@/lib/chat/webSearch";
import { preparePublicSearchText } from "@/lib/chat/webSearchPrivacy";

async function fetchChatSettings(request: NextRequest, signal?: AbortSignal) {
  const response = await withChatSignal(signal, () => backendFetch(
    request, "/api/system-settings", { method: "GET", cache: "no-store", signal },
  ));
  const settings = response.ok ? await withChatSignal(signal, () => response.json()) : null;
  return { response, settings };
}

function configuredLanguage(settings: { enabled_languages?: unknown } | null): string {
  const languages = settings?.enabled_languages;
  return Array.isArray(languages) && typeof languages[0] === "string" ? languages[0] : "ms";
}

// ADR-081: normal chat/follow-ups keep the existing language fallback.
export async function getOrgLanguage(request: NextRequest, signal?: AbortSignal): Promise<string> {
  try {
    return configuredLanguage((await fetchChatSettings(request, signal)).settings);
  } catch { signal?.throwIfAborted(); }
  return "ms";
}

// The UI's toggle is a hint only. The authenticated organization's settings
// must explicitly permit each opt-in turn before any provider call or write.
async function getWebSearchContext(request: NextRequest, question: string, signal?: AbortSignal) {
  let result: Awaited<ReturnType<typeof fetchChatSettings>>;
  try {
    result = await fetchChatSettings(request, signal);
  } catch (error) {
    signal?.throwIfAborted();
    logChatError("web_search", error);
    throw new ChatError("Could not verify whether web search is enabled. Please try again.", 503);
  }

  const { response, settings } = result;
  if (response.status === 401) throw new ChatError("Unauthenticated.", 401);
  if (response.status === 403 || settings?.enable_web_search_fallback === false) {
    throw new ChatError("Web search is not enabled for your team.", 403);
  }
  if (settings?.enable_web_search_fallback !== true) {
    throw new ChatError("Could not verify whether web search is enabled. Please try again.", 503);
  }

  const language = configuredLanguage(settings);
  const query = preparePublicSearchText(question);
  if (!query) throw new ChatError(webSearchPrivacyReply(language), 422);
  return { language, query };
}

/**
 * Orchestrates one chat turn for /llm/chat (docs/prd.md §8.3/§10/§13,
 * docs/adr.md ADR-023, ADR-038, ADR-080). Possible outcomes per turn, in
 * order:
 *
 * 0. GET /api/usage/check's pool=chat status is 'blocked' (docs/adr.md
 *    ADR-029/ADR-032) — the org's monthly chat pool is exhausted, zero
 *    cost, runs before the gatekeeper so nothing downstream ever fires.
 * 0.5. `body.selectedChunk` present (ADR-080 #3) — the agent picked a
 *    disambiguation option from a PRIOR turn. Still a real-cost turn (quota
 *    already checked above), but skips the gatekeeper/retrieve/re-rank
 *    entirely and streams straight off the one already-known, re-fetched
 *    chunk — see outcome 6 below, same streamAnswer() path.
 * 1. Gatekeeper layer 1 (blocked) — off-topic/prompt-injection, zero cost.
 * 2. Gatekeeper layer 2 (canned) — greeting/small-talk, zero cost.
 * 3. Gatekeeper layer 3 / /api/retrieve's gatekeeper_match — exact/near
 *    question_variations hit, zero embedding+LLM cost.
 * 4. /api/retrieve returns chunks → LLM re-ranker (ADR-038) determines
 *    relevance. If insufficient AND at least one chunk was retrieved
 *    (ADR-080 #2): instant JSON with response_status='disambiguation' and
 *    candidate chunk options for the agent to pick from — still creates the
 *    unanswered_questions record unconditionally, so leader visibility
 *    never depends on what the agent does with the options.
 * 5. Insufficient with zero chunks retrieved — nothing to disambiguate,
 *    unchanged from before ADR-080: instant JSON, background
 *    unanswered_questions record with missing_context.
 * 6. re-ranker sufficient=true (or outcome 0.5's disambiguation pick) — the
 *    only outcomes that call the full LLM for answer generation, streamed
 *    to the agent provisionally; ADR-092 emits terminal success only after
 *    normal provider completion and acknowledged atomic source/answer save.
 *
 * Every outcome writes a message row up front (write-ahead,
 * response_status='in_progress') before doing anything else — every
 * instant outcome (0 through 5) fills it in synchronously; outcome 6
 * finalizes within the streaming boundary. Every outcome also carries the
 * chat pool's `usageStatus` ('ok'/'warning'/'blocked') so the UI can show a
 * non-numeric usage banner regardless of which outcome fired (ADR-032 #3).
 */

// docs/adr.md ADR-080 #3 — identity only, never trusted with chunk content.
// The client only ever received a `label` for these (see
// DisambiguationOption below), so completion.ts always re-fetches the real
// content server-side by `id` before it's allowed anywhere near a prompt.
type SelectedChunkIdentity = {
  id: number;
  knowledge_version_id: number;
  chunk_source_field: string;
  chunk_index: number;
};

type ChatRequestBody = {
  conversationId: number | null;
  message: string;
  // docs/adr.md ADR-080 #3 — present only when the agent picked a
  // disambiguation option instead of typing a new free-text question.
  selectedChunk?: SelectedChunkIdentity;
  // docs/adr.md ADR-080 #4 — id of the original response_status=
  // 'disambiguation' message, so the matching unanswered_questions row can
  // be found and patched with the agent's pick.
  disambiguationMessageId?: number;
  // docs/adr.md ADR-087 #1 — present when the agent explicitly opted into
  // web search after an insufficient turn.
  webSearch?: {
    originalMessageId?: number;
  };
};

type RetrievedChunk = {
  id: number;
  knowledge_version_id: number;
  chunk_source_field: string;
  chunk_index: number;
  content: string;
  is_official_fact: boolean;
  similarity_score: number;
};

function hasAnswerText(value: unknown): value is string {
  return typeof value === "string" && /[^\s\u0085\u200B-\u200D\u2060]/u.test(value);
}

// Older APIs may still return wording-only hints. Never send them as
// evidence for a generated answer during a mixed deployment.
function isApprovedEvidence(chunk: RetrievedChunk): boolean {
  return hasAnswerText(chunk?.content) &&
    (chunk.chunk_source_field === "approved_content" || chunk.chunk_source_field === "customer_response_example");
}

// docs/adr.md ADR-080 #2 — shown to the agent, never the raw chunk content.
type DisambiguationOption = SelectedChunkIdentity & { label: string };

// docs/adr.md ADR-029 #9 — never states an exact number to the agent, only
// that the team-wide limit is reached.
export const QUOTA_EXCEEDED_REPLY =
  "Your team's monthly usage limit has been reached for this month. Please contact your leader.";

export type UsageStatus = "ok" | "warning" | "blocked";

// Exported for src/lib/ai/knowledgeBuilder.ts (docs/adr.md ADR-035 #5) — the
// builder's completion calls draw from the same chat pool, no third pool.
export async function checkChatQuota(request: NextRequest, signal?: AbortSignal): Promise<UsageStatus> {
  // docs/adr.md ADR-032 #1 — Laravel computes the status once; this just
  // reads it. Fails open (treated as "ok") on a network/backend error —
  // usage-metering must never be the reason a real chat turn breaks.
  try {
    const res = await withChatSignal(signal, () => backendFetch(request, "/api/usage/check?pool=chat", { method: "GET", signal }));
    if (!res.ok) {
      // Fails open on purpose, but not silently: a 401/403/404 here means the
      // check is broken for everyone and spend is effectively unlimited, which
      // is exactly the state an operator has to be able to see.
      logChatError("quota", new ChatError("usage check failed", res.status));
      return "ok";
    }
    const data: { status: UsageStatus; bypassed: boolean } = await withChatSignal(signal, () => res.json());
    return data.bypassed ? "ok" : data.status;
  } catch (error) {
    signal?.throwIfAborted();
    logChatError("quota", error);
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

async function ensureConversation(request: NextRequest, conversationId: number | null, signal?: AbortSignal): Promise<number> {
  signal?.throwIfAborted();
  if (conversationId) return conversationId;

  const res = await withChatSignal(signal, () => backendFetch(request, "/api/conversations", { method: "POST", signal }));
  if (!res.ok) throw new ChatError("Could not start a new conversation.", res.status);
  const { conversation } = await withChatSignal(signal, () => res.json());
  return conversation.id;
}

async function setConversationTitle(request: NextRequest, conversationId: number, title: string, signal?: AbortSignal) {
  const res = await withChatSignal(signal, () => backendFetch(request, `/api/conversations/${conversationId}`, {
    method: "PUT",
    signal,
    body: JSON.stringify({ title }),
  }));
  if (!res.ok) throw new ChatError("Could not set the conversation title.", res.status);
}

async function createMessage(
  request: NextRequest,
  conversationId: number,
  data: { role: "agent" | "assistant"; content: string | null; response_status?: string | null },
  signal?: AbortSignal,
) {
  const res = await withChatSignal(signal, () => backendFetch(request, `/api/conversations/${conversationId}/messages`, {
    method: "POST",
    signal,
    body: JSON.stringify(data),
  }));
  if (!res.ok) throw new ChatError("Could not save the message.", res.status);
  const { message, chat_completion_version: version, chat_atomic_faq: atomicFaq } = await withChatSignal(signal, () => res.json());
  if (data.role === "assistant" && version !== 1) {
    throw new ChatError("Chat is being updated. Please try again after the update.", 503);
  }
  return { ...message, atomicFaq: atomicFaq === true };
}

async function fillInMessage(
  request: NextRequest,
  messageId: number,
  data: {
    content: string;
    response_status: string;
    disambiguation_options?: DisambiguationOption[];
    web_search_sources?: WebSearchCitation[];
  },
  signal?: AbortSignal,
) {
  const res = await withChatSignal(signal, () => backendFetch(request, `/api/messages/${messageId}`, {
    method: "PUT",
    signal,
    body: JSON.stringify(data),
  }));
  if (!res.ok) throw new ChatError("Could not update the message.", res.status);
  return withChatSignal(signal, () => res.json());
}

type VersionedCompletion = {
  content: string | null;
  response_status: "answered" | "gatekeeper_match" | "sync_failed";
  sources: Array<Record<string, unknown>>;
};

// One persistence boundary for sourced answers and their failure markers.
async function persistCompletion(
  request: NextRequest, messageId: number, data: VersionedCompletion
): Promise<"recorded" | "preserved"> {
  const res = await backendFetch(request, `/api/messages/${messageId}`, {
    method: "PUT",
    signal: persistenceSignal(),
    body: JSON.stringify({ completion_version: 1, ...data }),
  });
  if (!res.ok) throw new ChatError("Could not confirm the saved reply.", res.status);
  const ack = await res.json();
  if (ack.chat_completion_version !== 1 || ack.message?.id !== messageId) {
    throw new ChatError("Could not confirm the saved reply.", 502);
  }
  if (data.response_status === "sync_failed" &&
    (ack.message.response_status === "answered" || ack.message.response_status === "gatekeeper_match")) {
    return "preserved";
  }
  if (ack.message.response_status !== data.response_status || ack.message.content !== data.content) {
    throw new ChatError("Could not confirm the saved reply.", 502);
  }
  return "recorded";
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
    "- Preserve material conditions exactly: a cap is not a guaranteed payment, calendar days are not business days, and a prerequisite is not approval, and sending a form does not establish receipt. Do not add new policy conditions or procedures.",
    "- Never state or imply an official approval, suitability decision, underwriting decision, claim outcome, or guarantee. This is guidance only — the agent and their leader/compliance remain the decision-makers.",
    "- If the agent describes a customer scenario, identify what's missing, ask relevant clarifying questions, and suggest a next action grounded in the Approved Knowledge.",
    "- Speak naturally and conversationally, like a knowledgeable senior colleague — never mention \"chunks\", \"documents\", \"sources\", or any internal citation mechanism.",
    "",
    "Approved Knowledge for this question:",
    knowledge,
  ].join("\n");
}

export async function handleChatMessage(request: NextRequest, body: ChatRequestBody, budget: ChatRequestBudget): Promise<Response> {
  const { signal } = budget;
  signal.throwIfAborted();
  if (!body.message || !body.message.trim()) {
    throw new ChatError("message is required.", 422);
  }

  const webSearchContext = body.webSearch
    ? await getWebSearchContext(request, body.message, signal)
    : null;
  const isNewConversation = !body.conversationId;
  const conversationId = await ensureConversation(request, body.conversationId, signal);

  await createMessage(request, conversationId, { role: "agent", content: body.message }, signal);
  const assistantMessage = await createMessage(request, conversationId, {
    role: "assistant",
    content: null,
    response_status: "in_progress",
  }, signal);

  // Verify backend completion capability before scheduling even title work.
  if (isNewConversation && !webSearchContext) {
    after(async () => {
      try {
        const credentials = await getLlmCredentials(request, "member", ["deepseek"], budget.signal);
        const title = await generateConversationTitle(
          body.message,
          credentials.deepseek,
          signal,
          (usage) => recordAiSdkUsageSafe(
            request,
            { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "chat" },
            usage,
            "chat:title",
          ),
        );
        await setConversationTitle(request, conversationId, title, signal);
      } catch (error) { logChatError("title", error); }
    });
  }

  let stage: "request" | "retrieval" | "reranker" = "request";
  try {
  const respondInstantly = async (
    content: string,
    responseStatus: string,
    sources: Array<Record<string, unknown>> = [],
    usageStatus: UsageStatus = "ok",
    // docs/adr.md ADR-080 #2 — only set for response_status='disambiguation'.
    disambiguationOptions?: DisambiguationOption[],
    // docs/adr.md ADR-087 #1 — only set for response_status='web_search_answered'.
    webSearchSources?: WebSearchCitation[]
  ) => {
    // An instant reply is terminal: the row is filled in and the agent reads it
    // as a finished answer. Writing "" here produced a success row with no text
    // plus a billed usage entry — a web-search answer whose provider response
    // carried no message item. A blank FAQ match is filtered before this point.
    // Refuse before the write so the turn routes to the failure marker instead,
    // and the agent sees an honest error rather than an empty bubble.
    if (content.trim() === "") {
      throw new ChatError(`instant reply for ${responseStatus} has no content`, 502);
    }

    if (responseStatus === "gatekeeper_match") {
      signal.throwIfAborted();
      if (assistantMessage.atomicFaq) {
        // Never downgrade after a failed or uncertain atomic write.
        await retryWithJitter(() => persistCompletion(request, assistantMessage.id, {
          content,
          response_status: "gatekeeper_match",
          sources,
        }), {
          attempts: 3,
          baseDelayMs: 100,
          shouldRetry: error => !(error instanceof ChatError && error.status >= 400 && error.status < 500),
        });
      } else {
        // ADR-118 phase 1: an old backend does not advertise atomic FAQ.
        // Store the source before completing, so a failed attach cannot
        // leave a successful reply with no reference. Remove in phase 2.
        const res = await withChatSignal(signal, () => backendFetch(request, `/api/messages/${assistantMessage.id}/sources`, {
          method: "POST",
          signal,
          body: JSON.stringify({ sources }),
        }));
        if (!res.ok) throw new ChatError("Could not save the message sources.", res.status);
        await fillInMessage(request, assistantMessage.id, { content, response_status: "gatekeeper_match" }, signal);
      }
    } else {
      await fillInMessage(request, assistantMessage.id, {
        content,
        response_status: responseStatus,
        disambiguation_options: disambiguationOptions,
        web_search_sources: webSearchSources,
      }, signal);
    }

    return Response.json(
      {
        type: "instant",
        conversationId,
        message: {
          id: assistantMessage.id,
          role: "assistant",
          content,
          response_status: responseStatus,
          disambiguation_options: disambiguationOptions ?? null,
          web_search_sources: webSearchSources ?? null,
        },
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

  // docs/adr.md ADR-080 — streams the final answer for exactly one chunk
  // array, shared by the normal sufficient path and the "agent picked a
  // disambiguation option" path below (ADR-080 #3). ADR-092 owns answer
  // persistence inside this boundary; only auxiliary usage stays deferred.
  const streamAnswer = async (
    chunksToUse: RetrievedChunk[],
    credentials: LlmCredentials<"deepseek">,
    orgLanguage: string,
    // docs/adr.md ADR-082 #1 — last N `answered` pairs (ADR-082 #2/#3),
    // empty on a conversation's first turn. Shared by both the normal
    // sufficient path and the selectedChunk disambiguation-pick path
    // (ADR-080 #3), same as chunksToUse already is.
    history: HistoryPair[]
  ) => {
    const { abort, signal } = budget;
    signal.throwIfAborted();
    const result = streamText({
      model: completionModel(credentials.deepseek),
      system: buildSystemPrompt(chunksToUse, orgLanguage),
      messages: [...historyToModelMessages(history), { role: "user", content: body.message }],
      abortSignal: signal,
      onError: ({ error }) => turnLog("generation", error),
    });
    // ADR-098 — one clock for persistence, and it is not the request budget: a
    // finished answer must survive a budget that expired during preparation.
    const turnLog = (stage: "generation" | "persistence" | "failure_save", error: unknown) =>
      logChatError(stage, error, { message_id: assistantMessage.id });

    const save = (content: string | null, response_status: "answered" | "sync_failed") =>
      persistCompletion(request, assistantMessage.id, {
        content,
        response_status,
        sources: response_status === "answered" ? chunksToUse.map(chunk => ({
          knowledge_version_id: chunk.knowledge_version_id,
          chunk_source_field: chunk.chunk_source_field,
          chunk_index: chunk.chunk_index,
          similarity_score: chunk.similarity_score,
        })) : [],
      });
    // Usage failure never changes answer persistence, and never logs raw errors.
    after(async () => {
      try {
        const usage = await result.usage;
        await retryWithJitter(() => recordLlmUsage(request, {
          provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "chat",
          prompt_tokens: usage.inputTokens, cached_tokens: usage.inputTokenDetails.cacheReadTokens,
          completion_tokens: usage.outputTokens,
        }));
      } catch (error) { logChatError("usage", error); }
    });
    return createChatStreamResponse({
      parts: result.fullStream,
      abort, signal,
      deadlineMs: budget.remainingMs(),
      persist: text => retryWithJitter(async () => { await save(text, "answered"); }, {
        // A 4xx acknowledgement is a contract conflict, not a transient outage:
        // retrying it delays the terminal event without any chance of success.
        shouldRetry: error => !(error instanceof ChatError && error.status >= 400 && error.status < 500),
      }),
      // ADR-098 — bounded retry + verified ack, instead of one unverified call.
      fail: () => recordTurnFailure(() => save(null, "sync_failed"), turnLog),
      log: turnLog,
      headers: {
        "X-Conversation-Id": String(conversationId),
        "X-Assistant-Message-Id": String(assistantMessage.id),
        "X-Usage-Status": chatUsageStatus,
      },
    });
  };

  // docs/adr.md ADR-029 (Consequence)/ADR-032 #8 — runs before the
  // gatekeeper, ahead of any LLM/embedding cost. quota_exceeded joins the
  // zero-cost blocked/canned/gatekeeper_match class of outcomes.
  const chatUsageStatus = await checkChatQuota(request, signal);
  if (chatUsageStatus === "blocked") {
    return respondInstantly(QUOTA_EXCEEDED_REPLY, "quota_exceeded", [], "blocked");
  }

  // docs/adr.md ADR-087 — the agent opted into OpenAI Web Search after a
  // library-insufficient turn. Consumes 1 unit quota for this turn (2 units
  // total with the initial turn), sanitizes query to strip PII, calls OpenAI
  // Responses API with web_search_preview, and records draft to unanswered_questions.
  if (webSearchContext) {
    const orgLanguage = webSearchContext.language;
    const credentials = await getLlmCredentials(request, "member", ["deepseek", "openai"], signal);
    const sanitizedQuery = await sanitizeSearchQuery(
      webSearchContext.query,
      credentials.deepseek,
      signal,
      (usage) => {
        after(() => recordAiSdkUsageSafe(
          request,
          { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "chat" },
          usage,
          "chat:sanitize_search",
        ));
      },
    );
    if (!sanitizedQuery) {
      return respondInstantly(webSearchPrivacyReply(orgLanguage), "blocked", [], chatUsageStatus);
    }

    try {
      const searchResult = await performOpenAiWebSearch(
        sanitizedQuery,
        orgLanguage,
        credentials.openai,
        signal
      );

      const originalMessageId = body.webSearch?.originalMessageId;
      if (originalMessageId) {
        after(async () => {
          try {
            const res = await backendFetch(
              request,
              `/api/messages/${originalMessageId}/web-draft`,
              {
                method: "POST",
                body: JSON.stringify({
                  web_search_query: sanitizedQuery,
                  web_draft_answer: searchResult.text,
                  web_search_sources: searchResult.citations,
                }),
              }
            );
            if (!res.ok) throw new Error(`web-draft patch failed: ${res.status}`);
          } catch (error) {
            logChatError("web_search", error);
          }
        });
      }

      after(async () => {
        try {
          await retryWithJitter(() =>
            recordLlmUsage(request, {
              provider: "openai",
              model: WEB_SEARCH_MODEL_ID ?? "gpt-4o-mini",
              purpose: "chat",
              prompt_tokens: searchResult.usage?.promptTokens ?? 0,
              cached_tokens: 0,
              completion_tokens: searchResult.usage?.completionTokens ?? 0,
            })
          );
        } catch (error) {
          logChatError("usage", error);
        }
      });

      return respondInstantly(
        searchResult.text,
        "web_search_answered",
        [],
        chatUsageStatus,
        undefined,
        searchResult.citations
      );
    } catch (err) {
      // ADR-092: cancellation/deadline is not "insufficient knowledge".
      // Genuine ADR-087 provider failures keep their established fallback.
      signal.throwIfAborted();
      logChatError("web_search", err);
      return respondInstantly(insufficientKnowledgeReply(orgLanguage), "insufficient", [], chatUsageStatus);
    }
  }

  // docs/adr.md ADR-080 #3 — the agent picked a disambiguation option
  // instead of typing free text. This is still a second real-cost turn
  // (ADR-080 #6, quota already checked above), but gatekeeper/retrieve/
  // re-rank are all skipped entirely — the chunk is already known, and the
  // agent (a human) already made the relevance judgment a re-ranker call
  // would otherwise make. The chunk's content is NEVER taken from the
  // request body — only its identity — and is always re-fetched fresh here.
  if (body.selectedChunk) {
    // docs/adr.md ADR-080 follow-up — fetched once here, this IS a real-cost
    // turn regardless (unlike the zero-cost paths below), so there's no
    // "don't fetch on a free path" concern for this branch.
    const selectedChunkId = body.selectedChunk.id;
    const orgLanguage = await getOrgLanguage(request, signal);
    const chunkRes = await withChatSignal(signal, () => backendFetch(request, `/api/knowledge-chunks/${selectedChunkId}`, { method: "GET", signal }));
    if (!chunkRes.ok) {
      // Rare edge case (chunk unpublished/deleted between the disambiguation
      // response and the agent's click) — degrade to the same fallback text
      // a normal insufficient turn gets, rather than a hard error. Logged
      // because the agent's pick is discarded here: without a line, a broken
      // chunk route is indistinguishable from a library that knows nothing.
      logChatError("selection", new ChatError("selected chunk refetch failed", chunkRes.status));
      return respondInstantly(insufficientKnowledgeReply(orgLanguage), "insufficient", [], chatUsageStatus);
    }
    const { chunk } = await withChatSignal(signal, () => chunkRes.json());
    const selectedChunk: RetrievedChunk = {
      id: chunk.id,
      knowledge_version_id: chunk.knowledge_version_id,
      chunk_source_field: chunk.chunk_source_field,
      chunk_index: chunk.chunk_index,
      content: chunk.content,
      is_official_fact: chunk.is_official_fact,
      similarity_score: 1,
    };

    if (!isApprovedEvidence(selectedChunk)) {
      return respondInstantly(insufficientKnowledgeReply(orgLanguage), "insufficient", [], chatUsageStatus);
    }

    if (body.disambiguationMessageId) {
      // docs/adr.md ADR-080 #4 — best-effort, informational only; never
      // blocks or delays the actual answer below.
      after(async () => {
        try {
          const res = await backendFetch(request, `/api/messages/${body.disambiguationMessageId}/agent-selected-chunk`, {
            method: "POST",
            body: JSON.stringify({ chunk_label: body.message }),
          });
          if (!res.ok) throw new Error(`agent-selected-chunk failed: ${res.status}`);
        } catch (error) {
          logChatError("selection", error);
        }
      });
    }

    const credentials = await getLlmCredentials(request, "member", ["deepseek"], budget.signal);
    // docs/adr.md ADR-082 #1 — this is still a real generation call within
    // Knowledge Assistant chat, so it gets memory too; no condensation here
    // (there's no /api/retrieve call on this branch to condense a query for).
    const history = await fetchChatHistory(request, conversationId, signal);
    return await streamAnswer([selectedChunk], credentials, orgLanguage, history);
  }

  const gatekeeperResult = runGatekeeper(body.message);
  if (gatekeeperResult.action === "blocked") {
    return respondInstantly(gatekeeperResult.message, "blocked", [], chatUsageStatus);
  }
  if (gatekeeperResult.action === "canned") {
    return respondInstantly(gatekeeperResult.message, "canned", [], chatUsageStatus);
  }

  // docs/adr.md ADR-082 #1/#4/#10 — fetched here (first point past the
  // zero-cost gatekeeper exits) so the SAME credentials + history fetch
  // serve both the condensation call below and, further down, chunk_labels/
  // the disambiguation/insufficient replies/the final streamed answer.
  const credentials = await getLlmCredentials(request, "member", ["deepseek", "openai"], budget.signal);
  const history = await fetchChatHistory(request, conversationId, signal);
  const retrievalQuery = await condenseRetrievalQuery(
    history,
    body.message,
    credentials.deepseek,
    signal,
    (usage) => {
      after(() => recordAiSdkUsageSafe(
        request,
        { provider: "deepseek", model: COMPLETION_MODEL_ID, purpose: "chat" },
        usage,
        "chat:condense_query",
      ));
    },
  );

  stage = "retrieval";
  const retrieveRes = await withChatSignal(signal, () => backendFetch(request, "/api/retrieve", {
    method: "POST",
    signal,
    body: JSON.stringify({
      query: retrievalQuery,
    }),
  }));
  if (!retrieveRes.ok) throw new ChatError("Retrieval failed.", retrieveRes.status);
  const retrieval: {
    gatekeeper_match: boolean;
    knowledge_version_id?: number;
    customer_response_example?: string;
    chunks: RetrievedChunk[];
  } = await withChatSignal(signal, () => retrieveRes.json());

  if (retrieval.gatekeeper_match &&
    hasAnswerText(retrieval.customer_response_example) &&
    typeof retrieval.knowledge_version_id === "number" && Number.isSafeInteger(retrieval.knowledge_version_id) &&
    retrieval.knowledge_version_id > 0) {
    return await respondInstantly(
      retrieval.customer_response_example,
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

  const evidenceChunks = retrieval.chunks.filter(isApprovedEvidence);

  // ADR-038 — sufficiency is now an LLM semantic judgment, not a numeric
  // threshold comparison. The re-ranker reads all retrieved chunks and
  // determines which (if any) are genuinely relevant to the question.
  //
  // docs/adr.md ADR-080 follow-up — fetched here (not earlier) because this
  // is the first point past the zero-cost gatekeeper/gatekeeper_match exits;
  // reused below for chunk_labels, the disambiguation/insufficient replies,
  // and the final streamed answer, so it's only ever fetched once per turn.
  // credentials/history were already fetched above for the condensation
  // step (docs/adr.md ADR-082 #4/#10) — not re-fetched here.
  const orgLanguage = await getOrgLanguage(request, signal);
  stage = "reranker";
  budget.signal.throwIfAborted();
  const reRankResult = await reRankChunks(
    // docs/adr.md ADR-082 follow-up — the condensed, standalone query
    // (identical to raw body.message on turn 1 / any standalone question),
    // so the re-ranker's judgment and chunk_labels are grounded in the same
    // resolved question retrieval actually searched for, not a dangling
    // pronoun the chunks were never selected against.
    retrievalQuery,
    evidenceChunks.map((chunk, i) => ({
      index: i,
      content: chunk.content,
      similarity_score: chunk.similarity_score,
    })),
    credentials.deepseek,
    orgLanguage,
    budget.signal,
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
          model: COMPLETION_MODEL_ID,
          sufficient: reRankResult.sufficient,
          relevant_chunk_indices: reRankResult.relevant_chunk_indices,
          reasoning: reRankResult.reasoning,
          chunk_similarity_scores: evidenceChunks.map((chunk) => chunk.similarity_score),
        }),
      });
      if (!res.ok) throw new Error(`re-ranker-log create failed: ${res.status}`);
    } catch (error) {
      logChatError("reranker_log", error);
    }
  });

  if (!reRankResult.sufficient) {
    // ADR-038 #6 — record the missing context from the re-ranker so the
    // leader knows exactly what knowledge gap needs to be filled, not just
    // "score below cut-off". Fired in the background via after(), same as
    // the old ADR-024 #2 path — no retry-with-jitter here, losing one record
    // to a transient failure isn't the same failure class as losing a
    // message the agent already saw.
    //
    // docs/adr.md ADR-080 #2 — this record is created UNCONDITIONALLY here,
    // before the agent has any chance to disambiguate — leader visibility
    // into the knowledge gap must never depend on what the agent does next
    // (picks an option, dismisses, or just navigates away).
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
        logChatError("unanswered", error);
      }
    });

    if (reRankResult.missing_product_name) {
      return respondInstantly(missingProductReply(orgLanguage), "insufficient", [], chatUsageStatus);
    }

    // docs/adr.md ADR-080 #2 — with at least one chunk retrieved, offer the
    // agent a disambiguation choice instead of a dead-end escalation. A
    // 0-chunk retrieval has nothing to disambiguate, so it keeps the
    // original straight-to-insufficient behavior unchanged.
    if (reRankResult.chunk_labels.length > 0) {
      const disambiguationOptions: DisambiguationOption[] = reRankResult.chunk_labels
        .map((label, index) => {
          const chunk = evidenceChunks[index];
          if (!chunk) return null;
          return {
            id: chunk.id,
            knowledge_version_id: chunk.knowledge_version_id,
            chunk_source_field: chunk.chunk_source_field,
            chunk_index: chunk.chunk_index,
            label,
          };
        })
        .filter((option): option is DisambiguationOption => option !== null);

      return respondInstantly(disambiguationIntroReply(orgLanguage), "disambiguation", [], chatUsageStatus, disambiguationOptions);
    }

    return respondInstantly(insufficientKnowledgeReply(orgLanguage), "insufficient", [], chatUsageStatus);
  }

  // ADR-038 #5 — only the chunks identified as relevant by the re-ranker
  // are used for answer generation and recorded as message_sources.
  const relevantChunks = reRankResult.relevant_chunk_indices.map((i) => evidenceChunks[i]);

  return await streamAnswer(relevantChunks, credentials, orgLanguage, history);
  } catch (error) {
    logChatError(stage, error, { message_id: assistantMessage.id });
    // ADR-098 — the same bounded, ack-verified policy as the streaming marker,
    // so a preparation failure and a stream failure cannot be recorded two ways.
    await recordTurnFailure(() => persistCompletion(request, assistantMessage.id, {
      content: null, response_status: "sync_failed", sources: [],
    }), (failureStage, failure) => logChatError(failureStage, failure, { message_id: assistantMessage.id }));
    throw error;
  }
}
