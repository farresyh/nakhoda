const { test } = require('node:test');
const assert = require('node:assert/strict');
const { load } = require('./recording-loader.cjs');
const token = '9c3e268e-3fb2-4db2-8f07-9f8b33161ed7';
const attempt = { attempt_token: token, expected_version: 2 };
const recording = { id: 4, status: 'analyzing', transcript: 'Synthetic transcript', analysis_version: 3 };
const stage1 = { structured_transcript: '[Ejen] Synthetic', client_profile: { background: 'synthetic', main_needs: 'synthetic', budget_context: 'synthetic', outcome_status: 'synthetic' } };
const stage2 = { overall_score: 70, pillar_scores: { discovery: 70, presentation: 70, objection_handling: 70, closing: 70 }, executive_summary: 'Synthetic coaching', analysis_moments: [] };
function json(body, status = 200) { return Response.json(body, { status }); }
test('old backend capability is rejected before posting a claim or generating', async () => {
  const { runAnalysisAttempt } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  const calls = [];
  let generations = 0;
  await assert.rejects(runAnalysisAttempt(4, attempt, {
    backend: async (path, init) => {
      calls.push({ path, ...init });
      if (init.method === 'GET') return json({ recording_analysis: { id: 4, status: 'ready_for_review', transcript: 'Legacy' } });
      if (path.endsWith('/start-analysis')) return json({ recording_analysis: recording, attempt_token: token, analysis_version: 3 });
      return json({ recording_analysis: { ...recording, status: 'completed' } });
    },
    generate: async () => { generations++; return { analysis_summary: 'Synthetic', analysis_moments: [], transcript: 'Synthetic' }; },
  }), error => error.status === 409);
  assert.equal(generations, 0);
  assert.equal(calls.filter(call => call.method === 'POST').length, 0);
});

function harness(options = {}) {
  const calls = { backend: [], credentials: 0, model: 0, generate: [] };
  const resolver = load('src/lib/ai/credentials.ts', {
    '@/lib/server/backendFetch': { backendFetch: async () => json(options.credentials ?? { llm_mode: 'platform', openai_api_key: null }) },
  });
  const api = load('src/lib/roleplay/recordingAnalysis.ts', {
    '@/lib/server/backendFetch': { backendFetch: async (_request, path, init = {}) => {
      const call = { path, ...init, payload: init.body ? JSON.parse(init.body) : undefined };
      calls.backend.push(call);
      if (path === '/api/recording-analyses/4' && init.method === 'GET' && !calls.backend.some(c => c.path.endsWith('/start-analysis'))) {
        return json({ recording_analysis: { ...recording, status: 'ready_for_review', analysis_version: attempt.expected_version } });
      }
      if (options.backend) return options.backend(call, calls);
      if (path.endsWith('/start-analysis')) return json(options.ack ?? { recording_analysis: recording, attempt_token: token, analysis_version: 3 });
      if (path.endsWith('/analysis')) return json({ recording_analysis: { ...recording, status: call.payload?.analysis_error ? 'ready_for_review' : 'completed' } });
      if (path === '/api/system-settings') return json({ enabled_languages: ['ms'] });
      throw new Error('Unexpected fake path');
    } },
    '@/lib/ai/credentials': { getLlmCredentials: async (request, audience, providers, signal) => { calls.credentials++; calls.credentialsSignal = signal; if (options.prepareError) throw options.prepareError; if (options.prepare) return options.prepare(signal); return resolver.getLlmCredentials(request, audience, providers, signal); } },
    '@/lib/ai/provider': { roleplayCompletionModel: () => { calls.model++; if (options.modelError) throw options.modelError; return 'unchanged-gpt-4o-fixture'; } },
    ai: { generateObject: async (input) => { calls.generate.push(input); if (options.generateError && (!options.errorStage || options.errorStage === calls.generate.length)) throw options.generateError; return { object: calls.generate.length === 1 ? stage1 : stage2 }; } },
  });
  return { api, calls, run: () => api.generateRecordingAnalysis(new Request('http://localhost/llm/recording-analysis'), 4, attempt) };
}

