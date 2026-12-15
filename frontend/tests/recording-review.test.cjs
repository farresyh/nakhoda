const { test } = require('node:test');
const assert = require('node:assert/strict');
const { load } = require('./recording-loader.cjs');
const ready = { id: 4, status: 'ready_for_review', analysis_version: 2, transcript: 'Synthetic', analysis_summary: null, analysis_moments: null, error_message: null, label: null };

// Exercise the real component's event handlers and element props with a tiny
// hook-state adapter; no DOM renderer, browser, network, environment or AI.
function componentHarness(options = {}) {
  const states = [options.recording ?? ready, false, null, 'Synthetic', false, false, null, null];
  const refs = [];
  let stateIndex = 0, refIndex = 0;
  const calls = { run: [], refresh: 0 };
  const React = {
    useState(initial) { const index = stateIndex++; if (!(index in states)) states[index] = initial; return [states[index], value => { states[index] = value; }]; },
    useRef(initial) { const index = refIndex++; refs[index] ??= { current: initial }; return refs[index]; },
    useCallback(callback) { return callback; },
    useEffect() {},
  };
  const component = load('src/components/roleplay/RecordingAnalysisDetailClient.tsx', {
    react: React,
    'next/link': { default: 'a' },
    "./ObjectionPracticeDialog": { default: "practice-dialog" },
    '@/components/ui/badge/Badge': { default: 'span' },
    '@/components/ui/button/Button': { default: 'button' },
    '@/components/form/input/TextArea': { default: 'textarea' },
    '@/lib/api': {
      ApiError: class extends Error {},
      getRecordingAnalysis: async () => { calls.refresh++; return options.refreshed ?? ready; },
      updateRecordingTranscript: async () => ready,
      runRecordingAnalysis: async (...args) => { calls.run.push(args); if (options.runError) throw options.runError; return { recording_analysis: ready }; },
    },
  }).default;
  function render() { stateIndex = 0; refIndex = 0; return component({ recordingId: 4 }); }
  return { render, calls };
}
function nodes(tree) {
  if (!tree || typeof tree !== 'object') return [];
  return [tree, ...[tree.props?.children].flat(Infinity).flatMap(nodes)];
}
function text(tree) { return JSON.stringify(tree); }
function analyzeButton(tree) { return nodes(tree).find(node => node.type === 'button' && text(node).includes('Mula Analisis Jualan')); }

test('review screen displays backend uncertainty warning', () => {
  const h = componentHarness({ recording: { ...ready, error_message: 'Outcome unknown. Review before starting again.' } });
  assert.match(text(h.render()), /Outcome unknown/);
});

test('analysis failure refreshes backend status and keeps visible action warning', async () => {
  const h = componentHarness({ runError: new Error('Synthetic failure'), refreshed: { ...ready, status: 'analyzing' } });
  await analyzeButton(h.render()).props.onClick();
  assert.equal(h.calls.refresh, 1);
  const tree = h.render();
  assert.match(text(tree), /Unable to run analysis/);
  assert.match(text(tree), /Analyzing/);
});

test('same-tick duplicate Analyze clicks send one UUID/version claim', async () => {
  const h = componentHarness();
  const click = analyzeButton(h.render()).props.onClick;
  await Promise.all([click(), click()]);
  assert.equal(h.calls.run.length, 1);
  const [id, identity] = h.calls.run[0];
  assert.equal(id, 4);
  assert.equal(identity.expected_version, 2);
  assert.match(identity.attempt_token, /^[0-9a-f-]{36}$/i);
});

test('while Analyze is pending, transcript controls cannot start a competing save', async () => {
  const h = componentHarness();
  const pending = analyzeButton(h.render()).props.onClick();
  const tree = h.render();
  assert.equal(nodes(tree).find(n => n.type === 'textarea').props.disabled, true);
  assert.equal(nodes(tree).find(n => n.type === 'button' && text(n).includes('Simpan Perubahan')).props.disabled, true);
  await pending;
});
