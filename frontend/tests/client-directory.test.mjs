import assert from "node:assert/strict";
import test from "node:test";
import loader from "./recording-loader.cjs";

const { load } = loader;
const plainQuery = { search: "", policy: "", payment: "", sort: "date", direction: "desc", page: 1, perPage: 10 };
class ApiError extends Error {
  constructor(status, message = "Unavailable") {
    super(message);
    this.status = status;
  }
}

function clients(leaderFetch) {
  return load("src/lib/api/clients.ts", { "./client": { ApiError }, "./helpers": { leaderFetch } });
}

test("the directory uses server pages, sends only namespaced filters, and forwards cancellation", async () => {
  const response = { client_records: [{ id: 9 }], directory: { page: 2, total: 21, last_page: 3, per_page: 10 } };
  const sent = [];
  const { listClientDirectory } = clients(async (path, options) => { sent.push({ path, options }); return response; });
  const controller = new AbortController();
  const page = await listClientDirectory({ ...plainQuery, search: " 0% & ", policy: "inforce", payment: "done", page: 2 }, controller.signal);
  assert.strictEqual(page, response);
  assert.strictEqual(sent[0].options.signal, controller.signal);
  const { pathname, searchParams } = new URL(sent[0].path, "https://synthetic.test");
  assert.equal(pathname, "/api/client-records");
  assert.equal(searchParams.get("directory"), "1");
  assert.equal(searchParams.get("page"), "2");
  assert.equal(searchParams.get("filter[search]"), "0% &");
  assert.equal(searchParams.get("filter[policy_status]"), "inforce");
  assert.equal(searchParams.get("filter[payment_status]"), "done");
  assert.equal(searchParams.get("search"), null);
});

test("an older unpaged backend still supports literal search, filtering, global sort and bounded mobile pages", async () => {
  const rows = Array.from({ length: 25 }, (_, i) => ({
    id: i + 1,
    client_name: i % 2 ? "QA 0% match" : "Not a match",
    policy_status: "inforce",
    monthly_sen: i === 1 ? null : 1000 + i,
  }));
  const { listClientDirectory } = clients(async () => ({ client_records: rows }));
  const query = { ...plainQuery, search: "0% MATCH", policy: "inforce", sort: "monthly_sen", direction: "asc" };
  const first = await listClientDirectory(query);
  assert.equal(first.client_records.length, 10);
  assert.deepEqual(first.client_records.map(({ id }) => id), [4, 6, 8, 10, 12, 14, 16, 18, 20, 22]);
  const second = await listClientDirectory({ ...query, page: 2 });
  assert.equal(second.directory.total, 12);
  assert.equal(second.directory.last_page, 2);
  assert.deepEqual(second.client_records.map(({ id }) => id), [24, 2]);
});

test("import preview sends unique mapped IDs only in bounded POST batches", async () => {
  const calls = [];
  const { findClientImportMatches } = clients(async (url, options) => {
    calls.push({ url, ...options, ids: JSON.parse(options.body).ic_numbers });
    return { matches: [] };
  });
  assert.deepEqual(await findClientImportMatches([], 3), []);
  assert.equal(calls.length, 0);
  const ctrl = new AbortController();
  const ids = Array.from({ length: 501 }, (_, i) => `QA-${i}`);
  await findClientImportMatches([...ids, " QA-0 ", ""], 3, ctrl.signal);
  assert.deepEqual(calls.map((call) => call.ids.length), [500, 1]);
  assert.equal(calls[0].ids[0], "QA-0");
  assert.equal(calls[1].ids[0], "QA-500");
  for (const call of calls) {
    assert.equal(call.url, "/api/client-records/import/preview");
    assert.equal(call.method, "POST");
    assert.equal(call.signal, ctrl.signal);
  }
});

