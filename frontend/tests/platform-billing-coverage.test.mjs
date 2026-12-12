import test from 'node:test';
import assert from 'node:assert/strict';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import loader from './recording-loader.cjs';
const { load } = loader;

const { default: BillingCoverageBadge } = load('src/components/platform/BillingCoverageBadge.tsx', {
  '@/components/ui/badge/Badge': load('src/components/ui/badge/Badge.tsx'),
});

function coverage(status, details = {}) {
  return { status, paid_through: null, next_period_start: null, trial_ends_on: null, ...details };
}

function render(data) {
  return renderToStaticMarkup(createElement(BillingCoverageBadge, { coverage: data }));
}

test('coverage end stays on the supplied Malaysia calendar day and Due soon carries its date', () => {
  const markup = render(coverage('due_soon', { paid_through: '2026-09-01' }));
  assert.match(markup, /Due soon/);
  assert.match(markup, /Paid through <time datetime="2026-09-01">1 Sept? 2026<\/time>/i);
});

test('a future payment and a gap do not appear as current green coverage', () => {
  const scheduled = render(coverage('upcoming', { next_period_start: '2026-09-01' }));
  assert.match(scheduled, /Scheduled/);
  assert.match(scheduled, /Next paid period starts /);
  assert.doesNotMatch(scheduled, /bg-success-50|Paid through/);

  const futureGap = render(coverage('paid', { paid_through: '2026-09-01', next_period_start: '2026-09-04' }));
  assert.match(futureGap, /Paid through/);
  assert.match(futureGap, /Gap before paid period on /);
  assert.match(futureGap, /bg-warning-50/);
  assert.doesNotMatch(futureGap, /bg-success-50/);
});

test('missing API coverage stays unavailable instead of being reported unpaid', () => {
  const markup = render(undefined);
  assert.match(markup, /Coverage unavailable/);
  assert.doesNotMatch(markup, /No payment recorded|Overdue/);
});
