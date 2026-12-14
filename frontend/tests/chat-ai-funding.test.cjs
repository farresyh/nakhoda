const assert = require('node:assert/strict');
const { test } = require('node:test');
const { load } = require('./recording-loader.cjs');

// The test loader transpiles each import independently. Share the real error
// class so this fixture behaves like the single module instance in production.
function fixture(read, more = {}) {
  const access = load('src/lib/ai/accessError.ts');
  const calls = [];
  const overrides = {
    '@/lib/ai/accessError': access,
    '@/lib/server/backendFetch': { backendFetch: async (_req, path, init) => {
      calls.push({ path, ...init });
      return read(path, init);
    } },
    ...more,
  };
  return { overrides, calls, read: load('src/lib/ai/credentials.ts', overrides).getLlmCredentials };
}

test('only explicit platform funding can select SDK defaults; BYOK returns only requested provider keys', async () => {
  let payload = { llm_mode: 'platform', deepseek_api_key: null, openai_api_key: null };
  const f = fixture(() => Response.json(payload));
  assert.deepEqual(await f.read({}, 'member', ['openai', 'deepseek']), { deepseek: undefined, openai: undefined });
  payload = { llm_mode: 'byok', deepseek_api_key: ' fixture-deepseek ', openai_api_key: null };
  assert.deepEqual(await f.read({}, 'member', ['deepseek']), { deepseek: 'fixture-deepseek' });
  await assert.rejects(f.read({}, 'member', ['deepseek', 'openai']), error => error.status === 503);
  payload.openai_api_key = 'fixture-openai';
  assert.deepEqual(await f.read({}, 'member', ['openai']), { openai: 'fixture-openai' });
  assert.ok(f.calls.every(c => c.path === '/api/llm-credentials' && c.cache === 'no-store'));
  assert.equal(f.calls.length, 4, 'no last-known-good grant is reused');
});

test('authorization refusal, indeterminate upstream, and malformed funding stop before a key can be selected', async () => {
  const cases = [
    [() => new Response(null, { status: 401 }), 401],
    [() => new Response(null, { status: 403 }), 403],
    [() => new Response(null, { status: 503 }), 503],
    [() => new Response(null, { status: 404 }), 503],
    [() => { throw new Error('private upstream text'); }, 503],
    [() => new Response('not JSON'), 503],
    ...[null, [], {}, { llm_mode: 'other', openai_api_key: null }, { llm_mode: 'platform' },
      { llm_mode: 'platform', openai_api_key: 'fixture-unexpected' }, { llm_mode: 'byok', openai_api_key: '  ' },
      { llm_mode: 'byok', openai_api_key: 24 }].map(payload => [() => Response.json(payload), 503]),
  ];
  for (const [lookup, status] of cases) {
    const f = fixture(lookup);
    await assert.rejects(f.read({}, 'member', ['openai']), error => error.status === status && !error.message.includes('upstream text'));
    assert.equal(f.calls.length, 1);
  }
});

test('a cancelled funding read does not retry or change the payer', async () => {
  const ctrl = new AbortController();
  const f = fixture(() => { ctrl.abort(); return Response.json({ llm_mode: 'platform', openai_api_key: null }); });
  await assert.rejects(f.read({}, 'member', ['openai'], ctrl.signal), error => error === ctrl.signal.reason);
  assert.equal(f.calls.length, 1);
  assert.equal(f.calls[0].signal.aborted, true);
});

test('follow-up entry point runs fake provider only after a verified decision and can recover on a later request', async () => {
  let read = () => new Response(null, { status: 503 });
  const paid = [];
  const f = fixture(() => read(), {
    'next/server': { NextResponse: { json: (...args) => Response.json(...args) } },
    '@/lib/chat/completion': { getOrgLanguage: async () => 'ms' },
    '@/lib/chat/followUps': { generateFollowUps: async (_q, _a, key) => {
      paid.push(key);
      return { suggestions: ['Fictional follow-up'], usage: { inputTokenDetails: {} } };
    } },
    '@/lib/llmUsage': { recordLlmUsage: async () => {} },
  });
  const route = load('src/app/llm/chat/follow-ups/route.ts', f.overrides);
  const request = { json: async () => ({ question: 'Fictional question', answer: 'Fixture answer' }) };
  for (const status of [503, 401, 403]) {
    read = () => new Response(null, { status });
    const r = await route.POST(request);
    assert.equal(r.status, status);
    if (status === 503) assert.match((await r.json()).message, /try again/i);
    assert.deepEqual(paid, []);
  }
  read = () => Response.json({ llm_mode: 'byok', deepseek_api_key: 'fictional-key' });
  assert.equal((await route.POST(request)).status, 200);
  read = () => Response.json({ llm_mode: 'platform', deepseek_api_key: null });
  assert.equal((await route.POST(request)).status, 200);
  assert.deepEqual(paid, ['fictional-key', undefined]);
});

