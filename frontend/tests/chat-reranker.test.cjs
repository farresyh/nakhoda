
const assert = require('node:assert/strict');
const { after, mock, test } = require('node:test');
const net = require('node:net');
const { ZodError } = require('zod');
const { load } = require('./recording-loader.cjs');

// No provider, credentials, HTTP or socket connections can escape this suite.
const blockedNetwork = () => { throw new Error('Network is blocked in re-ranker tests'); };
mock.method(globalThis, 'fetch', blockedNetwork);
mock.method(net.Socket.prototype, 'connect', blockedNetwork);
after(() => mock.restoreAll());

const chunks = [
  { index: 0, content: 'Synthetic approved fact A', similarity_score: 0.8 },
  { index: 1, content: 'Synthetic approved fact B', similarity_score: 0.7 },
];

function verdict(overrides = {}) {
  return {
    sufficient: true,
    relevant_chunk_indices: [0],
    reasoning: 'Synthetic internal reasoning',
    chunk_labels: ['Synthetic label A', 'Synthetic label B'],
    ...overrides,
  };
}

function harness(output, failure) {
  const calls = { model: [], generated: [], validated: 0, object: undefined, schemaError: undefined };
  const model = Object.freeze({ synthetic: true });
  const loaded = load('src/lib/chat/reRanker.ts', {
    ai: {
      async generateObject(options) {
        calls.generated.push(options);
        if (failure) throw failure;
        // Exercise the actual production schema with installed Zod, not a cast.
        try {
          calls.object = options.schema.parse(output);
          calls.validated++;
          return { object: calls.object };
        } catch (error) {
          calls.schemaError = error;
          throw error;
        }
      },
    },
    '@/lib/ai/provider': {
      completionModel(apiKey) {
        calls.model.push(apiKey);
        return model;
      },
    },
  });
  return { ...loaded, calls, model };
}

async function rejectsInvalid(output, inputChunks = chunks) {
  const subject = harness(output);
  await assert.rejects(
    subject.reRankChunks('Synthetic question', inputChunks),
    (error) => {
      assert.equal(typeof subject.InvalidReRankerResultError, 'function');
      assert.ok(error instanceof subject.InvalidReRankerResultError);
      assert.ok(error instanceof Error);
      assert.equal(error.name, 'InvalidReRankerResultError');
      assert.equal(error.message, 'Invalid re-ranker result.');
      return true;
    },
  );
  assert.equal(subject.calls.validated, 1, 'SDK schema validation must succeed first');
  assert.equal(subject.calls.generated.length, 1, 'invalid output must not trigger a retry');
  assert.equal(subject.calls.model.length, 1);
}

test('rejects indices outside the actual supplied chunk bounds', async () => {
  await rejectsInvalid(verdict({ relevant_chunk_indices: [chunks.length] }));
});

test('rejects fractional indices even when numerically within bounds', async () => {
  await rejectsInvalid(verdict({ relevant_chunk_indices: [0.5] }));
});

test('rejects duplicate relevant indices instead of silently deduplicating', async () => {
  await rejectsInvalid(verdict({ relevant_chunk_indices: [0, 0] }));
});

test('rejects sufficient verdicts with no relevant chunks', async () => {
  await rejectsInvalid(verdict({ relevant_chunk_indices: [] }));
});

test('rejects insufficient verdicts that still select relevant chunks', async () => {
  await rejectsInvalid(verdict({ sufficient: false }));
});

test('rejects a verdict missing a label for a supplied chunk', async () => {
  await rejectsInvalid(verdict({ chunk_labels: ['Only one label'] }));
});

// Boundary/regression coverage for the validated rules and preserved semantics.
test('rejects negative indices without including provider content in the error', async () => {
  await rejectsInvalid(verdict({ relevant_chunk_indices: [-1], reasoning: 'Synthetic private reasoning' }));
});

test('rejects the entire selection when only one of its indices is invalid', async () => {
  await rejectsInvalid(verdict({ relevant_chunk_indices: [0, 1, 99] }));
});

test('rejects extra labels rather than truncating them', async () => {
  await rejectsInvalid(verdict({ chunk_labels: ['A', 'B', 'Extra'] }));
});

test('also enforces exact label cardinality for genuine insufficient verdicts', async () => {
  await rejectsInvalid(verdict({ sufficient: false, relevant_chunk_indices: [], chunk_labels: [] }));
});

