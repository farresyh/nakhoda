const assert = require('node:assert/strict');
const { test } = require('node:test');
const { load } = require('./recording-loader.cjs');


test('a passed signal alone never silently changes the credential failure policy', async () => {
  const controller = new AbortController();
  const c = load('src/lib/ai/credentials.ts', {
    '@/lib/server/backendFetch': { backendFetch: async () => { throw new Error('synthetic outage'); } },
  });
  const original = console.error;
  console.error = () => {};
  try {
    assert.equal((await c.getLlmCredentials({}, controller.signal)).llm_mode, 'platform',
      'cancellation plumbing must not opt a caller into fail-closed billing by itself');
  } finally { console.error = original; }
});

test('explicit fail-closed still refuses to fall back', async () => {
  const controller = new AbortController();
  const c = load('src/lib/ai/credentials.ts', {
    '@/lib/server/backendFetch': { backendFetch: async () => { throw new Error('synthetic outage'); } },
  });
  await assert.rejects(() => c.getLlmCredentials({}, controller.signal, { failurePolicy: 'fail-closed' }));
});

test('401 and 403 reject even in platform-fallback mode so unauthenticated callers cannot bill platform keys', async () => {
  for (const status of [401, 403]) {
    const c = load('src/lib/ai/credentials.ts', {
      '@/lib/server/backendFetch': {
        backendFetch: async () => new Response(JSON.stringify({ message: 'denied' }), { status }),
      },
    });
    await assert.rejects(
      () => c.getLlmCredentials({}, undefined, { failurePolicy: 'platform-fallback' }),
      (err) => err instanceof c.LlmCredentialAuthError && err.status === status,
    );
  }
});

test('transient 5xx still falls back to platform credentials when platform-fallback is selected', async () => {
  const c = load('src/lib/ai/credentials.ts', {
    '@/lib/server/backendFetch': {
      backendFetch: async () => new Response('upstream error', { status: 503 }),
    },
  });
  const original = console.error;
  console.error = () => {};
  try {
    assert.equal((await c.getLlmCredentials({}, undefined, { failurePolicy: 'platform-fallback' })).llm_mode, 'platform');
  } finally {
    console.error = original;
  }
});

test('cancellation after an acknowledged complete sends no failure marker', async () => {
  const s = load('src/lib/chat/streaming.ts');
  let failCalls = 0;
  const abort = new AbortController();
  const parts = (async function* () {
    yield { type: 'text-delta', text: 'Synthetic answer' };
    yield { type: 'finish', finishReason: 'stop' };
  })();
  const response = s.createChatStreamResponse({
    parts, abort, signal: abort.signal,
    persist: async () => {}, fail: async () => { failCalls += 1; },
    log: () => {}, headers: {},
  });
  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let body = '';
  while (true) {
    const { value, done } = await reader.read();
    if (done) break;
    body += decoder.decode(value);
    if (body.includes('"type":"complete"')) { await reader.cancel(); break; }
  }
  assert.match(body, /"type":"complete"/);
  assert.equal(failCalls, 0, 'complete was already acknowledged durably');
});

test('a permanent rejection is not retried as if it were transient', async () => {
  const { retryWithJitter } = load('src/lib/chat/reliability.ts');
  let calls = 0;
  const started = Date.now();
  await assert.rejects(() => retryWithJitter(async () => { calls += 1; const e = new Error('conflict'); e.status = 409; throw e; }, { baseDelayMs: 5, shouldRetry: e => !(e.status >= 400 && e.status < 500) }));
  assert.equal(calls, 1);
  assert.ok(Date.now() - started < 1000, 'must not pay six backoff rounds for a permanent answer');
});

test('condenseRetrievalQuery and generateConversationTitle report usage without changing string return', async () => {
  const seen = [];
  const fakeUsage = { inputTokens: 12, outputTokens: 4, inputTokenDetails: { cacheReadTokens: 2 } };
  const fakeProvider = {
    '@/lib/ai/provider': { completionModel: () => 'fake-model' },
    '@/lib/chat/diagnostics': { logChatError: () => {} },
    ai: {
      generateText: async () => ({ text: 'Condensed standalone query', usage: fakeUsage }),
    },
  };
  const memory = load('src/lib/chat/memory.ts', fakeProvider);
  const title = load('src/lib/chat/titleGeneration.ts', fakeProvider);

  const condensed = await memory.condenseRetrievalQuery(
    [{ question: 'What is Hibah?', answer: 'A gift.' }],
    'How much?',
    undefined,
    undefined,
    (u) => seen.push(['condense', u]),
  );
  const titleText = await title.generateConversationTitle(
    'Tell me about Hibah',
    undefined,
    undefined,
    (u) => seen.push(['title', u]),
  );

  assert.equal(condensed, 'Condensed standalone query');
  assert.equal(titleText, 'Condensed standalone query');
  assert.deepEqual(seen, [['condense', fakeUsage], ['title', fakeUsage]]);
});

test('ingestionSuggestion reports sibling draft creation failure instead of silently ignoring it', async () => {
  const ing = load('src/lib/ai/ingestionSuggestion.ts', {
    '@/lib/ai/provider': { COMPLETION_MODEL_ID: 'deepseek-flash', completionModel: () => 'fake' },
    '@/lib/ai/credentials': { getLlmCredentials: async () => ({ llm_mode: 'platform', deepseek_api_key: null }) },
    '@/lib/ai/usageReporter': { recordAiSdkUsageSafe: async () => {} },
    '@/lib/server/backendFetch': {
      backendFetch: async (_req, path) => {
        if (path === '/api/leader/source-documents/1') {
          return Response.json({ source_document: { status: 'extracted', extracted_text: 'Body', knowledge_item: { id: 10 } } });
        }
        if (path === '/api/leader/knowledge-categories') return Response.json({ knowledge_categories: [] });
        if (path === '/api/leader/products') return Response.json({ products: [] });
        if (path === '/api/me') return Response.json({ user: { organization_id: 1 } });
        if (path === '/api/leader/knowledge-items/10') return Response.json({ knowledge_item: { id: 10 } });
        if (path === '/api/leader/knowledge-items') return new Response('validation error', { status: 422 });
        throw new Error(`unexpected path: ${path}`);
      },
    },
    ai: {
      generateObject: async () => ({
        object: {
          items: [
            { title: 'Topic A', content: 'A', category_name: null, product_name: null, language: 'ms', is_official_fact: false, tags: [], question_variations: null, customer_response_example: null },
            { title: 'Topic B', content: 'B', category_name: null, product_name: null, language: 'ms', is_official_fact: false, tags: [], question_variations: null, customer_response_example: null },
          ],
        },
        usage: { inputTokens: 10, outputTokens: 20, inputTokenDetails: {} },
      }),
    },
  });

  const original = console.error;
  console.error = () => {};
  try {
    await assert.rejects(
      () => ing.suggestAndEnrichDraft({ signal: undefined }, 1),
      (err) => err instanceof ing.IngestionSuggestionError && err.status === 502,
    );
  } finally {
    console.error = original;
  }
});
