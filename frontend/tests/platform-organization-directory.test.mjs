import test from "node:test";
import assert from "node:assert/strict";
import loader from "./recording-loader.cjs";

const { load } = loader;
const query = { search: "", coverage: "all", sort: "name", direction: "asc", page: 1, perPage: 10 };
function apiWithResponse(response) {
  const seen = [];
  const { listPlatformOrganizationDirectory } = load("src/lib/api/platformDirectory.ts", {
    "./helpers": { leaderFetch: async (url, options) => { seen.push({ url, options }); return response; } },
  });
  return { listPlatformOrganizationDirectory, seen };
}

test("uses server-supplied page and search-wide facets, forwarding the abort signal", async () => {
  const payload = { organizations: [{ id: 9, name: "Finance", code: "100%-A" }], directory: {
    page: 2, per_page: 25, last_page: 3, total: 60, search_total: 72, coverage_counts: { overdue: 60 },
  } };
  const { listPlatformOrganizationDirectory, seen } = apiWithResponse(payload);
  const controller = new AbortController();
  const result = await listPlatformOrganizationDirectory({
    search: "100% & risk", coverage: "overdue", sort: "tier", direction: "desc", page: 2, perPage: 25,
  }, controller.signal);
  assert.strictEqual(result, payload);
  assert.strictEqual(seen[0].options.signal, controller.signal);
  const url = new URL(seen[0].url, "https://synthetic.test");
  assert.equal(url.pathname, "/api/platform/organizations");
  assert.deepEqual(Object.fromEntries(url.searchParams), {
    directory: "1", search: "100% & risk", coverage: "overdue", sort: "tier", direction: "desc", page: "2", per_page: "25",
  });
});

test("old backend response keeps search, ordering, facet counts and paging usable", async () => {
  const rows = Array.from({ length: 12 }, (_, i) => ({
    id: 12 - i, name: "Same name", code: `MATCH-${i}`, billing_coverage: { status: "paid" },
  }));
  rows.push({ id: 13, name: "Matching overdue", code: "z-13", billing_coverage: { status: "overdue" } });
  rows.push({ id: 14, name: "Other", code: "not-a-match-outside", billing_coverage: { status: "overdue" } });
  const { listPlatformOrganizationDirectory } = apiWithResponse({ organizations: rows });
  const overdue = await listPlatformOrganizationDirectory({ ...query, search: "match", coverage: "overdue" });
  assert.deepEqual(Array.from(overdue.organizations, (row) => row.id), [13, 14]);
  assert.equal(overdue.directory.search_total, 14);
  assert.equal(overdue.directory.coverage_counts.paid, 12);
  const page = await listPlatformOrganizationDirectory({ ...query, search: "MATCH-", coverage: "paid", page: 2 });
  assert.deepEqual(Array.from(page.organizations, (row) => row.id), [11, 12]);
  assert.equal(page.directory.last_page, 2);
  assert.equal(page.directory.total, 12);
  assert.equal(rows[0].id, 12, "fallback does not mutate the raw response");
});

test("old backend with missing coverage never treats it as unpaid", async () => {
  const { listPlatformOrganizationDirectory } = apiWithResponse({ organizations: [
    { id: 1, name: "100% agency", code: "percentage" }, { id: 2, name: "1000 agency", code: "numeric" },
  ] });
  const empty = await listPlatformOrganizationDirectory({ ...query, search: "100%", coverage: "no_payment" });
  assert.equal(empty.organizations.length, 0);
  assert.equal(empty.directory.search_total, 1);
  assert.equal(empty.directory.coverage_counts.unavailable, 1);
  const cleared = await listPlatformOrganizationDirectory(query);
  assert.equal(cleared.directory.total, 2);
});

test("a slower superseded search cannot replace current results; errors can be retried", async () => {
  const slots = [];
  const requests = [];
  let cursor;
  const hooks = {
    useState(initial) {
      const index = cursor++;
      if (!(index in slots)) slots[index] = initial;
      return [slots[index], (next) => { slots[index] = typeof next === "function" ? next(slots[index]) : next; }];
    },
    useEffect(effect, deps) {
      const index = cursor++;
      if (!slots[index] || deps.some((dep, i) => dep !== slots[index].deps[i])) {
        slots[index]?.cleanup();
        slots[index] = { deps, cleanup: effect() };
      }
    },
  };
  const { useOrganizationDirectory: renderDirectoryHook } = load("src/components/platform/useOrganizationDirectory.ts", {
    react: hooks,
    "@/lib/api/client": { ApiError: class extends Error {} },
    "@/lib/api/platformDirectory": {
      listPlatformOrganizationDirectory(criteria, signal) {
        return new Promise((resolve, reject) => requests.push({ criteria, signal, resolve, reject }));
      },
    },
  });
  const render = () => { cursor = 0; return renderDirectoryHook(); };
  const current = render();
  assert.equal(current.loading, true);
  current.changePage(2);
  render().changeCriteria({ search: "awaiting" });
  render().changeCriteria({ search: "new" });
  assert.equal(render().query.page, 1);
  assert.deepEqual(requests.map(({ criteria, signal }) => [criteria.page, criteria.search, signal.aborted]), [
    [1, "", true], [2, "", true], [1, "awaiting", true], [1, "new", false],
  ]);
  const newest = { organizations: [{ id: 3, name: "Newest search result" }], directory: { total: 1 } };
  requests[3].resolve(newest);
  await new Promise(setImmediate);
  assert.strictEqual(render().result, newest);
  requests[1].reject(new Error("Superseded"));
  requests[2].resolve({ organizations: [{ id: 2, name: "Superseded" }] });
  await new Promise(setImmediate);
  assert.strictEqual(render().result, newest);
  assert.equal(render().error, undefined);

  render().changeCriteria({ search: "retry this" });
  assert.equal(render().result, undefined);
  requests[4].reject(new Error("Test network error"));
  await new Promise(setImmediate);
  assert.match(render().error, /Unable to load/);
  render().refresh();
  assert.equal(render().loading, true);
  assert.equal(requests[5].criteria.search, "retry this");
  requests[5].resolve({ organizations: [], directory: { total: 0 } });
  await new Promise(setImmediate);
  assert.equal(render().result.directory.total, 0);
  assert.equal(render().error, undefined);
});
