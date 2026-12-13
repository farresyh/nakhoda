const assert = require('node:assert/strict');
const { after, mock, test } = require('node:test');
const net = require('node:net');
const ai = require('ai');
const { MockLanguageModelV4, convertArrayToReadableStream } = require('ai/test');
const { load } = require('./recording-loader.cjs');

// The real route, preparation modules, re-ranker and SDK run with synthetic I/O.
const blockedNetwork = () => { throw new Error('Network disabled in preparation tests'); };
mock.method(globalThis, 'fetch', blockedNetwork);
mock.method(net.Socket.prototype, 'connect', blockedNetwork);
after(() => mock.restoreAll());
const usage = { inputTokens: { total: 1, noCache: 1, cacheRead: 0, cacheWrite: 0 }, outputTokens: { total: 1, text: 1, reasoning: 0 } };
const fact = { id: 1, knowledge_version_id: 11, chunk_source_field: 'approved_content', chunk_index: 0, content: 'Synthetic approved fact', is_official_fact: true, similarity_score: 0.95 };
const verdict = { decision: "answer", relevant_chunk_indices: [0], chunk_labels: ['Synthetic'], reasoning: 'Synthetic' };

function harness(options = {}) {
  const controller = new AbortController();
  const budgets = [];
  const callbacks = [], writes = [], requests = [], modelKeys = [];
  const model = new MockLanguageModelV4({
    doGenerate: { content: [{ type: 'text', text: options.body?.webSearch ? 'General takaful claim process' : JSON.stringify(verdict) }], finishReason: { unified: 'stop', raw: 'stop' }, usage, warnings: [] },
    doStream: { stream: convertArrayToReadableStream([
      { type: 'text-start', id: 't' }, { type: 'text-delta', id: 't', delta: 'Synthetic answer' }, { type: 'text-end', id: 't' },
      { type: 'finish', finishReason: { unified: 'stop', raw: 'stop' }, usage },
    ]) },
  });
  let nextId = 0;
  const backendFetch = async (request, path, init = {}) => {
    requests.push({ path, signal: init.signal });
    if (options.backend) {
      const response = await options.backend(path, init, controller);
      if (response) return response;
    }
    if (path === '/api/conversations') return Response.json({ conversation: { id: 1 } });
    if (path === '/api/conversations/1/messages') return Response.json({ message: { id: ++nextId }, chat_completion_version: 1 });
    if (path === '/api/usage/check?pool=chat') return Response.json({ status: 'ok' });
    if (path === '/api/llm-credentials') return Response.json({ llm_mode: 'byok', deepseek_api_key: 'synthetic-byok', openai_api_key: 'synthetic-openai' });
    if (path === '/api/system-settings') return Response.json({ enabled_languages: ['ms'], enable_web_search_fallback: true });
    if (path.includes('/messages/history?')) return Response.json({ pairs: options.history ?? [] });
    if (path === '/api/retrieve') {
      if (options.abortAtRetrieval) controller.abort();
      return Response.json({ chunks: [fact], gatekeeper_match: false });
    }
    if (path === '/api/messages/2') {
      const data = JSON.parse(init.body);
      writes.push({ data, signal: init.signal });
      return Response.json({ message: { id: 2, ...data }, chat_completion_version: 1 });
    }
    if (path === '/api/conversations/1' || path.endsWith('/re-ranker-log') || path.endsWith('/sources')) return Response.json({});
    throw new Error(`Unexpected synthetic backend path: ${path}`);
  };
  const budgetModule = load('src/lib/chat/requestBudget.ts');
  const overrides = {
    ai,
    'next/server': { after: f => callbacks.push(f), NextResponse: { json: (...args) => Response.json(...args) } },
    '@/lib/chat/diagnostics': { logChatError: () => {} },
    '@/lib/ai/provider': { completionModel: key => { modelKeys.push(key); return model; } },
    '@/lib/server/backendFetch': { backendFetch },
    '@/lib/chat/gatekeeper': { runGatekeeper: () => ({ action: 'pass' }) },
    '@/lib/llmUsage': { recordLlmUsage: async () => {} },
    '@/lib/chat/requestBudget': {
      ...budgetModule,
      createChatRequestBudget: signal => {
        const budget = budgetModule.createChatRequestBudget(signal, options.deadlineMs ?? 240_000);
        budgets.push(budget);
        return budget;
      },
    },
    ...options.overrides,
  };
  const completion = load('src/lib/chat/completion.ts', overrides);
  const route = load('src/app/llm/chat/route.ts', { ...overrides, '@/lib/chat/completion': completion });
  const request = {
    json: options.json ?? (async () => ({ conversationId: options.newConversation ? null : 1, message: 'Synthetic question', ...options.body })),
    headers: new Headers({ 'X-Chat-Protocol': '1' }), signal: controller.signal,
  };
  return {
    controller, callbacks, writes, requests, model, modelKeys, completion, request, budgets,
    async run() {
      const response = await route.POST(request);
      const body = await response.text();
      await Promise.all(callbacks.map(f => f()));
      return { response, body };
    },
  };
}

