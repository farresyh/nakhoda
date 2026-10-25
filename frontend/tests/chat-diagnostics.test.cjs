
const { test } = require('node:test');
const assert = require('node:assert/strict');
const { load } = require('./recording-loader.cjs');
const { APICallError, RetryError } = require('ai');

function capture(stage, error) {
  const { logChatError } = load('src/lib/chat/diagnostics.ts');
  const calls = [];
  const original = console.error;
  console.error = (...args) => calls.push(args);
  try {
    assert.equal(logChatError(stage, error), undefined);
  } finally {
    console.error = original;
  }
  assert.equal(calls.length, 1);
  assert.equal(calls[0].length, 2);
  assert.equal(calls[0][0], '[chat:error]');
  assert.equal(Object.getPrototypeOf(calls[0][1]), Object.prototype);
  return calls[0][1];
}

test('class names are a fixed allowlist rather than arbitrary provider/customer strings', () => {
  for (const name of [
    'Error', 'TypeError', 'AbortError', 'TimeoutError', 'AI_APICallError',
    'AI_RetryError', 'AI_NoObjectGeneratedError', 'InvalidReRankerResultError', 'unknown',
  ]) {
    assert.equal(capture('request', { name, message: 'PRIVATE' }).error_class, name);
  }
  assert.equal(capture('request', new TypeError('PRIVATE')).error_class, 'TypeError');
  assert.equal(capture('request', new DOMException('PRIVATE', 'AbortError')).error_class, 'AbortError');
  assert.equal(capture('request', new DOMException('PRIVATE', 'TimeoutError')).error_class, 'TimeoutError');
  for (const name of ['sk-PRIVATE', 'constructor', '__proto__', '', {}, ['Error']]) {
    assert.equal(capture('request', { name }).error_class, 'unknown');
  }
  for (const error of [undefined, null, 'PRIVATE', 429, true, Symbol('PRIVATE'), 42n]) {
    assert.deepEqual(capture('request', error), { stage: 'request', error_class: 'unknown' });
  }
});

test('upstream metadata accepts only HTTP error integers and fixed provider codes', () => {
  for (const statusCode of [400, 401, 403, 429, 500, 599]) {
    assert.deepEqual(capture('retrieval', {
      name: 'AI_APICallError', statusCode, code: 'insufficient_quota',
      responseBody: 'PRIVATE', headers: { authorization: 'PRIVATE' },
    }), {
      stage: 'retrieval', error_class: 'AI_APICallError',
      upstream_status: statusCode, upstream_code: 'insufficient_quota',
    });
  }
  for (const statusCode of [undefined, null, 200, 399, 600, 429.1, '429', NaN, Infinity, {}, 429n]) {
    assert.deepEqual(capture('quota', { statusCode, code: 'PRIVATE_DYNAMIC_CODE' }), {
      stage: 'quota', error_class: 'unknown',
    });
  }
  for (const code of [
    'rate_limit_exceeded', 'insufficient_quota', 'invalid_api_key', 'authentication_error',
    'permission_denied', 'billing_hard_limit_reached', 'quota_exceeded',
    'rate_limit_error', 'server_error', 'overloaded_error',
  ]) {
    assert.equal(capture('generation', { data: { error: { code } } }).upstream_code, code);
  }
  assert.equal(capture('persistence', { status: 503 }).upstream_status, 503);
  for (const code of ['constructor', '__proto__', '', ['rate_limit_exceeded'], { toString: () => 'rate_limit_exceeded' }]) {
    assert.equal(capture('quota', { code }).upstream_code, undefined);
  }
});

test('raw JSON bodies and message text never become upstream metadata', () => {
  assert.deepEqual(capture('generation', {
    name: 'AI_APICallError',
    message: '429 insufficient_quota PRIVATE',
    responseBody: '{"error":{"code":"insufficient_quota"},"status":429,"prompt":"PRIVATE"}',
    body: { error: { code: 'rate_limit_exceeded' }, status: 429 },
  }), { stage: 'generation', error_class: 'AI_APICallError' });
});

test('retry wrappers expose safe lastError/cause metadata without changing their class', () => {
  const upstream = {
    name: 'AI_APICallError', statusCode: 429,
    data: { error: { code: 'rate_limit_exceeded', message: 'PRIVATE' } },
    responseBody: 'PRIVATE_BODY',
  };
  for (const nested of [
    new RetryError({
      message: 'PRIVATE_RETRY', reason: 'maxRetriesExceeded',
      errors: [new APICallError({
        message: 'PRIVATE_PROVIDER', url: 'https://example.invalid/PRIVATE_KEY',
        requestBodyValues: { prompt: 'PRIVATE' }, statusCode: 429,
        responseHeaders: { 'set-cookie': 'PRIVATE' }, responseBody: 'PRIVATE_BODY',
        data: { error: { code: 'rate_limit_exceeded' } },
      })],
    }),
    { name: 'AI_RetryError', lastError: upstream },
    { name: 'AI_RetryError', cause: upstream },
    { name: 'AI_RetryError', lastError: { name: 'AI_RetryError', cause: upstream } },
    { name: 'AI_RetryError', cause: { name: 'AI_RetryError', lastError: { name: 'AI_RetryError', cause: upstream } } },
  ]) {
    assert.deepEqual(capture('reranker', nested), {
      stage: 'reranker', error_class: 'AI_RetryError',
      upstream_status: 429, upstream_code: 'rate_limit_exceeded',
    });
  }
});