test('route rejects missing/malformed attempt identity before claim or generation', async () => {
  const calls = [];
  const route = load('src/app/llm/recording-analysis/route.ts', {
    '@/lib/roleplay/recordingAnalysis': {
      generateRecordingAnalysis: async (...args) => { calls.push(args); return {}; },
      RecordingAnalysisError: class extends Error {},
    },
  });
  for (const body of [
    { recordingAnalysisId: 4 },
    { recordingAnalysisId: 4, attempt_token: 'not-a-uuid', expected_version: 0 },
    { recordingAnalysisId: 4, attempt_token: token, expected_version: -1 },
    { recordingAnalysisId: 4, attempt_token: token, expected_version: 0.5 },
    { recordingAnalysisId: 4, attempt_token: token, expected_version: '0' },
    { recordingAnalysisId: 0, attempt_token: token, expected_version: 0 },
  ]) {
    const response = await route.POST(new Request('http://localhost/llm/recording-analysis', { method: 'POST', body: JSON.stringify(body) }));
    assert.equal(response.status, 422);
  }
  assert.equal(calls.length, 0);
});

test('only an acknowledged winning token/version may prepare or generate', async () => {
  for (const ack of [
    { recording_analysis: recording },
    { recording_analysis: recording, attempt_token: 'other', analysis_version: 3 },
    { recording_analysis: recording, attempt_token: token, analysis_version: 2 },
    { recording_analysis: { ...recording, analysis_version: 2 }, attempt_token: token, analysis_version: 3 },
  ]) {
    const h = harness({ ack });
    await assert.rejects(h.run(), /acknowledge|claim/i);
    assert.deepEqual(h.calls.backend.find(c => c.path.endsWith('/start-analysis')).payload, attempt);
    assert.equal(h.calls.backend.length, 2, 'preflight plus failed claim must not report failure');
    assert.equal(h.calls.credentials, 0);
    assert.equal(h.calls.generate.length, 0);
  }
});

test('winning claim saves unchanged attempt identity with generated output', async () => {
  const h = harness();
  const result = await h.run();
  assert.equal(result.recording_analysis.status, 'completed');
  assert.deepEqual(h.calls.backend.find(c => c.path.endsWith('/start-analysis')).payload, attempt);
  const saved = h.calls.backend.find(c => c.path.endsWith('/analysis')).payload;
  assert.equal(saved.attempt_token, token);
  assert.equal(saved.analysis_version, 3);
  assert.equal(saved.transcript, stage1.structured_transcript);
  assert.deepEqual(saved.analysis_moments, stage2.analysis_moments);
  assert.equal(h.calls.generate.length, 2);
});

test('route forwards exact supplied identity to recording orchestration', async () => {
  let forwarded;
  const route = load('src/app/llm/recording-analysis/route.ts', {
    '@/lib/roleplay/recordingAnalysis': {
      generateRecordingAnalysis: async (_request, id, identity) => { forwarded = { id, identity }; return {}; },
      RecordingAnalysisError: class extends Error {},
    },
  });
  const response = await route.POST(new Request('http://localhost/llm/recording-analysis', { method: 'POST', body: JSON.stringify({ recordingAnalysisId: 4, ...attempt }) }));
  assert.equal(response.status, 200);
  assert.deepEqual(forwarded, { id: 4, identity: attempt });
});

test('missing BYOK recording key fails before model selection instead of silently billing platform', async (t) => {
  t.mock.method(console, 'error', () => {});
  const h = harness({ credentials: { llm_mode: 'byok', openai_api_key: null } });
  await assert.rejects(h.run(), error => error.status === 502);
  assert.equal(h.calls.model, 0);
  assert.equal(h.calls.generate.length, 0);
  assert.equal(h.calls.backend.filter(c => c.payload?.analysis_error).length, 1);
});

test('every post-claim preparation/generation failure reports generic fenced failure', async (t) => {
  const logged = [];
  t.mock.method(console, 'error', (...args) => logged.push(args));
  const secret = new Error('PRIVATE transcript/provider body/key');
  secret.name = 'PRIVATE-provider-class';
  for (const options of [{ prepareError: secret }, { modelError: secret }, { generateError: secret }, { generateError: secret, errorStage: 2 }]) {
    const h = harness(options);
    await assert.rejects(h.run(), error => {
      assert.equal(error.status, 502);
      assert.doesNotMatch(error.message, /PRIVATE/);
      return true;
    });
    const failures = h.calls.backend.filter(c => c.payload?.analysis_error);
    assert.equal(failures.length, 1);
    assert.deepEqual(failures[0].payload, {
      attempt_token: token, analysis_version: 3,
      analysis_error: 'The analysis could not be completed. Its outcome may be unknown. Review the status before starting a new analysis.',
    });
  }
  assert.doesNotMatch(JSON.stringify(logged), /PRIVATE/);
});

