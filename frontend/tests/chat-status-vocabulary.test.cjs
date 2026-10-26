const assert = require('node:assert/strict');
const { test } = require('node:test');
const fs = require('node:fs');
const path = require('node:path');

/**
 * ADR-095 S1 — the other half of the vocabulary contract.
 *
 * The backend owns the complete set (`MessageTransitions::ALL_STATUSES`) and asserts the
 * checked-in contract matches it exactly. This side asserts the one thing a client can do
 * wrong without the backend noticing at build time: write a status the contract does not
 * declare. The client's own types are `string | null`, so a literal is the only place the
 * vocabulary is visible here — which is exactly why it is worth pinning.
 */

const ROOT = path.join(__dirname, '..', '..');
const SRC = path.join(ROOT, 'frontend', 'src');
const CONTRACT = path.join(ROOT, 'contracts', 'chat-status-vocabulary.json');

const contract = JSON.parse(fs.readFileSync(CONTRACT, 'utf8'));

function walk(dir) {
  return fs.readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
    const full = path.join(dir, entry.name);
    if (entry.isDirectory()) return walk(full);
    return /\.(ts|tsx)$/.test(entry.name) ? [full] : [];
  });
}

test('the contract declares the statuses the client is known to write', () => {
  // If the contract is emptied or renamed, the subset check below would pass vacuously.
  for (const status of ['in_progress', 'answered', 'sync_failed']) {
    assert.ok(
      Object.prototype.hasOwnProperty.call(contract.statuses, status),
      `${status} must stay in the contract; the chat client writes it`,
    );
  }
});

test('the client never writes a response_status the contract does not declare', () => {
  const offenders = [];

  for (const file of walk(SRC)) {
    const text = fs.readFileSync(file, 'utf8');
    for (const match of text.matchAll(/response_status:\s*["'`]([a-z_]+)["'`]/g)) {
      const status = match[1];
      if (!Object.prototype.hasOwnProperty.call(contract.statuses, status)) {
        offenders.push(`${path.relative(ROOT, file)} writes "${status}"`);
      }
    }
  }

  assert.deepEqual(
    offenders,
    [],
    'add the status to contracts/chat-status-vocabulary.json (and to MessageTransitions) first',
  );
});
