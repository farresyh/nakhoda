import assert from "node:assert/strict";
import { test } from "node:test";
import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import loader from "./recording-loader.cjs";

const { load } = loader;
class ApiError extends Error {
  constructor(status) {
    super("Fixture error without a UI-safe message");
    this.status = status;
  }
}

const row = {
  id: 25, name: "Fixture Agency", code: "FX-25", status: "candidate", reason: "paid_coverage_ended",
  paid_through: "2026-12-01", next_period_start: null,
};
const counts = { candidate: 26, review: 2, already_suspended: 1, in_grace: 1, covered: 1, not_applicable: 1 };
const result = { as_of: "2026-12-13", grace_days: 7, counts, page: 2, last_page: 2, total: 26, items: [row] };

function apiWith(response) {
  const calls = [];
  const api = load("src/lib/api/platformExpiryPreview.ts", {
    "./helpers": { leaderFetch: async (url, options) => { calls.push({ url, options }); return response; } },
  });
  return { ...api, calls };
}

test("expiry preview only performs an uncached same-origin GET and forwards cancellation", async () => {
  const api = apiWith({ ...result, items: [{ ...row, receipt_path: "synthetic-should-not-pass" }] });
  const { signal } = new AbortController();
  const read = await api.getPaidExpiryPreview({ graceDays: 7, page: 2, filter: "candidate" }, signal);
  assert.deepEqual(api.calls, [{
    url: "/api/platform/subscription-expiry-preview?grace_days=7&page=2&filter=candidate",
    options: { method: "GET", cache: "no-store", signal },
  }]);
  assert.equal(read.counts.review, 2);
  assert.equal(read.items[0].next_period_start, null);
  assert.equal("receipt_path" in read.items[0], false);
});

test("missing counts, wrong grace or invalid dates cannot render as zero candidates", async () => {
  for (const incomplete of [{ ...result, counts: { candidate: 0 } }, { ...result, grace_days: 3 }, { ...result, as_of: "12/13/2026" }]) {
    const api = apiWith(incomplete);
    await assert.rejects(api.getPaidExpiryPreview({ graceDays: 7, page: 2, filter: "candidate" }), /Invalid expiry preview/);
  }
});

function mountPreview() {
  const state = [];
  const requests = [];
  let next;
  const hook = load("src/components/platform/usePaidExpiryPreview.ts", {
    react: {
      useState(initial) {
        const i = next++;
        if (!(i in state)) state[i] = initial;
        return [state[i], (update) => { state[i] = typeof update === "function" ? update(state[i]) : update; }];
      },
      useEffect(effect, deps) {
        const i = next++;
        if (!state[i] || deps.some((dependency, index) => dependency !== state[i].deps[index])) {
          state[i]?.cleanup();
          state[i] = { deps, cleanup: effect() };
        }
      },
    },
    "@/lib/api/client": { ApiError },
    "@/lib/api/platformExpiryPreview": {
      getPaidExpiryPreview(query, signal) {
        return new Promise((resolve, reject) => requests.push({ query, signal, resolve, reject }));
      },
    },
  }).usePaidExpiryPreview;
  return { requests, render: () => { next = 0; return hook(); } };
}

test("filter and grace reset to page one; outdated requests and their failures cannot overwrite the active simulation", async () => {
  const { requests, render } = mountPreview();
  assert.equal(render().loading, true);
  assert.deepEqual({ ...requests[0].query }, { graceDays: 7, page: 1, filter: "all" });
  render().setPage(2);
  render().setFilter("review");
  render().setGraceDays(14);
  assert.deepEqual({ ...render().query }, { graceDays: 14, page: 1, filter: "review" });
  assert.deepEqual(requests.map(({ signal }) => signal.aborted), [true, true, true, false]);

  requests[3].resolve({ ...result, grace_days: 14 });
  await new Promise(setImmediate);
  requests[2].reject(new ApiError(404));
  requests[1].resolve({ ...result, grace_days: 7 });
  await new Promise(setImmediate);
  assert.equal(render().result.grace_days, 14);
  assert.equal(render().error, undefined);
  render().setPage(2);
  assert.equal(render().overview.grace_days, 14, "counts for the same grace remain visible while paging");
  render().setGraceDays(0);
  assert.equal(render().overview, undefined, "counts cannot carry over to a different simulation");
});