test('claim conflict does not prepare, generate or send failure callback or raw body', async () => {
  const h = harness({ backend: async () => json({ message: 'PRIVATE backend detail' }, 409) });
  await assert.rejects(h.run(), error => error.status === 409 && !error.message.includes('PRIVATE'));
  assert.equal(h.calls.backend.length, 2);
  assert.equal(h.calls.credentials, 0);
  assert.equal(h.calls.generate.length, 0);
});

function savingBackend(handler) {
  return async (call, calls) => {
    if (call.path.endsWith('/start-analysis')) return json({ recording_analysis: recording, attempt_token: token, analysis_version: 3 });
    if (call.path === '/api/system-settings') return json({ enabled_languages: ['ms'] });
    return handler(call, calls);
  };
}

test('a completed fenced failure receipt resolves an otherwise ambiguous save without regeneration', async (t) => {
  t.mock.method(console, 'error', () => {});
  const h = harness({ backend: savingBackend(async call => {
    if (call.payload?.analysis_error) return json({ recording_analysis: { ...recording, status: 'completed' } });
    if (call.method === 'PUT') throw new TypeError('Lost successful save response');
    return json({}, 503);
  }) });
  let result;
  await assert.doesNotReject(async () => { result = await h.run(); });
  assert.equal(result.recording_analysis.status, 'completed');
  assert.equal(h.calls.generate.length, 2);
});

test('ambiguous completed save is verified by public same-version GET without generation replay', async () => {
  const h = harness({ backend: savingBackend(async call => {
    if (call.method === 'PUT') throw new TypeError('Lost save response');
    assert.equal(call.path, '/api/recording-analyses/4');
    return json({ recording_analysis: { ...recording, status: 'completed' } });
  }) });
  const result = await h.run();
  assert.equal(result.recording_analysis.status, 'completed');
  assert.equal(h.calls.generate.length, 2);
  assert.equal(h.calls.backend.filter(c => c.method === 'PUT').length, 1);
  assert.equal(h.calls.backend.filter(c => c.payload?.analysis_error).length, 0);
});

test('unconfirmed save retries only the identical fenced payload, never AI generation', async () => {
  let puts = 0;
  const h = harness({ backend: savingBackend(async call => {
    if (call.method === 'GET') return json({ recording_analysis: recording });
    if (++puts === 1) return json({}, 503);
    return json({ recording_analysis: { ...recording, status: 'completed' } });
  }) });
  await h.run();
  const saves = h.calls.backend.filter(c => c.method === 'PUT');
  assert.equal(saves.length, 2);
  assert.equal(saves[0].body, saves[1].body);
  assert.equal(h.calls.generate.length, 2);
});

test('different-version completion is not proof of this attempt and cannot erase its output', async (t) => {
  t.mock.method(console, 'error', () => {});
  const h = harness({ backend: savingBackend(async call => {
    if (call.method === 'GET') return json({ recording_analysis: { ...recording, status: 'completed', analysis_version: 4 } });
    return json({}, 409);
  }) });
  await assert.rejects(h.run(), error => error.status === 502);
  assert.equal(h.calls.backend.filter(c => c.method === 'GET' && c.path === '/api/recording-analyses/4').length, 2);
  assert.equal(h.calls.backend.filter(c => c.payload?.analysis_summary).length, 1);
  for (const c of h.calls.backend.filter(c => c.payload?.analysis_error)) assert.equal(c.payload.analysis_version, 3);
  assert.equal(h.calls.generate.length, 2);
});

test('both generation stages disable SDK retries and share a preparation/work abort budget', async () => {
  const h = harness();
  await h.run();
  for (const call of h.calls.generate) {
    assert.equal(call.maxRetries, 0);
    assert.ok(call.abortSignal instanceof AbortSignal);
  }
  assert.equal(h.calls.generate[0].abortSignal, h.calls.generate[1].abortSignal);
  for (const call of h.calls.backend) assert.ok(call.signal instanceof AbortSignal, call.path);
  const route = load('src/app/llm/recording-analysis/route.ts', {
    '@/lib/roleplay/recordingAnalysis': { RecordingAnalysisError: class extends Error {} },
  });
  assert.equal(route.maxDuration, 300);
});

