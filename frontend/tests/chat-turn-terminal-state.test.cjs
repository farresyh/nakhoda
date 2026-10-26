"use strict";
/**
 * ADR-098 — a turn's fate must be recorded, never lost and never faked.
 *
 * These pin the four ways the request could lose or misreport a turn:
 *  1. the answered save shared the request budget, so a finished answer could
 *     be discarded because preparation had used the time;
 *  2. a client disconnect during persistence marked the turn failed while the
 *     answered write was still in flight;
 *  3. the failure marker was awaited before the error frame reached the agent;
 *  4. the marker was single-shot with an unverified ack.
 */
const test = require("node:test");
const assert = require("node:assert/strict");
const { load } = require("./recording-loader.cjs");

// 1 — persistence is not bound to the request budget ---------------------------
// Invariant test on the signal factory: an aborted request budget must not make
// the answered save unwritable. It bites if someone re-composes the two signals.
test("persistence gets its own deadline and is not bound to the request budget", async () => {
  const { persistenceSignal } = load("src/lib/chat/writeBudget.ts");
  const budget = new AbortController();
  const signal = persistenceSignal();
  budget.abort(new Error("Synthetic budget expiry"));

  assert.equal(budget.signal.aborted, true);
  assert.equal(signal.aborted, false, "a finished answer must still be writable after the budget expires");
  assert.equal(load("src/lib/chat/writeBudget.ts").WRITE_TIMEOUT_MS, 10_000, "one owner for the persistence deadline");
});

// 2 — a disconnect during persistence must not fail the turn --------------------
test("a client disconnect during persistence does not mark the turn failed", async () => {
  const streaming = load("src/lib/chat/streaming.ts");
  const writes = [];
  let persistStarted;
  const persistGate = new Promise((resolve) => { persistStarted = resolve; });
  const fail = async () => { writes.push("fail"); };

  const response = streaming.createChatStreamResponse({
    parts: (async function* () {
      yield { type: "text-delta", text: "Synthetic answer" };
      yield { type: "finish", finishReason: "stop" };
    })(),
    abort: new AbortController(),
    persist: async () => { persistStarted(); await new Promise((r) => setTimeout(r, 30)); },
    fail,
    log: () => {},
    headers: {},
  });

  const reader = response.body.getReader();
  await reader.read();
  await persistGate;
  await reader.cancel();

  await new Promise((r) => setTimeout(r, 60));
  assert.deepEqual(writes, [], "persistence in flight must not be turned into a failure");
});

// 3 — the agent sees the error before the marker settles ------------------------
test("the error frame reaches the client before the failure marker settles", async () => {
  const streaming = load("src/lib/chat/streaming.ts");
  const order = [];
  let failSettled = false;
  let failStarted = false;

  const response = streaming.createChatStreamResponse({
    parts: (async function* () {
      yield { type: "error", error: new Error("Synthetic provider failure") };
    })(),
    abort: new AbortController(),
    persist: async () => {},
    fail: async () => {
      failStarted = true;
      await new Promise((r) => setTimeout(r, 80));
      failSettled = true;
    },
    log: () => {},
    headers: {},
  });

  const reader = response.body.getReader();
  const decoder = new TextDecoder();
  let buffer = "";
  while (true) {
    const { value, done } = await reader.read();
    if (done) break;
    buffer += decoder.decode(value, { stream: true });
    if (buffer.includes('"type":"error"')) {
      order.push(failSettled ? "frame-after-marker" : "frame-before-marker");
      break;
    }
  }
  await reader.cancel();

  assert.equal(order[0], "frame-before-marker", "the error must not wait for the marker");
  assert.equal(failStarted, true, "the marker must still be attempted");
});

// 4 — marker policy: bounded retry, verified acknowledgement -------------------
test("the failure marker retries a transient error and stops at a bounded attempt count", async () => {
  const { recordTurnFailure } = load("src/lib/chat/turnFailure.ts");
  let calls = 0;
  await recordTurnFailure(async () => {
    calls++;
    throw new Error("Synthetic 503");
  }, () => {}, { attempts: 3, baseDelayMs: 1, shouldRetry: () => true });

  assert.equal(calls, 3, "transient errors are retried up to the bound");
});

test("the failure marker stops immediately when the answer was already saved", async () => {
  const { recordTurnFailure } = load("src/lib/chat/turnFailure.ts");
  let calls = 0;
  await recordTurnFailure(async () => {
    calls++;
    return "preserved";
  }, () => {}, { attempts: 3, baseDelayMs: 1 });

  assert.equal(calls, 1, "a preserved answer is not retried");
});

test("the failure marker does not retry a 4xx contract rejection", async () => {
  const { recordTurnFailure } = load("src/lib/chat/turnFailure.ts");
  let calls = 0;
  const rejection = Object.assign(new Error("conflict"), { status: 409 });
  await recordTurnFailure(async () => {
    calls++;
    throw rejection;
  }, () => {}, { attempts: 3, baseDelayMs: 1, shouldRetry: (error) => !(error && error.status >= 400 && error.status < 500) });

  assert.equal(calls, 1, "a 4xx is permanent");
});

// 5 — logs can be joined to the row -------------------------------------------
test("chat error logs carry the message id so a log line can be joined to a turn", async () => {
  const diagnostics = load("src/lib/chat/diagnostics.ts");
  const lines = [];
  const original = console.error;
  console.error = (...args) => lines.push(args);
  try {
    diagnostics.logChatError("persistence", new Error("Synthetic"), { message_id: 4242 });
  } finally {
    console.error = original;
  }
  assert.equal(lines.length, 1);
  assert.equal(lines[0][1].message_id, 4242);
});