test("legacy 404 is distinct and retry requests only the same active simulation", async () => {
  const { requests, render } = mountPreview();
  render();
  requests[0].reject(new ApiError(404));
  await new Promise(setImmediate);
  assert.equal(render().error, "not_available");
  assert.equal(render().overview, undefined);
  render().retry();
  assert.equal(render().loading, true);
  assert.deepEqual({ ...requests[1].query }, { graceDays: 7, page: 1, filter: "all" });
  requests[1].reject(new ApiError(503));
  await new Promise(setImmediate);
  assert.equal(render().error, "failed");
});

function markup(state) {
  const api = apiWith(result);
  const Badge = load("src/components/ui/badge/Badge.tsx");
  const { BillingDate } = load("src/components/platform/BillingCoverageBadge.tsx", {
    "@/components/ui/badge/Badge": Badge,
  });
  const Component = load("src/components/platform/PlatformPaidExpiryPreview.tsx", {
    "next/link": { default: "a" },
    "@/components/form/Label": { default: "label" },
    "@/components/ui/badge/Badge": Badge,
    "@/components/ui/button/Button": { default: ({ children, onClick, disabled }) => createElement("button", { onClick, disabled }, children) },
    "@/lib/api/platformExpiryPreview": api,
    "./BillingCoverageBadge": { BillingDate },
    "./usePaidExpiryPreview": { usePaidExpiryPreview: () => ({
      query: { graceDays: 7, page: 2, filter: "candidate" },
      setGraceDays() {}, setFilter() {}, setPage() {}, retry() {}, ...state,
    }) },
  }).default;
  return renderToStaticMarkup(createElement(Component));
}

test("results explain their source, show priority counts and link to the existing organization", () => {
  const html = markup({ overview: result, result });
  assert.match(html, /Read-only simulation/);
  assert.match(html, /pending or off-platform payments and renewals/);
  assert.match(html, /does not suspend accounts or change subscriptions/);
  assert.match(html, /not an adopted billing policy/);
  assert.match(html, /<time dateTime="2026-12-13">13 Dec 2026<\/time> \(Malaysia time\)/i);
  assert.match(html, /Possible expiry \(26\)/);
  assert.match(html, /Needs review \(2\)/);
  assert.match(html, /showing 26–26 of 26/i);
  assert.match(html, /href="\/platform\/organizations\/25"[^>]+>Fixture Agency/);
  assert.match(html, /Recorded paid coverage ended beyond the selected grace period/);
  assert.match(html, /Not recorded/);
  assert.doesNotMatch(html, /Void payment|Suspend now|Send reminder|Download CSV/i);
});

test("loading, empty and old-API states are clear and never invent results", () => {
  assert.match(markup({ loading: true }), /Loading expiry preview/);
  const missing = markup({ error: "not_available" });
  assert.match(missing, /current server doesn’t have this preview yet/);
  assert.match(missing, /Retry/);
  assert.doesNotMatch(missing, /\(0\)|Fixture Agency/);
  assert.match(markup({ result: { ...result, items: [], total: 0 } }), /No organizations match this filter/);
});

test("already-suspended status does not assert that an operator suspended access", () => {
  const already = { ...row, status: "already_suspended", reason: "access_inactive" };
  const html = markup({ result: { ...result, items: [already] } });
  assert.match(html, /Access is already inactive\. This preview doesn’t show why/);
  assert.doesNotMatch(html, /manually suspended/i);
  const futureReason = markup({ result: { ...result, items: [{ ...row, reason: "new_reason" }] } });
  assert.match(futureReason, /Review the recorded payments to confirm this result/);
});