test('preserves valid sufficient output, selection order and generation settings', async () => {
  const output = verdict({ relevant_chunk_indices: [1, 0] });
  const subject = harness(output);
  const result = await subject.reRankChunks('Synthetic question', chunks, 'synthetic-key');
  assert.deepEqual(result, output);
  assert.equal(result, subject.calls.object, 'valid output is returned without rewriting');
  assert.deepEqual(subject.calls.model, ['synthetic-key']);
  assert.equal(subject.calls.generated.length, 1);
  assert.equal(subject.calls.generated[0].model, subject.model);
  assert.equal(subject.calls.generated[0].temperature, 0);
  assert.match(subject.calls.generated[0].prompt, /\[0\] Synthetic approved fact A/);
  assert.match(subject.calls.generated[0].prompt, /\[1\] Synthetic approved fact B/);
});

test('preserves genuine insufficient output and disambiguation labels', async () => {
  const output = verdict({ sufficient: false, relevant_chunk_indices: [] });
  const subject = harness(output);
  assert.deepEqual(await subject.reRankChunks('Synthetic question', chunks), output);
  assert.equal(subject.calls.validated, 1);
  assert.equal(subject.calls.generated.length, 1);
});

test('uses actual chunk count rather than a hard-coded top-five limit', async () => {
  const inputChunks = Array.from({ length: 6 }, (_, index) => ({
    index, content: `Synthetic fact ${index}`, similarity_score: 0.5,
  }));
  const output = verdict({
    relevant_chunk_indices: [5],
    chunk_labels: inputChunks.map((chunk) => `Label ${chunk.index}`),
  });
  const subject = harness(output);
  assert.deepEqual(await subject.reRankChunks('Synthetic question', inputChunks), output);
});

test('accepts the sole valid index for a single chunk', async () => {
  const output = verdict({ chunk_labels: ['Only label'] });
  const subject = harness(output);
  assert.deepEqual(await subject.reRankChunks('Synthetic question', chunks.slice(0, 1)), output);
});

test('retains the zero-chunk insufficient short circuit without model or SDK work', async () => {
  const subject = harness(undefined, new Error('Must not reach the provider'));
  assert.deepEqual(await subject.reRankChunks('Synthetic question', []), {
    sufficient: false,
    relevant_chunk_indices: [],
    reasoning: 'No knowledge chunks were retrieved — the knowledge base may be empty.',
    chunk_labels: [],
  });
  assert.equal(subject.calls.model.length, 0);
  assert.equal(subject.calls.generated.length, 0);
  assert.equal(subject.calls.validated, 0);
});

test('preserves the organization-language instruction for agent-facing labels', async () => {
  const subject = harness(verdict());
  await subject.reRankChunks('Synthetic question', chunks, undefined, 'ms');
  assert.match(subject.calls.generated[0].system, /Write every chunk_label in Bahasa Melayu/);
  assert.match(subject.calls.generated[0].system, /Leave "reasoning" as-is/);
});

for (const [name, output] of [
  ['non-string labels', verdict({ chunk_labels: [7, 'B'] })],
  ['non-number indices', verdict({ relevant_chunk_indices: ['0'] })],
  ['non-boolean sufficiency', verdict({ sufficient: 'true' })],
  ['missing reasoning', { sufficient: true, relevant_chunk_indices: [0], chunk_labels: ['A', 'B'] }],
  ['missing labels', { sufficient: true, relevant_chunk_indices: [0], reasoning: 'Synthetic reasoning' }],
  ['non-finite indices', verdict({ relevant_chunk_indices: [Infinity] })],
]) {
  test(`propagates actual schema rejection for ${name} without retry or fallback`, async () => {
    const subject = harness(output);
    await assert.rejects(subject.reRankChunks('Synthetic question', chunks), (error) => {
      assert.ok(error instanceof ZodError);
      assert.equal(error, subject.calls.schemaError);
      assert.equal(error instanceof subject.InvalidReRankerResultError, false);
      return true;
    });
    assert.equal(subject.calls.generated.length, 1);
    assert.equal(subject.calls.model.length, 1);
    assert.equal(subject.calls.validated, 0);
  });
}

test('propagates SDK/provider failures unchanged without retry or insufficient fallback', async () => {
  const failure = new Error('Synthetic upstream failure');
  const subject = harness(undefined, failure);
  await assert.rejects(subject.reRankChunks('Synthetic question', chunks), (error) => error === failure);
  assert.equal(subject.calls.generated.length, 1);
  assert.equal(subject.calls.model.length, 1);
  assert.equal(subject.calls.validated, 0);
});