test('retry traversal stops after three links and does not inspect unrelated causes', () => {
  let nested = { name: 'AI_APICallError', statusCode: 429 };
  for (let depth = 0; depth < 4; depth++) nested = { name: 'AI_RetryError', cause: nested };
  assert.deepEqual(capture('reranker', nested), { stage: 'reranker', error_class: 'AI_RetryError' });
  assert.deepEqual(capture('request', {
    name: 'Error', cause: { name: 'AI_APICallError', statusCode: 429 },
  }), { stage: 'request', error_class: 'Error' });
  const cyclic = { name: 'AI_RetryError' };
  cyclic.lastError = cyclic;
  assert.deepEqual(capture('request', cyclic), { stage: 'request', error_class: 'AI_RetryError' });
});

test('accessors, coercion and serialization hooks are never invoked', () => {
  let invoked = 0;
  const poison = () => { invoked++; throw new Error('PRIVATE'); };
  const error = {};
  for (const key of [
    'name', 'statusCode', 'status', 'code', 'data', 'cause', 'lastError',
    'message', 'stack', 'responseBody', 'body', 'headers', 'requestBodyValues',
  ]) Object.defineProperty(error, key, { get: poison });
  error.toJSON = poison;
  error.toString = poison;
  error[Symbol.for('nodejs.util.inspect.custom')] = poison;
  assert.deepEqual(capture('generation', error), { stage: 'generation', error_class: 'unknown' });
  const coercible = { toString: poison, valueOf: poison, [Symbol.toPrimitive]: poison };
  assert.deepEqual(capture('generation', { name: coercible, statusCode: coercible, code: coercible }), {
    stage: 'generation', error_class: 'unknown',
  });
  const retry = { name: 'AI_RetryError' };
  Object.defineProperties(retry, { lastError: { get: poison }, cause: { get: poison } });
  assert.deepEqual(capture('reranker', retry), { stage: 'reranker', error_class: 'AI_RetryError' });
  assert.equal(invoked, 0);
});

test('hostile proxy traps, revoked proxies and cyclic prototype views cannot throw or loop', () => {
  const hostile = new Proxy({}, {
    get() { throw new Error('PRIVATE_GET'); },
    getOwnPropertyDescriptor() { throw new Error('PRIVATE_DESCRIPTOR'); },
    getPrototypeOf() { throw new Error('PRIVATE_PROTOTYPE'); },
  });
  const revocable = Proxy.revocable({}, {});
  revocable.revoke();
  let prototypeReads = 0;
  const cyclic = new Proxy({}, {
    get() { throw new Error('must not read properties'); },
    getOwnPropertyDescriptor() { return undefined; },
    getPrototypeOf() { prototypeReads++; return cyclic; },
  });
  for (const error of [hostile, revocable.proxy, cyclic]) {
    assert.deepEqual(capture('memory', error), { stage: 'memory', error_class: 'unknown' });
  }
  assert.ok(prototypeReads <= 40, 'prototype walks have a small fixed bound');
});

test('logger failures never escape or trigger fallback logging of the original error', () => {
  const { logChatError } = load('src/lib/chat/diagnostics.ts');
  const descriptor = Object.getOwnPropertyDescriptor(console, 'error');
  let calls = 0;
  try {
    console.error = () => { calls++; throw new Error('PRIVATE_LOGGER_FAILURE'); };
    assert.doesNotThrow(() => logChatError('failure_save', new Error('PRIVATE')));
    assert.equal(calls, 1);
    Object.defineProperty(console, 'error', { configurable: true, get() { throw new Error('PRIVATE_LOGGER_GETTER'); } });
    assert.doesNotThrow(() => logChatError('failure_save', null));
  } finally {
    Object.defineProperty(console, 'error', descriptor);
  }
});

test('all parent stages remain literal metadata; invalid runtime stages cannot leak', () => {
  for (const stage of [
    'request', 'retrieval', 'reranker', 'generation', 'persistence', 'failure_save',
    'usage', 'title', 'quota', 'web_search', 'reranker_log', 'unanswered',
    'selection', 'followups', 'followup_usage', 'memory',
  ]) assert.deepEqual(capture(stage, null), { stage, error_class: 'unknown' });
  for (const stage of ['PRIVATE_DYNAMIC_STAGE', {}, ['generation'], null]) {
    assert.deepEqual(capture(stage, null), { stage: 'request', error_class: 'unknown' });
  }
});

test('logs only a fixed label and plain metadata, never Error content', () => {
  const error = new Error('CUSTOMER_PROMPT sk-synthetic-secret Cookie=session');
  error.stack = 'PRIVATE_STACK';
  error.responseBody = 'PRIVATE_PROVIDER_BODY';
  error.requestBodyValues = { prompt: 'PRIVATE_PROMPT' };
  assert.deepEqual(capture('generation', error), {
    stage: 'generation', error_class: 'Error',
  });
});
