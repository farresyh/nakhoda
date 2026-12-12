"use strict";
/**
 * A failure must not reach the agent as a finished answer.
 *
 * Three ways the chat route used to write success over a failure:
 *  1. a web-search answer whose provider response carried no message item was
 *     persisted with empty content and the status `web_search_answered`;
 *  2. a gatekeeper match with no stored `customer_response_example` was
 *     persisted as an empty `gatekeeper_match` bubble;
 *  3. the quota check and the history fetch failed open with no log line, so a
 *     broken internal secret looked exactly like a healthy deployment.
 *
 * These run the real route handler with synthetic I/O, in the same shape as
 * chat-preparation.test.cjs.
 */
const assert = require("node:assert/strict");
const { after, mock, test } = require("node:test");
const { createRequire } = require("node:module");
const req = createRequire(require("node:path").resolve(__dirname, "../package.json"));
const ai = req("ai");
const { MockLanguageModelV4, convertArrayToReadableStream } = req("ai/test");
const { load } = require("./recording-loader.cjs");

const blockedNetwork = () => { throw new Error("Network disabled in chat tests"); };
mock.method(globalThis, "fetch", blockedNetwork);
after(() => mock.restoreAll());

const usage = { inputTokens: { total: 1, noCache: 1, cacheRead: 0, cacheWrite: 0 }, outputTokens: { total: 1, text: 1, reasoning: 0 } };
const fact = {
  id: 1, knowledge_version_id: 11, chunk_source_field: "approved_content", chunk_index: 0,
  content: "Synthetic approved fact", is_official_fact: true, similarity_score: 0.95,
};
const verdict = { sufficient: true, relevant_chunk_indices: [0], chunk_labels: ["Synthetic"], reasoning: "Synthetic" };

function harness(options = {}) {
  const controller = new AbortController();
  const callbacks = [];
  const writes = [];
  const logs = [];
  const requests = [];
  const webCalls = [];
  let nextId = 0;

  const model = new MockLanguageModelV4({
    doGenerate: { content: [{ type: "text", text: JSON.stringify(verdict) }], finishReason: { unified: "stop", raw: "stop" }, usage, warnings: [] },
    doStream: {
      stream: convertArrayToReadableStream([
        { type: "text-start", id: "t" },
        { type: "text-delta", id: "t", delta: "Synthetic answer" },
        { type: "text-end", id: "t" },
        { type: "finish", finishReason: { unified: "stop", raw: "stop" }, usage },
      ]),
    },
  });

  const backendFetch = async (_request, path, init = {}) => {
    requests.push(path);
    if (options.backend) {
      const response = await options.backend(path, init);
      if (response) return response;
    }
    if (path === "/api/usage/check?pool=chat") return Response.json({ status: "ok" });
    if (path === "/api/system-settings") return Response.json({ enabled_languages: ["ms"], enable_web_search_fallback: true });
    if (path === "/api/conversations/1/messages") return Response.json({ message: { id: ++nextId }, chat_completion_version: 1 });
    if (path.includes("/messages/history?")) return Response.json({ pairs: [] });
    if (path === "/api/llm-credentials") return Response.json({ llm_mode: "platform" });
    if (path === "/api/retrieve") return Response.json(options.retrieval ?? { chunks: [fact], gatekeeper_match: false });
    if (/^\/api\/messages\/\d+$/.test(path)) {
      const data = JSON.parse(init.body);
      writes.push(data);
      return Response.json({ message: { id: Number(path.split("/").pop()), ...data }, chat_completion_version: 1 });
    }
    if (path.endsWith("/web-draft") || path.endsWith("/re-ranker-log") || path.endsWith("/sources")) return Response.json({});
    if (path === "/api/conversations/1") return Response.json({});
    throw new Error(`Unexpected synthetic backend path: ${path}`);
  };

  const overrides = {
    ai,
    "next/server": { after: (f) => callbacks.push(f), NextResponse: { json: (...args) => Response.json(...args) } },
    "@/lib/chat/diagnostics": { logChatError: (stage, error) => logs.push({ stage, error }) },
    "@/lib/ai/provider": { completionModel: () => model },
    "@/lib/ai/credentials": { getLlmCredentials: async () => ({}) },
    "@/lib/chat/gatekeeper": { runGatekeeper: () => ({ action: "pass" }) },
    "@/lib/chat/reRanker": { reRankChunks: async () => verdict },
    "@/lib/chat/reliability": { retryWithJitter: (f) => f() },
    "@/lib/chat/titleGeneration": { generateConversationTitle: async () => "Synthetic title" },
    "@/lib/llmUsage": { recordLlmUsage: async () => {} },
    "@/lib/server/backendFetch": { backendFetch },
    "@/lib/roleplay/language": { languageInstruction: () => "Synthetic language" },
    "@/lib/chat/fixedReplies": {
      disambiguationIntroReply: () => "Synthetic disambiguation intro",
      insufficientKnowledgeReply: () => "Synthetic insufficient knowledge reply",
      webSearchPrivacyReply: () => "Synthetic privacy reply: rephrase the question.",
    },
    // The real memory module runs (not stubbed): its fail-open logging is part
    // of what these tests pin.
    "@/lib/chat/webSearch": {
      sanitizeSearchQuery: async (q) => {
        webCalls.push(["sanitize", q]);
        return options.sanitizerUnavailable ? null : options.sanitizedQuery ?? q;
      },
      performOpenAiWebSearch: async (q) => {
        webCalls.push(["search", q]);
        return options.webSearchResult ?? { text: "Synthetic web answer", sanitizedQuery: q, citations: [] };
      },
    },
    ...options.overrides,
  };

  const completion = load("src/lib/chat/completion.ts", overrides);
  const route = load("src/app/llm/chat/route.ts", { ...overrides, "@/lib/chat/completion": completion });
  const request = {
    json: async () => ({ conversationId: 1, message: "Synthetic question", ...options.body }),
    headers: new Headers({ "X-Chat-Protocol": "1" }),
    signal: controller.signal,
  };

  return {
    callbacks, writes, logs, requests, webCalls,
    async run() {
      const response = await route.POST(request);
      const body = await response.text();
      await Promise.all(callbacks.map((f) => f()));
      return { response, body };
    },
  };
}

