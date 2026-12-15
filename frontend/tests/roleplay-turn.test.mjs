import { test } from 'node:test';
import assert from 'node:assert/strict';
import { randomUUID } from 'node:crypto';
import loader from './recording-loader.cjs';

const { load } = loader;
global.fetch = async () => { throw new Error('Unstubbed HTTP is forbidden'); };

const routes = ['v1/route.ts', 'route.ts'];
const message = 'What would you say to the customer?';
const sessionId = 7;
const lease = '00000000-aaaa-4abc-bdef-000000000000';
const session = { id: sessionId, mode: 'on_the_spot', status: 'active', messages: [], product_id: null };
const pair = {
  state: 'completed',
  agent_message: { id: 1, role: 'agent', roleplay_session_id: sessionId, content: message },
  customer_message: { id: 2, role: 'coach', roleplay_session_id: sessionId, content: 'First generated reply.' },
};

function harness(options = {}) {
  let generated = 0;
  let chargedEvents = 0;
  let savedDraft;
  let completed = false;
  let attempts = 0;
  let released = 0;
  let lastClaim;
  const scheduled = [];
  const real = {
    'next/server': {
      after: callback => scheduled.push(callback),
      NextResponse: { json: (body, init) => Response.json(body, init) },
    },
    '@/lib/chat/reliability': {
      retryWithJitter: async (fn, policy) => {
        for (let attempt = 1; ; attempt++) {
          try { return await fn(); } catch (error) {
            if (attempt >= policy.attempts || !policy.shouldRetry(error)) throw error;
          }
        }
      },
    },
    '@/lib/server/backendFetch': { backendFetch: async (_request, path, init) => {
      if (path.endsWith('/claim')) {
        lastClaim = { turnId: path.split('/').at(-2), method: init.method, body: JSON.parse(init.body) };
        if (options.oldBackend) return new Response('Not found', { status: 404 });
        if (options.blocked) return Response.json({ message: 'Still waiting.' }, { status: 409 });
        const claim = completed ? pair : savedDraft ? { state: 'ready' } : { state: 'generate', lease_token: lease, roleplay_session: session };
        return Response.json(claim);
      }
      if (path.endsWith('/release')) {
        released++;
        assert.deepEqual(JSON.parse(init.body), { lease_token: lease });
        return new Response(null, { status: 204 });
      }
      assert.equal(init.method, 'PUT');
      attempts++;
      if (completed) return Response.json(pair);
      const data = JSON.parse(init.body);
      if (data.reply) savedDraft = data.reply;
      assert.equal(savedDraft, pair.customer_message.content);
      if (attempts <= (options.failedPublications || 0)) {
        return new Response(null, { status: 503 });
      }
      completed = true;
      if (options.dropAcknowledgement && attempts === 1) {
        throw new Error('Synthetic transport lost after successful commit');
      }
      return Response.json(pair);
    } },
  };
  const { RoleplayTurnError } = load('src/lib/roleplay/completion.ts', {
    ...real,
    ai: {},
    '@/lib/ai/provider': {},
    '@/lib/ai/credentials': {},
    '@/lib/llmUsage': {},
  });
  const modules = {
    ...real,
    '@/lib/ai/routeError': { llmAuthErrorResponse: () => null, createRouteAbortSignal: signal => signal },
    '@/lib/roleplay/completion': {
      RoleplayTurnError,
      generateRoleplayReply: async (_request, _session, _message, signal) => {
        generated++;
        if (options.brokenModel) throw new RoleplayTurnError('Fake provider did not respond.', 502);
        if (options.abortOnGenerate) {
          options.abortOnGenerate.abort();
          signal.throwIfAborted();
        }
        return { text: 'First generated reply.', usage: {} };
      },
      logRoleplayUsage: async () => { chargedEvents++; },
    },
  };

  return {
    get generated() { return generated; },
    get chargedEvents() { return chargedEvents; },
    get attempts() { return attempts; },
    get released() { return released; },
    get lastClaim() { return lastClaim; },
    call: async (body, { oldBundle = false, requestSignal = new AbortController().signal } = {}) => {
      const route = load('src/app/llm/roleplay-turn/' + routes[Number(oldBundle)], modules);
      const response = await route.POST({ json: async () => body, signal: requestSignal });
      while (scheduled.length) await scheduled.shift()();
      return { status: response.status, data: await response.json() };
    },
  };
}

