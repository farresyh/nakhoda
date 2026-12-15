import { test } from 'node:test';
import assert from 'node:assert/strict';
import loader from './recording-loader.cjs';

test('practice action matches the objection pillar in Malay or English only', () => {
  const { isObjectionPillar } = loader.load('src/lib/roleplay/practice.ts');
  for (const label of ['Pengendalian Bantahan', 'Bantahan (Objections)', 'Objection Handling', 'objection_handling']) {
    assert.equal(isObjectionPillar(label), true);
  }
  for (const label of ['Penerokaan Masalah', 'Pembentangan Pelan', 'Penutupan', null, { issue: 'bantahan' }]) {
    assert.equal(isObjectionPillar(label), false);
  }
});

test('preview is read-only; start serializes only the confirmed key and difficulty', async () => {
  const calls = [];
  const { listRoleplayPracticePresets, startRoleplayPractice } = loader.load('src/lib/api/roleplayPractice.ts', {
    './helpers': {
      leaderFetch: async (path, options) => {
        calls.push([path, options]);
        return options.method === 'POST' ? { roleplay_session: { id: 81 } } : { presets: [{ key: 'needs_time_v1' }] };
      },
    },
  });
  const { signal } = new AbortController();
  assert.deepEqual(await listRoleplayPracticePresets(signal), [{ key: 'needs_time_v1' }]);
  assert.deepEqual(calls, [['/api/roleplay-practice-presets', { signal }]]);
  assert.equal((await startRoleplayPractice('needs_time_v1', 'hard', { quote: 'private synthetic text' })).id, 81);
  assert.deepEqual(calls[1], ['/api/roleplay-sessions/practice', {
    method: 'POST', body: '{"preset":"needs_time_v1","difficulty":"hard"}',
  }]);
});
