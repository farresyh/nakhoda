#!/usr/bin/env node
/**
 * ADR-096 re-ranker replay — judge both arms with the SAME model, one run.
 * Single quotes only (no double quotes anywhere), so the transfer cannot break it.
 * Reads /tmp/adr096-rerank-both.json. Writes nothing.
 */
import fs from 'node:fs';

const SYSTEM = [
  'You are judging whether the Approved Knowledge chunks below contain information relevant to answering the agent question.',
  '',
  'Be strict:',
  '- Exclude chunks that mention the wrong product - a chunk about Medical Care+ is NOT relevant to a question about Protect Direct, even if both are insurance products.',
  '- Exclude chunks that are only tangentially related - the chunk must actually contain the answer, not just share a keyword.',
  '- If you are unsure whether a chunk is relevant, exclude it - better to say insufficient than to give a wrong answer.',
  '',
  'Respond with a single JSON object with exactly these keys:',
  '- sufficient: true if at least one chunk is relevant',
  '- relevant_chunk_indices: array of integers, the indices of relevant chunks',
  '- reasoning: short explanation, 1-2 sentences',
  '- chunk_labels: array of strings, exactly one per chunk given, in the same order as the chunks',
].join('\n');

function findKey() {
  const candidates = ['./.env', '../.env'];
  const dirs = fs.existsSync('/home/forge') ? fs.readdirSync('/home/forge') : [];
  for (const d of dirs) {
    if (d.startsWith('.')) continue;
    candidates.push('/home/forge/' + d + '/current/.env');
  }
  for (const p of candidates) {
    try {
      const raw = fs.readFileSync(p, 'utf8');
      const m = raw.match(/^DEEPSEEK_API_KEY=(\S+)/m);
      if (m) return { key: m[1].replace(/^['\x22]|['\x22]$/g, '').trim(), from: p };
    } catch (e) { /* keep looking */ }
  }
  return null;
}

const found = findKey();
if (!found) {
  console.log('ERROR: DEEPSEEK_API_KEY not found');
  process.exit(1);
}
console.log('key_source=' + found.from);

const items = JSON.parse(fs.readFileSync('/tmp/adr096-rerank-both.json', 'utf8'));
const LIMIT = process.env.LIMIT ? Number(process.env.LIMIT) : items.length;
const batch = items.slice(0, LIMIT);
console.log('questions=' + batch.length);

async function judge(question, chunks) {
  const chunksText = chunks.map((c) => '[' + c.i + '] ' + c.content).join('\n\n');
  const body = {
    model: 'deepseek-chat',
    temperature: 0,
    response_format: { type: 'json_object' },
    messages: [
      { role: 'system', content: SYSTEM },
      { role: 'user', content: 'Question: ' + question + '\n\nChunks:\n' + chunksText },
    ],
  };
  let last = '';
  for (let attempt = 0; attempt < 3; attempt++) {
    try {
      const res = await fetch('https://api.deepseek.com/chat/completions', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Authorization: 'Bearer ' + found.key },
        body: JSON.stringify(body),
      });
      if (!res.ok) {
        last = 'http_' + res.status + ' ' + (await res.text()).slice(0, 120);
        if (res.status === 429 || res.status >= 500) {
          await new Promise((r) => setTimeout(r, 1500 * (attempt + 1)));
          continue;
        }
        return { error: last };
      }
      const json = await res.json();
      const parsed = JSON.parse(json.choices[0].message.content);
      return { sufficient: !!parsed.sufficient, reasoning: String(parsed.reasoning || '').slice(0, 140) };
    } catch (e) {
      last = String(e && e.message);
      await new Promise((r) => setTimeout(r, 800 * (attempt + 1)));
    }
  }
  return { error: last || 'failed' };
}

const results = [];
let cursor = 0;
let done = 0;
async function worker() {
  while (cursor < batch.length) {
    const idx = cursor++;
    const it = batch[idx];
    const oldV = await judge(it.q, it.old_chunks);
    const newV = await judge(it.q, it.new_chunks);
    results[idx] = { q: it.q, recorded: it.recorded_sufficient, old: oldV, neu: newV };
    done++;
    if (done % 20 === 0) console.log('progress=' + done + '/' + batch.length);
  }
}
await Promise.all(Array.from({ length: 4 }, worker));

const ok = results.filter((r) => r && r.old && !r.old.error && r.neu && !r.neu.error);
const bad = results.filter((r) => !r || !r.old || r.old.error || !r.neu || r.neu.error);

const yes = (arr, k) => arr.filter((r) => r[k].sufficient).length;
const oldYes = yes(ok, 'old');
const newYes = yes(ok, 'neu');
const up = ok.filter((r) => !r.old.sufficient && r.neu.sufficient);
const down = ok.filter((r) => r.old.sufficient && !r.neu.sufficient);

console.log('');
console.log('=== ADR-096 TWO-ARM RERANKER REPLAY ===');
console.log(
  JSON.stringify(
    {
      n: ok.length,
      errors: bad.length,
      first_errors: bad.slice(0, 3).map((r) => ({ q: r && r.q ? r.q.slice(0, 60) : '?', err: (r.old && r.old.error) || (r.neu && r.neu.error) })),
      chunk2000_sufficient: oldYes,
      chunk600_sufficient: newYes,
      rate_2000: +(oldYes / ok.length).toFixed(4),
      rate_600: +(newYes / ok.length).toFixed(4),
      delta_points: +(((newYes - oldYes) / ok.length) * 100).toFixed(1),
      flipped_up: up.length,
      flipped_down: down.length,
      flipped_up_examples: up.slice(0, 5).map((r) => ({ q: r.q.slice(0, 70), why: r.neu.reasoning })),
      flipped_down_examples: down.slice(0, 5).map((r) => ({ q: r.q.slice(0, 70), why: r.neu.reasoning })),
      recorded_agreement_with_2000_arm: +(
        ok.filter((r) => r.recorded === r.old.sufficient).length / ok.length
      ).toFixed(4),
    },
    null,
    2,
  ),
);
console.log('(read-only: nothing written)');