const flush = () => new Promise(resolve => setImmediate(resolve));
test('whole preparation/generation deadline aborts at 240s and late generation never saves', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  t.mock.method(console, 'error', () => {});
  const { runAnalysisAttempt } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  let workSignal;
  let finish;
  const calls = [];
  const pending = runAnalysisAttempt(4, attempt, {
    backend: async (path, init) => {
      calls.push({ path, ...init });
      if (calls.length === 1 && init.method === 'GET') return json({ recording_analysis: { ...recording, status: 'ready_for_review', analysis_version: attempt.expected_version } });
      if (path.endsWith('/start-analysis')) return json({ recording_analysis: recording, attempt_token: token, analysis_version: 3 });
      return json({});
    },
    generate: async (_recording, signal) => { workSignal = signal; return new Promise(resolve => { finish = resolve; }); },
  });
  const rejection = assert.rejects(pending, error => error.status === 502);
  await flush();
  assert.ok(workSignal instanceof AbortSignal);
  t.mock.timers.tick(239999);
  assert.equal(workSignal.aborted, false);
  t.mock.timers.tick(1);
  await rejection;
  assert.equal(workSignal.aborted, true);
  finish({ analysis_summary: 'late', analysis_moments: [], transcript: 'late' });
  await flush();
  assert.equal(calls.filter(c => c.body?.includes('analysis_summary')).length, 0);
  const failed = calls.find(c => c.body?.includes('analysis_error'));
  assert.ok(failed.signal instanceof AbortSignal);
  assert.notEqual(failed.signal, workSignal);
});

test('claim HTTP deadline is 10s and a late claim cannot trigger work or failure callback', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  const { runAnalysisAttempt } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  let signal;
  let work = 0;
  let requests = 0;
  const pending = runAnalysisAttempt(4, attempt, {
    backend: async (_path, init) => { signal = init.signal; requests++; return new Promise(() => {}); },
    generate: async () => { work++; },
  });
  const rejection = assert.rejects(pending);
  await flush();
  assert.ok(signal instanceof AbortSignal);
  t.mock.timers.tick(10000);
  await rejection;
  assert.equal(signal.aborted, true);
  assert.equal(work, 0);
  assert.equal(requests, 1);
});

test('recording credential preparation propagates signal and fails closed without raw logging', async (t) => {
  const logs = [];
  t.mock.method(console, 'error', (...args) => logs.push(args));
  const signal = new AbortController().signal;
  let forwarded;
  const { getLlmCredentials } = load('src/lib/ai/credentials.ts', {
    '@/lib/server/backendFetch': { backendFetch: async (_request, _path, options) => { forwarded = options.signal; throw new Error('PRIVATE credentials failure'); } },
  });
  await assert.rejects(getLlmCredentials({}, 'member', ['openai'], signal));
  assert.equal(forwarded, signal);
  assert.doesNotMatch(JSON.stringify(logs), /PRIVATE/);
});

test('the recording call site requests only its OpenAI funding decision', async () => {
  let seen;
  const token = '3f1c2b4a-5d6e-4f70-8a91-b2c3d4e5f607';
  const recordingAnalysis = load('src/lib/roleplay/recordingAnalysis.ts', {
    '@/lib/ai/credentials': { getLlmCredentials: async (...args) => { seen = args.slice(1, 3); throw new Error('synthetic stop'); } },
    '@/lib/server/backendFetch': {
      backendFetch: async (_request, path) => {
        if (path === '/api/recording-analyses/1') {
          return Response.json({ recording_analysis: { id: 1, status: 'ready_for_review', analysis_version: 1 } });
        }
        if (path === '/api/recording-analyses/1/start-analysis') {
          return Response.json({
            attempt_token: token,
            analysis_version: 2,
            recording_analysis: { id: 1, status: 'analyzing', analysis_version: 2, transcript: 'Synthetic transcript' },
          });
        }
        throw new Error(`unexpected synthetic path: ${path}`);
      },
    },
    '@/lib/llmUsage': { recordLlmUsage: async () => {} },
  });
  await assert.rejects(() => recordingAnalysis.generateRecordingAnalysis({}, 1, {
    attempt_token: token, expected_version: 1,
  }));
  assert.deepEqual(seen, ['member', ['openai']]);
});

test('browser deliberate analysis uses saved transcript response/version and a fresh UUID', async () => {
  const { runReviewedAnalysis } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  assert.equal(typeof runReviewedAnalysis, 'function');
  const calls = [];
  const reviewed = { ...recording, status: 'ready_for_review', analysis_version: 2 };
  const saved = { ...reviewed, transcript: 'edited', analysis_version: 4 };
  const result = await runReviewedAnalysis(reviewed, 'edited', {
    uuid: () => token,
    save: async (id, transcript) => { calls.push({ id, transcript }); return saved; },
    run: async (id, identity) => { calls.push({ id, identity }); return { recording_analysis: recording }; },
  });
  assert.deepEqual(calls, [{ id: 4, transcript: 'edited' }, { id: 4, identity: { attempt_token: token, expected_version: 4 } }]);
  assert.equal(result.recording_analysis.id, 4);
});