test("a web-search answer with no text is recorded as a failed turn, not an empty success", async () => {
  const h = harness({
    // The provider responded successfully but with no message item: exactly the
    // shape whose `contentObj?.text || ""` produced an empty answer.
    webSearchResult: { text: "", sanitizedQuery: "q", citations: [], usage: { promptTokens: 3, completionTokens: 0, totalTokens: 3 } },
    body: { webSearch: { originalMessageId: 2 } },
  });

  const { response, body } = await h.run();

  assert.equal(response.status, 502, "an empty web-search answer must not be served as an instant answer");
  assert.doesNotMatch(body, /"type":"instant"/);
  // The rejection is not caught inside handleChatMessage (its guards use `return
  // respondInstantly(...)`, so a rejected promise bypasses the enclosing catch):
  // the row stays in_progress and the five-minute SweepStuckMessages job owns
  // convergence to sync_failed. What must never happen is a terminal success row
  // with no text.
  assert.equal(
    h.writes.some((w) => w.response_status === "web_search_answered"),
    false,
    "an empty answer must never be persisted under a success status"
  );
  assert.equal(
    h.writes.some((w) => w.response_status === "answered"),
    false,
    "an empty answer must never be persisted as answered"
  );
});

test("a gatekeeper match with no stored example is recorded as a failed turn", async () => {
  const h = harness({
    retrieval: { chunks: [], gatekeeper_match: true, knowledge_version_id: 11, customer_response_example: "" },
  });

  const { response, body } = await h.run();

  assert.equal(response.status, 502);
  assert.doesNotMatch(body, /"type":"instant"/);
  assert.equal(h.writes.some((w) => w.response_status === "gatekeeper_match"), false);
});