test("a missing preview route falls back to the explicit legacy read, preferring only the caller's own match", async () => {
  const calls = [];
  const { findClientImportMatches } = clients(async (path) => {
    calls.push(path);
    if (path.endsWith("/preview")) throw new ApiError(404);
    return { client_records: [
      { id: 11, created_by: 5, ic_number: "QA-X", client_name: "Someone else", phone_number: "QA-other" },
      { id: 3, created_by: 3, ic_number: " QA-X ", client_name: "My record", phone_number: "not needed" },
      { id: 13, created_by: 3, ic_number: "QA-Y", client_name: "Unrelated" },
    ] };
  });
  assert.deepEqual(await findClientImportMatches(["QA-X"], 3), [
    { id: 3, created_by: 3, ic_number: "QA-X", client_name: "My record" },
  ]);
  assert.deepEqual(calls, ["/api/client-records/import/preview", "/api/client-records"]);
});

test("a real preview failure must not misclassify duplicates as new or trigger a full read", async () => {
  let requests = 0;
  const poor = new ApiError(503);
  const { findClientImportMatches } = clients(async () => { requests++; throw poor; });
  await assert.rejects(findClientImportMatches(["QA-X"], 3), poor);
  assert.equal(requests, 1);
});

test("the import classifier looks up only the effective IC column, not unmapped client data", () => {
  const { collectImportIdentifiers, importIdentityColumn, classifyRows, applyMode } = load("src/lib/clientImport/classify.ts");
  const headers = ["Client Name", "Date", "IC", "Notes"];
  const mapping = { 0: "client_name", 1: "date", 2: "ic_number", 3: "ignore" };
  const rows = [
    ["First", "2026-12-13", " 0 ", "this is not an identifier"],
    ["Second", "2026-12-13", "0", "other text"],
    ["Third", "2026-12-13", "", "skip"],
  ];
  assert.deepEqual(collectImportIdentifiers(rows, importIdentityColumn(mapping)), ["0"]);
  const matches = [{ id: 701, created_by: 3, client_name: "Off-page", ic_number: "0" }];
  const preview = classifyRows(headers, rows, mapping, matches, 3);
  assert.equal(preview.duplicateCount, 2);
  assert.equal(preview.newCount, 1);
  assert.deepEqual(applyMode(preview, "overwrite").update.map(({ id, input }) => [id, input.client_name]), [[701, "Second"]]);
  assert.equal(applyMode(preview, "skip_duplicates").duplicatesSkipped, 2);
});

function hookHarness() {
  let cursor = 0;
  const slots = [];
  const hooks = {
    useState(initial) {
      const index = cursor++;
      if (!(index in slots)) slots[index] = typeof initial === "function" ? initial() : initial;
      return [slots[index], (next) => { slots[index] = typeof next === "function" ? next(slots[index]) : next; }];
    },
    useEffect(effect, deps) {
      const index = cursor++;
      if (!slots[index] || deps.some((dep, i) => dep !== slots[index].deps[i])) {
        slots[index]?.cleanup?.();
        slots[index] = { deps, cleanup: effect() };
      }
    },
  };
  return {
    hooks,
    render(target, ...args) { cursor = 0; return target(...args); },
    close() { slots.forEach((slot) => slot?.cleanup?.()); },
  };
}

test("superseded directory requests cannot overwrite a new search, and an empty last page is recovered", async (t) => {
  t.mock.timers.enable({ apis: ["setTimeout"] });
  const h = hookHarness();
  const requests = [];
  const { useClientDirectory } = load("src/components/client-tracker/useClientDirectory.ts", {
    react: h.hooks,
    "@/lib/api/client": { ApiError },
    "@/lib/api/clients": {
      listClientDirectory(criteria, signal) {
        return new Promise((resolve) => requests.push({ criteria, signal, resolve }));
      },
    },
  });
  const render = () => h.render(useClientDirectory);
  render();
  t.mock.timers.tick(1);
  render().changePage(2);
  render();
  t.mock.timers.tick(1);
  render().changeCriteria({ search: "0" });
  assert.equal(render().query.page, 1);
  t.mock.timers.tick(250);
  assert.deepEqual(requests.map((req) => req.signal.aborted), [true, true, false]);

  const answer = { client_records: [{ id: 1 }], directory: { page: 1, last_page: 1, total: 1 } };
  requests[2].resolve(answer);
  requests[1].resolve({ client_records: [{ id: 5 }], directory: { page: 2, last_page: 2, total: 20 } });
  await new Promise(setImmediate);
  assert.strictEqual(render().result, answer);

  render().changePage(2);
  render();
  t.mock.timers.tick(250);
  requests[3].resolve({ client_records: [], directory: { page: 2, last_page: 1, total: 1 } });
  await new Promise(setImmediate);
  assert.equal(render().query.page, 1);
  assert.equal(render().pending, true);
  h.close();
});