test('a retry resumes the staged result after every first-call publication attempt fails', async () => {
  const h = harness({ failedPublications: 3 });
  const body = { sessionId, message, turnId: randomUUID() };
  assert.equal((await h.call(body)).status, 503);
  assert.equal(h.generated, 1);
  assert.equal(h.chargedEvents, 1);
  assert.equal(h.released, 0);
  const result = await h.call(body);
  assert.equal(result.status, 200);
  assert.equal(result.data.customer_message.id, 2);
  assert.equal(h.generated, 1);
  assert.equal(h.chargedEvents, 1);
  assert.equal(h.attempts, 4);
});

test('a lost commit acknowledgement may resend persistence but never the model call', async () => {
  const h = harness({ dropAcknowledgement: true });
  const body = { sessionId, message, turnId: randomUUID() };
  assert.equal((await h.call(body)).status, 200);
  assert.equal((await h.call(body)).data.agent_message.id, 1);
  assert.equal(h.attempts, 2);
  assert.equal(h.generated, 1);
  assert.equal(h.chargedEvents, 1);
});

test('versioned clients never generate or write against an older Laravel API', async () => {
  const h = harness({ oldBackend: true });
  assert.equal((await h.call({ sessionId, message, turnId: randomUUID() })).status, 503);
  assert.equal(h.generated, 0);
  assert.equal(h.attempts, 0);
});

test('a loaded legacy bundle can send a paired turn without its own identity', async () => {
  const h = harness();
  assert.equal((await h.call({ sessionId, message }, { oldBundle: true })).status, 200);
  assert.match(h.lastClaim.turnId, /^[a-f0-9-]{36}$/);
  assert.equal(h.generated, 1);
});

test('the v1 route requires the browser identity before taking a lease', async () => {
  for (const input of [{}, { turnId: 'not-an-id' }]) {
    const h = harness();
    assert.equal((await h.call({ sessionId, message, ...input })).status, 422);
    assert.equal(h.lastClaim, undefined);
    assert.equal(h.generated, 0);
  }
});

test('a live reservation is not a second paid generation', async () => {
  const h = harness({ blocked: true });
  assert.equal((await h.call({ sessionId, message, turnId: randomUUID() })).status, 409);
  assert.equal(h.generated, 0);
});

test('provider failure releases only the matching lease and never publishes a partial pair', async () => {
  const h = harness({ brokenModel: true });
  assert.equal((await h.call({ sessionId, message, turnId: randomUUID() })).status, 502);
  assert.equal(h.released, 1);
  assert.equal(h.attempts, 0);
});

test('a dropped client before the model is complete does not publish a partial turn', async () => {
  const controller = new AbortController();
  const h = harness({ abortOnGenerate: controller });
  assert.equal((await h.call({ sessionId, message, turnId: randomUUID() }, { requestSignal: controller.signal })).status, 502);
  assert.equal(h.released, 1);
  assert.equal(h.attempts, 0);
});

test('the browser reuses a pending identity only for the same intent and reconciles a restored pair by id', () => {
  const { roleplaySendIdentity, reconcileRoleplayMessages } = load('src/lib/roleplay/turnIdentity.ts');
  const pending = { id: 'previous-id', message };
  const newId = () => 'new-id';
  assert.equal(roleplaySendIdentity(pending, message, newId), pending);
  assert.equal(roleplaySendIdentity(pending, 'Different message.', newId).id, 'new-id');
  assert.equal(roleplaySendIdentity(null, message, newId).id, 'new-id');
  assert.deepEqual(reconcileRoleplayMessages([pair.agent_message], [pair.agent_message, pair.customer_message]),
    [pair.agent_message, pair.customer_message]);
});

test('Roleplay requests canonical evidence even on an exact script wording', async () => {
  const approved = 'Synthetic canonical fact';
  const example = 'Synthetic example is not a fact';
  let system;
  const { generateRoleplayReply } = load('src/lib/roleplay/completion.ts', {
    'ai': { generateText: async (params) => { system = params.system; return { text: 'Synthetic reply' }; } },
    '@/lib/ai/provider': { roleplayCompletionModel: () => ({}) },
    '@/lib/ai/credentials': { getLlmCredentials: async () => ({ openai: 'synthetic-only' }) },
    '@/lib/llmUsage': {},
    '@/lib/server/backendFetch': {
      backendFetch: async (_req, path, init) => {
        if (path === '/api/system-settings') return Response.json({ enabled_languages: ['ms'] });
        assert.equal(path, '/api/retrieve');
        assert.deepEqual(JSON.parse(init.body), { query: message, allow_instant_faq: false, scope: 'all' });
        return Response.json({ chunks: [
          { chunk_source_field: 'customer_response_example', content: example },
          { chunk_source_field: 'approved_content', content: approved },
        ] });
      },
    },
  });

  await generateRoleplayReply({}, session, message, new AbortController().signal);
  assert.ok(system.includes(approved));
  assert.ok(!system.includes(example));
});