test("a failing quota check still fails open, and now says so", async () => {
  const h = harness({
    backend: async (path) => (path === "/api/usage/check?pool=chat" ? new Response("{}", { status: 500 }) : null),
  });

  const { response } = await h.run();

  assert.equal(response.status, 200, "usage metering must never break a real turn");
  const quotaLog = h.logs.find((l) => l.stage === "quota");
  assert.ok(quotaLog, "a broken quota check must leave a log line");
  assert.match(String(quotaLog.error?.message ?? quotaLog.error), /usage check failed/);
  assert.equal(h.writes.at(-1)?.response_status, "answered", "the turn itself still completes");
});

test("a failing history fetch still fails open, and now says so", async () => {
  const h = harness({
    backend: async (path) => (path.includes("/messages/history?") ? new Response("{}", { status: 403 }) : null),
  });

  const { response } = await h.run();

  assert.equal(response.status, 200);
  const memoryLog = h.logs.find((l) => l.stage === "memory");
  assert.ok(memoryLog, "a broken history fetch must leave a log line");
  assert.match(String(memoryLog.error?.message ?? memoryLog.error), /403/);
});

const publicQuestion = "Cara membuat tuntutan hospital di Malaysia?";
const webSearch = { originalMessageId: 2 };

test("web search is blocked at the server when the organization disables it", async () => {
  const h = harness({
    body: { message: publicQuestion, webSearch },
    backend: (path) => path === "/api/system-settings"
      ? Response.json({ enable_web_search_fallback: false }) : null,
  });
  const { response } = await h.run();
  assert.equal(response.status, 403);
  assert.deepEqual(h.webCalls, []);
  assert.deepEqual(h.requests, ["/api/system-settings"]);
});

for (const invalid of [
  { label: "unavailable", make: () => new Response("", { status: 503 }) },
  { label: "missing", make: () => Response.json({ enabled_languages: ["ms"] }) },
  { label: "unauthenticated", make: () => new Response("", { status: 401 }) },
]) {
  test("web search avoids providers when settings are " + invalid.label, async () => {
    const h = harness({ body: { message: publicQuestion, webSearch }, backend: () => invalid.make() });
    const { response } = await h.run();
    assert.equal(response.status, invalid.label === "unauthenticated" ? 401 : 503);
    assert.deepEqual(h.webCalls, []);
    assert.deepEqual(h.requests, ["/api/system-settings"]);
  });
}

test("customer-specific web questions stop before writes or provider calls", async () => {
  const h = harness({ body: { message: "Semak nombor polisi DEMO-XY", webSearch } });
  const { response, body } = await h.run();
  assert.equal(response.status, 422);
  assert.match(body, /rephrase the question/);
  assert.deepEqual(h.webCalls, []);
  assert.deepEqual(h.requests, ["/api/system-settings"]);
});

test("empty or unavailable query preparation records an honest blocked response", async () => {
  const h = harness({ body: { message: publicQuestion, webSearch }, sanitizerUnavailable: true });
  const { response, body } = await h.run();
  assert.equal(response.status, 200);
  assert.equal(JSON.parse(body).message.response_status, "blocked");
  assert.match(body, /rephrase the question/);
  assert.deepEqual(h.webCalls, [["sanitize", publicQuestion]]);
  assert.equal(h.requests.some((path) => path.includes("history") || path.endsWith("/web-draft")), false);
});

test("allowed general web search sends only the prepared question and preserves citations", async () => {
  const prepared = "Proses tuntutan hospital Malaysia";
  const citations = [{ title: "Synthetic source", url: "https://example.invalid/claim" }];
  const h = harness({
    body: { message: publicQuestion, webSearch },
    sanitizedQuery: prepared,
    webSearchResult: { text: "Synthetic answer", sanitizedQuery: prepared, citations },
  });
  const { response, body } = await h.run();
  assert.equal(response.status, 200);
  assert.equal(JSON.parse(body).message.response_status, "web_search_answered");
  assert.deepEqual(JSON.parse(body).message.web_search_sources, citations);
  assert.deepEqual(h.webCalls, [["sanitize", publicQuestion], ["search", prepared]]);
  assert.equal(h.requests.some((path) => path.includes("history")), false);
  assert.equal(h.requests.some((path) => path.endsWith("/web-draft")), true);
});