test('abort between retrieval and real SDK re-ranker starts zero provider work', async () => {
  const h = harness({ abortAtRetrieval: true });
  const result = await h.run();
  assert.equal(h.model.doGenerateCalls.length, 0, 'cancelled preparation must never enter actual SDK re-ranker provider');
  assert.equal(h.model.doStreamCalls.length, 0);
  assert.equal(result.response.status, 502);
  assert.equal(h.writes.at(-1)?.data.response_status, 'sync_failed');
  assert.equal(h.writes.at(-1)?.signal.aborted, false, 'failure-save has its own live timeout');
  assert.equal(h.writes.some(w => w.data.response_status === 'answered'), false);
});

async function bounded(promise, ms = 1_000) {
  let timer;
  try {
    return await Promise.race([promise, new Promise((_, reject) => {
      timer = setTimeout(() => reject(new Error('Preparation outlived its request budget')), ms);
    })]);
  } finally { clearTimeout(timer); }
}

test('request deadline bounds a stalled credential response body before any provider work', async () => {
  const h = harness({ deadlineMs: 30, backend: async path => {
    if (path === '/api/llm-credentials') return { ok: true, json: () => new Promise(() => {}) };
  } });
  const result = await bounded(h.run());
  assert.equal(result.response.status, 502);
  assert.equal(h.model.doGenerateCalls.length, 0);
  assert.equal(h.model.doStreamCalls.length, 0);
  assert.equal(h.writes.at(-1)?.data.response_status, 'sync_failed');
  assert.equal(h.writes.at(-1)?.signal.aborted, false);
  assert.equal(h.requests.find(r => r.path === '/api/llm-credentials').signal, h.budgets[0].signal);
});

test('request budget starts before a stalled incoming JSON body, with no writes or provider calls', async () => {
  const h = harness({ deadlineMs: 30, json: () => new Promise(() => {}) });
  const result = await bounded(h.run());
  assert.equal(result.response.status, 502);
  assert.equal(h.requests.length, 0);
  assert.equal(h.model.doGenerateCalls.length, 0);
  assert.equal(h.model.doStreamCalls.length, 0);
  assert.equal(h.budgets.length, 1);
});

test('one original budget reaches write-ahead, credential, history, retrieval, condensation, re-ranker, stream and deferred title', async () => {
  const h = harness({ newConversation: true, history: [{ question: 'Synthetic prior question', answer: 'Synthetic prior answer' }] });
  const result = await h.run();
  assert.match(result.body, /"type":"complete"/);
  assert.equal(h.budgets.length, 1, 'handle entry must reuse the route budget');
  const signal = h.budgets[0].signal;
  const prep = h.requests.filter(r => r.path !== '/api/messages/2' && !r.path.endsWith('/re-ranker-log'));
  for (const request of prep) assert.equal(request.signal, signal, request.path + ' must keep the original budget');
  assert.equal(h.model.doGenerateCalls.length, 3, 'actual condensation, re-ranker and title');
  assert.equal(h.model.doStreamCalls.length, 1);
  for (const call of [...h.model.doGenerateCalls, ...h.model.doStreamCalls]) {
    assert.ok(call.abortSignal, 'each actual SDK paid stage must receive cancellation');
    assert.equal(call.abortSignal.aborted, false);
  }
  h.budgets[0].abort.abort();
  for (const call of [...h.model.doGenerateCalls, ...h.model.doStreamCalls]) assert.equal(call.abortSignal.aborted, true);
});

test('selected-chunk preparation body remains within the same request budget', async () => {
  const h = harness({ deadlineMs: 30, body: { selectedChunk: { id: 1 } }, backend: async path => {
    if (path === '/api/knowledge-chunks/1') return { ok: true, json: () => new Promise(() => {}) };
  } });
  const result = await bounded(h.run());
  assert.equal(result.response.status, 502);
  assert.equal(h.model.doStreamCalls.length, 0);
  assert.equal(h.writes.at(-1)?.data.response_status, 'sync_failed');
  assert.equal(h.requests.find(r => r.path === '/api/knowledge-chunks/1').signal, h.budgets[0].signal);
});

test('cancelled web-search turn starts zero OpenAI web-search work', async () => {
  const h = harness({ body: { webSearch: { originalMessageId: 5 } }, backend: async (path, init, controller) => {
    if (path === '/api/llm-credentials') { controller.abort(); return Response.json({}); }
  } });
  const result = await h.run();
  assert.equal(h.model.doGenerateCalls.length, 0, 'no sanitize provider call after cancellation');
  assert.equal(result.response.status, 502);
  assert.equal(h.writes.at(-1)?.data.response_status, 'sync_failed');
});

test('request deadline bounds a stalled OpenAI web-search response', async () => {
  const h = harness({ deadlineMs: 30, body: { webSearch: { originalMessageId: 5 } } });
  const previous = globalThis.fetch;
  const searched = [];
  globalThis.fetch = async (url, init) => {
    searched.push({ url, signal: init?.signal });
    return { ok: true, status: 200, json: () => new Promise(() => {}), text: async () => '' };
  };
  try {
    const result = await bounded(h.run());
    assert.equal(searched.length, 1);
    assert.equal(searched[0].signal, h.budgets[0].signal);
    assert.equal(result.response.status, 502);
    assert.equal(h.writes.at(-1)?.data.response_status, 'sync_failed');
  } finally { globalThis.fetch = previous; }
});
