const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');

/**
 * ADR-006 portability, pinned: the completion model id has exactly one owner.
 *
 * Before this test, `deepseek-chat` appeared as a request model in provider.ts and as
 * a *label* in nine usage/re-ranker records. The provider stopped listing that alias
 * (GET /models on 2026-10-26 returns only `deepseek-flash` and `deepseek-v4-pro`), so
 * an alias that silently re-points is a model swap nobody chose — and telemetry would
 * keep claiming the old name while billing the new one.
 *
 * The owner file is allowed to name the retired alias in prose; nothing else is.
 */

const SRC = path.join(__dirname, '..', 'src');
const OWNER = path.join('lib', 'ai', 'provider.ts');

function walk(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) return walk(full);
    return /\.(ts|tsx|cjs|mjs|js|jsx)$/.test(entry.name) ? [full] : [];
  });
}

test('no file except the provider names the retired model alias', () => {
  const offenders = walk(SRC)
    .filter((file) => path.relative(SRC, file) !== OWNER)
    .filter((file) => /["'`]deepseek-chat["'`]/.test(fs.readFileSync(file, 'utf8')))
    .map((file) => path.relative(SRC, file));

  assert.deepEqual(
    offenders,
    [],
    'the completion model id must come from COMPLETION_MODEL_ID in src/lib/ai/provider.ts',
  );
});

test('the provider pins an explicit model id, not an alias', () => {
  const source = fs.readFileSync(path.join(SRC, OWNER), 'utf8');

  const declared = source.match(/export const COMPLETION_MODEL_ID = "([^"]+)";/);
  assert.ok(declared, 'COMPLETION_MODEL_ID must be exported so telemetry can use the same value');
  assert.notEqual(declared[1], 'deepseek-chat', 'the alias is retired; pin a concrete id');
  assert.match(declared[1], /^[a-z0-9][a-z0-9.\-]*$/, 'a concrete model id, not a description');

  assert.match(source, /return client\(COMPLETION_MODEL_ID\);/, 'the request must use the constant');
});

test('the pinned id has a backend rate entry, because cost is looked up by the stored label', () => {
  // LlmCostEstimator resolves config('llm-rates.token_models.<stored model>') and returns
  // 0.0 when the key is missing — so a label change without its rate makes every new turn
  // look free on the usage dashboard.
  const rates = fs.readFileSync(
    path.join(__dirname, '..', '..', 'backend', 'config', 'llm-rates.php'),
    'utf8',
  );
  const source = fs.readFileSync(path.join(SRC, OWNER), 'utf8');
  const id = source.match(/export const COMPLETION_MODEL_ID = "([^"]+)";/)[1];

  assert.match(rates, new RegExp(`'${id}'\\s*=>`), `${id} needs a token_models entry or its rows price at 0.0`);
});