test('browser with missing/invalid version fails safe without generating or saving', async () => {
  const { runReviewedAnalysis } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  assert.equal(typeof runReviewedAnalysis, 'function');
  for (const version of [undefined, null, -1, 1.2, '0']) {
    let calls = 0;
    await assert.rejects(runReviewedAnalysis({ ...recording, status: 'ready_for_review', analysis_version: version }, 'edited', {
      uuid: () => token,
      save: async () => { calls++; },
      run: async () => { calls++; },
    }), /version|refresh/i);
    assert.equal(calls, 0);
  }
});

test('browser API posts the supplied attempt identity without generating its own retry token', async () => {
  let sent;
  const rest = load('src/lib/api/rest.ts', {
    './client': { apiFetch: async (path, init) => { sent = { path, ...init }; return json({}); } },
  });
  await rest.runRecordingAnalysis(4, attempt);
  assert.equal(sent.path, '/llm/recording-analysis');
  assert.deepEqual(JSON.parse(sent.body), { recordingAnalysisId: 4, ...attempt });
});

test('unexpected route failures log only an allowlisted class, never the exception object', async (t) => {
  const logged = [];
  t.mock.method(console, 'error', (...args) => logged.push(args));
  const error = new Error('PRIVATE provider body');
  error.name = 'PRIVATE arbitrary class';
  const route = load('src/app/llm/recording-analysis/route.ts', {
    '@/lib/roleplay/recordingAnalysis': { generateRecordingAnalysis: async () => { throw error; }, RecordingAnalysisError: class extends Error {} },
  });
  const response = await route.POST(new Request('http://localhost/llm/recording-analysis', { method: 'POST', body: JSON.stringify({ recordingAnalysisId: 4, ...attempt }) }));
  assert.equal(response.status, 502);
  assert.doesNotMatch(JSON.stringify(logged), /PRIVATE/);
  assert.ok(logged.flat().every(value => typeof value === 'string'));
  assert.doesNotMatch(await response.text(), /PRIVATE/);
});

test('late credential preparation after the shared deadline cannot start further preparation', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  t.mock.method(console, 'error', () => {});
  let release;
  const h = harness({ prepare: () => new Promise(resolve => { release = resolve; }) });
  const rejection = assert.rejects(h.run());
  await flush();
  assert.ok(h.calls.credentialsSignal instanceof AbortSignal);
  t.mock.timers.tick(240000);
  await rejection;
  release({ openai_api_key: null });
  await flush();
  assert.equal(h.calls.backend.filter(c => c.path === '/api/system-settings').length, 0);
  assert.equal(h.calls.model, 0);
  assert.equal(h.calls.generate.length, 0);
});

test('save, readback, exact-payload retry and failure reporting each stop within 10s', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  t.mock.method(console, 'error', () => {});
  const { runAnalysisAttempt } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  const calls = [];
  const pending = runAnalysisAttempt(4, attempt, {
    backend: async (path, init) => {
      calls.push({ path, ...init });
      if (calls.length === 1 && init.method === 'GET') return json({ recording_analysis: { ...recording, status: 'ready_for_review', analysis_version: attempt.expected_version } });
      if (path.endsWith('/start-analysis')) return json({ recording_analysis: recording, attempt_token: token, analysis_version: 3 });
      return new Promise(() => {});
    },
    generate: async () => ({ analysis_summary: 'Synthetic', analysis_moments: [], transcript: 'Synthetic' }),
  });
  const rejection = assert.rejects(pending, error => error.status === 502);
  await flush();
  for (let operation = 1; operation <= 4; operation++) {
    assert.equal(calls.length, operation + 2);
    assert.equal(calls[operation + 1].signal.aborted, false);
    t.mock.timers.tick(10000);
    await flush();
    assert.equal(calls[operation + 1].signal.aborted, true);
  }
  await rejection;
  assert.equal(calls[2].body, calls[4].body);
  assert.ok(JSON.parse(calls[5].body).analysis_error);
});

test('claim response body consumption is also bounded and cannot initiate work late', async (t) => {
  t.mock.timers.enable({ apis: ['setTimeout'] });
  const { runAnalysisAttempt } = load('src/lib/roleplay/recordingAnalysisAttempt.ts');
  let work = 0;
  const rejection = assert.rejects(runAnalysisAttempt(4, attempt, {
    backend: async () => ({ ok: true, status: 200, json: async () => new Promise(() => {}) }),
    generate: async () => { work++; },
  }));
  await flush();
  t.mock.timers.tick(10000);
  await rejection;
  assert.equal(work, 0);
});