test("a duplicate check failure blocks preview until a fresh retry succeeds", async () => {
  const h = hookHarness();
  const requests = [];
  const { useClientImportMatches } = load("src/components/client-tracker/useClientImportMatches.ts", {
    react: h.hooks,
    "@/lib/api/clients": { findClientImportMatches: (...args) => new Promise((resolve, reject) => requests.push({ args, resolve, reject })) },
  });
  const ids = ["QA-X"];
  const render = () => h.render(useClientImportMatches, true, ids, 3);
  assert.equal(render().pending, true);
  requests[0].reject(new Error("test service unavailable"));
  await new Promise(setImmediate);
  assert.equal(render().matches, null);
  assert.match(render().error, /Retry the duplicate check/);
  render().retry();
  assert.equal(render().pending, true);
  assert.equal(requests[0].args[2].aborted, true);
  const matches = [{ id: 901, created_by: 3, ic_number: "QA-X", client_name: "Synthetic" }];
  requests[1].resolve(matches);
  await new Promise(setImmediate);
  assert.strictEqual(render().matches, matches);
  h.close();
});

function find(tree, selector) {
  if (Array.isArray(tree)) return tree.map((node) => find(node, selector)).find(Boolean);
  if (!tree?.props) return undefined;
  return selector(tree.props) ? tree : find(tree.props.children, selector);
}

test("Add Client reads today's Malaysia date even on an overnight tab", (t) => {
  t.mock.timers.enable({ apis: ["Date"], now: new Date("2026-12-13T00:30:00+08:00") });
  const h = hookHarness();
  const jsx = (type, props) => ({ type, props });
  const stubs = Object.fromEntries([
    "@/components/common/DataTableContainer", "@/components/ui/data-table/DataTable",
    "@/components/ui/badge/Badge", "@/components/ui/button/Button", "@/components/ui/modal",
    "@/components/form/Label", "@/components/form/input/InputField", "@/components/form/Select",
    "@/components/form/input/Radio", "@/components/common/IconActionButton", "@/components/common/ConfirmDialog",
    "./ClientImportModal", "./ClientDirectoryControls", "@/icons", "@/lib/api", "@/lib/api/clients",
  ].map((component) => [component, {}]));
  const { default: ClientTracker } = load("src/components/client-tracker/ClientTrackerManager.tsx", {
    ...stubs,
    react: h.hooks,
    "react/jsx-runtime": { jsx, jsxs: jsx },
    "@/context/AuthContext": { useAuth: () => ({ user: { id: 3, role: "agent" } }) },
    "@/hooks/useModal": { useModal: () => ({ isOpen: true, openModal() {}, closeModal() {} }) },
    "./useClientDirectory": { useClientDirectory: () => ({ query: plainQuery, pending: false }) },
    "@/icons": { PlusIcon: "svg" },
  });
  const render = () => h.render(ClientTracker);
  const open = () => find(render(), ({ children }) => children === "Add Client").props.onClick();
  const date = () => find(render(), ({ id }) => id === "client-date").props.value;
  open();
  assert.equal(date(), "2026-12-13");
  t.mock.timers.setTime(new Date("2026-12-14T15:00:00+08:00").valueOf());
  open();
  assert.equal(date(), "2026-12-14");
});
