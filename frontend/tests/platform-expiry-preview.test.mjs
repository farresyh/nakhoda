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
  paid_through: "2026-12-12", next_period_start: null,
};
const counts = { candidate: 26, review: 2, already_suspended: 1, in_grace: 0, covered: 1, not_applicable: 1 };
const result = { as_of: "2026-12-13", grace_days: 0, counts, page: 2, last_page: 2, total: 26, items: [row] };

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
  const read = await api.getPaidExpiryPreview({ graceDays: 0, page: 2, filter: "candidate" }, signal);
  assert.deepEqual(api.calls, [{
    url: "/api/platform/subscription-expiry-preview?grace_days=0&page=2&filter=candidate",
    options: { method: "GET", cache: "no-store", signal },
  }]);
  assert.equal(read.counts.review, 2);
  assert.equal(read.items[0].next_period_start, null);
  assert.equal("receipt_path" in read.items[0], false);
});

test("wrong grace, missing counts, invalid dates or implied grace fail closed", async () => {
  for (const incomplete of [
    { ...result, counts: { candidate: 0 } },
    { ...result, grace_days: 7 },
    { ...result, as_of: "12/13/2026" },
    { ...result, counts: { ...counts, in_grace: 1 } },
    { ...result, items: [{ ...row, status: "in_grace" }] },
  ]) {
    const api = apiWith(incomplete);
    await assert.rejects(api.getPaidExpiryPreview({ graceDays: 0, page: 2, filter: "candidate" }), /Invalid expiry preview/);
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

test("the first request uses zero grace, filters reset the page, and old responses never overwrite current results", async () => {
  const { requests, render } = mountPreview();
  assert.equal(render().loading, true);
  assert.deepEqual({ ...requests[0].query }, { graceDays: 0, page: 1, filter: "all" });
  render().setPage(2);
  render().setFilter("review");
  render().setFilter("candidate");
  assert.deepEqual({ ...render().query }, { graceDays: 0, page: 1, filter: "candidate" });
  assert.deepEqual(requests.map(({ signal }) => signal.aborted), [true, true, true, false]);

  requests[3].resolve({ ...result, page: 1 });
  await new Promise(setImmediate);
  requests[2].reject(new ApiError(404));
  requests[1].resolve({ ...result, page: 2 });
  await new Promise(setImmediate);
  assert.equal(render().result.page, 1);
  assert.equal(render().error, undefined);
  render().setPage(2);
  assert.equal(render().overview.counts.candidate, 26, "whole-cohort counts remain visible while paging");
  assert.equal(render().loading, true);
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
  assert.deepEqual({ ...requests[1].query }, { graceDays: 0, page: 1, filter: "all" });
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
      query: { graceDays: 0, page: 2, filter: "candidate" },
      setFilter() {}, setPage() {}, retry() {}, ...state,
    }) },
  }).default;
  return renderToStaticMarkup(createElement(Component));
}

test("results explain their source, show priority counts and link to the existing organization", () => {
  const html = markup({ overview: result, result });
  assert.match(html, /Read-only preview · No grace period/);
  assert.match(html, /coverage includes the recorded end date/i);
  assert.match(html, /13 December is the first possible expiry day in Malaysia/);
  assert.match(html, /pending or off-platform payments and renewals/);
  assert.match(html, /does not suspend or reactivate accounts or change subscriptions/);
  assert.doesNotMatch(html, /Simulated grace period|Within grace/);
  assert.match(html, /<time dateTime="2026-12-13">13 Dec 2026<\/time> \(Malaysia time\)/i);
  assert.match(html, /Possible expiry \(26\)/);
  assert.match(html, /Needs review \(2\)/);
  assert.match(html, /showing 26–26 of 26/i);
  assert.match(html, /href="\/platform\/organizations\/25"[^>]+>Fixture Agency/);
  assert.match(html, /Recorded paid coverage has ended and no renewal covers this date/);
  assert.match(html, /Not recorded/);
  assert.doesNotMatch(html, /Void payment|Suspend now|Send reminder|Download CSV/i);
});

test("loading, empty and old-API states are clear and never invent results", () => {
  assert.match(markup({ loading: true }), /Loading expiry preview/);
  const missing = markup({ error: "not_available" });
  assert.match(missing, /current server doesn’t have this preview yet/);
  assert.match(missing, /Retry/);
  assert.doesNotMatch(missing, /\(0\)|Fixture Agency/);
  assert.match(markup({ result: { ...result, items: [], total: 0 } }), /No organizations match this preview filter/);
});

test("already-suspended status does not assert that an operator suspended access", () => {
  const already = { ...row, status: "already_suspended", reason: "access_inactive" };
  const html = markup({ result: { ...result, items: [already] } });
  assert.match(html, /Access is already inactive\. This preview doesn’t show why/);
  assert.doesNotMatch(html, /manually suspended/i);
  const futureReason = markup({ result: { ...result, items: [{ ...row, reason: "new_reason" }] } });
  assert.match(futureReason, /Review the recorded payments to confirm this result/);
});

test("recorded future coverage gaps display their start date, and deliberate access overrides remain review", () => {
  const gap = { ...row, reason: "coverage_gap", next_period_start: "2026-12-15" };
  const override = { ...row, id: 26, status: "review", reason: "manual_access_override" };
  const html = markup({ result: { ...result, items: [gap, override] } });
  assert.match(html, /This date is not covered\. A later paid period is already recorded/);
  assert.match(html, /<time dateTime="2026-12-15">15 Dec 2026<\/time>/i);
  assert.match(html, /Access was deliberately restored for this expired coverage period\. Review before changing access/);
});