test('optional readiness preflight distinguishes a transient failure from a real sign-in/access rejection', async () => {
  let status = 200;
  let payload = { user: { must_change_password: false } };
  const f = fixture(() => Response.json(payload, { status }));
  const { requireReadySession } = load('src/lib/ai/requireReadySession.ts', f.overrides);
  assert.equal(await requireReadySession({}), null);
  for (status of [401, 403, 503]) {
    assert.equal((await requireReadySession({})).status, status);
  }
  status = 200;
  for (payload of [{ user: null }, {}, { user: {} }, []]) {
    assert.equal((await requireReadySession({})).status, 503);
  }
});

test('leader draft regeneration uses leader funding; a legacy backend never triggers a member fallback', async () => {
  let status = 404;
  const generated = [];
  const f = fixture(() => status === 200
    ? Response.json({ llm_mode: 'byok', deepseek_api_key: 'fictional-leader-key' })
    : new Response(null, { status }), {
      'next/server': { NextResponse: { json: (...args) => Response.json(...args) } },
      '@/lib/ai/provider': { completionModel: key => key, COMPLETION_MODEL_ID: 'synthetic' },
      '@/lib/llmUsage': { recordLlmUsage: async () => {} },
      ai: { generateText: async ({model}) => { generated.push(model); return { text: 'Fictional', usage: { inputTokenDetails: {} } }; } },
    });
  const route = load('src/app/llm/knowledge-builder-regenerate/route.ts', f.overrides);
  const req = { json: async () => ({ field: 'title', currentDraft: { title: 'Fictional draft' } }) };
  assert.equal((await route.POST(req)).status, 503);
  status = 403;
  assert.equal((await route.POST(req)).status, 403);
  assert.deepEqual(generated, []);
  status = 200;
  assert.equal((await route.POST(req)).status, 200);
  assert.deepEqual(generated, ['fictional-leader-key']);
  assert.ok(f.calls.every(c => c.path === '/api/leader/llm-credentials'));
  assert.equal(f.calls.length, 3);
});

test('short voice transcription uses its own funded provider; an incomplete BYOK decision cannot send the clip', async t => {
  let status = 503, key = null;
  const sent = [];
  t.mock.method(globalThis, 'fetch', async (_url, init) => {
    sent.push(init.headers.Authorization);
    return Response.json({ text: 'Fictional transcript' });
  });
  const f = fixture(path => {
    if (path === '/api/system-settings') return Response.json({ enabled_languages: ['ms'] });
    assert.equal(path, '/api/llm-credentials');
    if (status !== 200) return new Response(null, { status });
    return Response.json({ llm_mode: 'byok', deepseek_api_key: 'unused', openai_api_key: key });
  }, {
    'next/server': { NextResponse: { json: (...args) => Response.json(...args) } },
    '@/lib/llmUsage': { recordLlmUsage: async () => {} },
  });
  const route = load('src/app/llm/transcribe/route.ts', f.overrides);
  const form = new FormData();
  form.set('audio', new File(['fixture'], 'voice.webm', { type: 'audio/webm' }));
  const req = { formData: async () => form };
  assert.equal((await route.POST(req)).status, 503);
  status = 200;
  assert.equal((await route.POST(req)).status, 503);
  assert.deepEqual(sent, []);
  key = 'synthetic-voice';
  const result = await route.POST(req);
  assert.equal(result.status, 200);
  assert.deepEqual(await result.json(), { text: 'Fictional transcript' });
  assert.deepEqual(sent, ['Bearer synthetic-voice']);
});
