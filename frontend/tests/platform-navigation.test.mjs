import assert from 'node:assert/strict';
import { test } from 'node:test';
import loader from './recording-loader.cjs';

const { load } = loader;

const destinations = [
  ['/platform/organizations', 'Organizations', 'Orgs', 'Orgs (Organizations)'],
  ['/platform/sharing-groups', 'Sharing Groups', 'Groups', 'Sharing Groups'],
  ['/platform/usage-analytics', 'Usage Analytics', 'Usage', 'Usage Analytics'],
  ['/platform/balance-provider', 'Balance Provider', 'Balance', 'Balance Provider'],
  ['/platform/support-tickets', 'Support Tickets', 'Support', 'Support Tickets'],
];

function renderNavigation(pathname, placement) {
  const Navigation = load('src/components/platform/PlatformNavigation.tsx', {
    '@/icons': { GroupIcon: 'svg', PieChartIcon: 'svg', DollarLineIcon: 'svg' },
    'next/link': { default: 'a' },
    'next/navigation': { usePathname: () => pathname },
  }).default;
  return Navigation({ placement });
}

function textOf(node) {
  if (typeof node === 'string') return node;
  if (Array.isArray(node)) return node.map(textOf).join('');
  if (!node?.props || node.props['aria-hidden']) return '';
  return textOf(node.props.children);
}

for (const placement of ['bottom', 'sidebar']) {
  test(`${placement}: all five sections, including Support, remain direct links`, () => {
    const nav = renderNavigation('/platform/organizations', placement);
    assert.equal(nav.type, 'nav');
    assert.equal(nav.props['aria-label'], 'Primary');
    assert.deepEqual(
      nav.props.children.map((link) => {
        const visibleLabel = textOf(link.props.children);
        assert.equal(link.type, 'a');
        return [link.props.href, visibleLabel, link.props['aria-label'] ?? visibleLabel];
      }),
      destinations.map(([href, full, short, accessible]) =>
        placement === 'bottom' ? [href, short, accessible] : [href, full, full],
      ),
    );
  });

  test(`${placement}: exact page and nested section announce the correct current state`, () => {
    const active = (path) => renderNavigation(path, placement).props.children
      .filter((link) => link.props['aria-current'])
      .map((link) => [link.props.href, link.props['aria-current']]);

    assert.deepEqual(active('/platform/organizations'), [['/platform/organizations', 'page']]);
    assert.deepEqual(active('/platform/organizations/'), [['/platform/organizations', 'page']]);
    assert.deepEqual(active('/platform/organizations/42'), [['/platform/organizations', 'location']]);
    assert.deepEqual(active('/platform/organizations/expiry-preview'), [['/platform/organizations', 'location']]);
    assert.deepEqual(active('/platform/support-tickets/21'), [['/platform/support-tickets', 'location']]);
    assert.deepEqual(active('/platform/organizations-old'), []);
    assert.deepEqual(active('/platform/login'), []);
  });
}
