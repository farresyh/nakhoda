import assert from "node:assert/strict";
import { test } from "node:test";
import loader from "./recording-loader.cjs";
const { load } = loader;

class ApiError extends Error {
  constructor(message, status, errors) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

const org = {
  id: 42, name: "Fixture Agency", code: "FIX", vertical: "insurance",
  status: "active", tier: "1", subscription_status: "active", trial_ends_at: null,
  knowledge_sharing_group_id: null, enabled_modules: [],
};
const user = { id: 19, name: "Fixture Agent", email: "fixture@example.test",
  role: "agent", status: "active", must_change_password: false };

function deferred() {
  let resolve;
  const pending = new Promise((done) => { resolve = done; });
  return { pending, resolve };
}

function textOf(node) {
  if (typeof node === "string" || typeof node === "number") return String(node);
  if (Array.isArray(node)) return node.map(textOf).join("");
  if (!node?.props || (node.type === "modal" && !node.props.isOpen)) return "";
  if (typeof node.type === "function") return textOf(node.type(node.props));
  return textOf(node.props.children);
}

function find(node, predicate) {
  if (Array.isArray(node)) return node.map((child) => find(child, predicate)).find(Boolean);
  if (!node?.props || (node.type === "modal" && !node.props.isOpen)) return undefined;
  if (predicate(node)) return node;
  return find(typeof node.type === "function" ? node.type(node.props) : node.props.children, predicate);
}

const apiModule = "src/lib/api/platformPayments.ts";
const localPaymentsApi = load(apiModule, {
  "./client": { ApiError },
  "./helpers": {},
});

const widgets = {
  "@/components/common/DataTableContainer": { default: "table-container" },
  "@/components/ui/data-table/DataTable": { Column: "column", DataTable: "data-table" },
  "@/components/ui/badge/Badge": { default: "badge" },
  "@/components/ui/button/Button": { default: "button" },
  "@/components/auth/CredentialDeliveryNotice": {
    default: load("src/components/auth/CredentialDeliveryNotice.tsx").default,
  },
  "@/components/ui/modal": { Modal: "modal" },
  "@/components/form/Label": { default: "label" },
  "@/components/form/input/InputField": { default: "input" },
  "@/components/form/input/FileInput": { default: "input" },
};

function fakeHooks() {
  const state = [];
  let cursor = 0;
  const effects = [];
  const react = {
    useState(initial) {
      const index = cursor++;
      if (!(index in state)) state[index] = typeof initial === "function" ? initial() : initial;
      return [state[index], (next) => {
        state[index] = typeof next === "function" ? next(state[index]) : next;
      }];
    },
    useRef(initial) {
      const index = cursor++;
      if (!(index in state)) state[index] = { current: initial };
      return state[index];
    },
    useEffect(effect, deps) {
      const index = cursor++;
      if (!state[index] || deps.some((item, i) => item !== state[index][i])) {
        state[index] = deps;
        effects.push(effect);
      }
    },
    useId() { return "test-dialog-" + cursor++; },
  };
  return {
    react,
    render(Component, props) {
      cursor = 0;
      let tree = Component(props);
      if (typeof tree.type === "function") tree = tree.type(tree.props);
      for (const effect of effects.splice(0)) effect();
      return tree;
    },
  };
}

async function mountDetail(api = {}) {
  const hooks = fakeHooks();
  const overrides = {
    ...widgets,
    react: hooks.react,
    "@/lib/api": {
      ApiError, FEATURE_MODULES: [{ key: "fixture", label: "Fixture feature" }],
      getPlatformOrganization: async () => org,
      listPlatformOrgUsers: async () => [user],
      listSharingGroups: async () => [{ id: 1, name: "Fixture sharing group" }],
      ...api,
    },
    "@/lib/api/platformPayments": {
      ...localPaymentsApi,
      listVersionedSubscriptionPayments: async () => [],
      ...api,
    },
    "./PlatformOrganizationsManager": { SubscriptionBadge: "subscription-badge" },
    "./SubscriptionReceiptDialog": { default: "receipt-editor" },
    "./SubscriptionPaymentCorrectionDialog": { default: "payment-editor" },
  };
  overrides["./SubscriptionPaymentHistory"] = load("src/components/platform/SubscriptionPaymentHistory.tsx", overrides);
  const Detail = load("src/components/platform/PlatformOrganizationDetailClient.tsx", overrides).default;
  const render = () => hooks.render(Detail, { organizationId: org.id });
  render();
  await new Promise(setImmediate);
  return render;
}

function mountCorrection(props, api = {}) {
  const hooks = fakeHooks();
  const Dialog = load("src/components/platform/SubscriptionPaymentCorrectionDialog.tsx", {
    ...widgets, react: hooks.react, "@/lib/api/client": { ApiError },
    "@/lib/api/platformPayments": { ...localPaymentsApi, ...api },
  }).default;
  return () => hooks.render(Dialog, {
    organizationId: org.id, organizationName: org.name,
    payment, mode: "correct", onSaved: async () => {}, onRefresh: async () => {}, onClose: () => {},
    ...props,
  });
}

function button(tree, label) {
  const result = find(tree, (node) => node.type === "button" && textOf(node) === label);
  assert.ok(result, `Expected a button: ${label}`);
  return result.props;
}

function dialog(tree) {
  const result = find(tree, (node) => node.type === "modal");
  assert.ok(result, "Expected a visible confirmation dialog");
  return result;
}

test("suspending an organization requires confirmation, and a pending action cannot repeat", async () => {
  const request = deferred();
  const ids = [];
  const render = await mountDetail({
    suspendPlatformOrganization(id) { ids.push(id); return request.pending; },
  });

  button(render(), "Suspend Account").onClick();
  assert.deepEqual(ids, []);
  assert.match(textOf(dialog(render())), /all users/);
  button(dialog(render()), "Cancel").onClick();
  assert.deepEqual(ids, []);
  assert.equal(find(render(), (node) => node.type === "modal"), undefined);

  button(render(), "Suspend Account").onClick();
  const confirm = button(dialog(render()), "Suspend Account").onClick;
  const result = confirm();
  confirm();
  assert.deepEqual(ids, [org.id]);
  assert.equal(button(dialog(render()), "Working…").disabled, true);
  assert.equal(button(dialog(render()), "Cancel").disabled, true);
  assert.equal(button(render(), "Suspend Account").disabled, true);
  request.resolve({ ...org, status: "inactive" });
  await result;
  assert.match(textOf(render()), /Organization suspended/);
  button(render(), "Reactivate Account");
});

test("an uncertain password reset is reported without exposing server text or inviting a repeat", async () => {
  let calls = 0;
  const render = await mountDetail({
    resetPlatformUserPassword() {
      calls++;
      throw new ApiError("internal-mailer.trace private-fixture", 503);
    },
  });

  button(render(), "Send reset link").onClick();
  assert.equal(calls, 0);
  assert.match(textOf(dialog(render())), /fixture@example.test/);
  await button(dialog(render()), "Send link").onClick();
  assert.equal(calls, 1);
  assert.doesNotMatch(textOf(render()), /private-fixture/);
  assert.equal(textOf(render()).split("The recipient may already have received a message").length - 1, 1);
  button(dialog(render()), "Close").onClick();
  assert.equal(button(render(), "Send reset link").disabled, true);
  assert.match(textOf(render()), /verify their inbox before/);
});

test("only a confirmed action reports link delivery and never displays a legacy secret", async () => {
  const privateFixture = "fixture-only-temporary-value";
  const render = await mountDetail({
    async resetPlatformUserPassword(id) {
      assert.equal(id, user.id);
      return { user: { ...user, must_change_password: true }, temporary_password: privateFixture,
        credential_delivery: { kind: "reset", status: "sent" } };
    },
  });
  assert.ok(!textOf(render()).includes(privateFixture));
  button(render(), "Send reset link").onClick();
  assert.ok(!textOf(dialog(render())).includes(privateFixture));
  await button(dialog(render()), "Send link").onClick();
  assert.match(textOf(dialog(render())), /one-time reset link was sent/);
  assert.ok(!textOf(dialog(render())).includes(privateFixture));
  button(dialog(render()), "Done").onClick();
  button(render(), "Send setup link");
});

const payment = {
  id: 17, period_start: "2026-09-01T00:00:00.000000Z", period_end: "2026-09-30T00:00:00.000000Z",
  amount: "210.50", receipt_path: "receipts/42/fixture.pdf", tier_at_payment: "1",
  recorded_by: 9, recorded_by_user: { id: 9, name: "Fixture Operator" },
  created_at: "2026-08-31T00:00:00.000000Z", revision: 2, voided_at: null, voided_by: null, audit_events: [],
};
const snapshot = {
  period_start: "2026-09-01", period_end: "2026-09-30", tier_at_payment: "1",
  revision: 2, voided_at: null, voided_by: null,
};
const voided = {
  ...payment, revision: 3, voided_at: "2026-10-02T03:20:00.000000Z", voided_by: 9,
  audit_events: [{
    id: 51, payment_revision: 3, actor_id: 9, actor: { id: 9, name: "Fixture Operator" }, action: "voided",
    reason: "Duplicate confirmation", before: snapshot,
    after: { ...snapshot, revision: 3, voided_at: "2026-10-02T03:20:00.000000Z", voided_by: 9 },
    created_at: "2026-10-02T03:20:00.000000Z",
  }],
};

function byLabel(tree, label) {
  const found = find(tree, (node) => node.props["aria-label"] === label);
  assert.ok(found, `Expected an action labelled: ${label}`);
  return found.props;
}

function form(tree) { return find(tree, (node) => node.type === "form").props; }
function textArea(tree) { return find(tree, (node) => node.type === "textarea").props; }
const submitEvent = { preventDefault() {} };

test("detail fetches the latest payment revision before showing edit and keeps voided rows, receipts and audit", async () => {
  let gets = 0;
  const render = await mountDetail({
    async listVersionedSubscriptionPayments(id) {
      assert.equal(id, org.id);
      return gets++ === 0 ? [{ ...payment, revision: 1 }] : gets === 2 ? [payment] : [voided];
    },
  });

  await byLabel(render(), "Void payment #17").onClick();
  const editor = find(render(), (node) => node.type === "payment-editor").props;
  assert.equal(gets, 2);
  assert.equal(editor.payment.revision, 2);
  assert.equal(editor.mode, "void");

  await editor.onSaved({ subscription_payment: voided, organization_entitlement_updated: false });
  assert.match(textOf(render()), /original record and any receipt were retained/);
  assert.equal(find(render(), (node) => node.props["aria-label"] === "Void payment #17"), undefined);
  assert.equal(find(render(), (node) => node.props["aria-label"] === "Correct payment #17"), undefined);
  byLabel(render(), "View receipt for payment #17");
  byLabel(render(), "History for payment #17").onClick();
  const history = textOf(dialog(render()));
  assert.match(history, /Voided · Revision 3/);
  assert.match(history, /Fixture Operator/);
  assert.match(history, /Duplicate confirmation/);
  assert.match(history, /Before/);
  assert.match(history, /After/);
  assert.match(history, /MYT/);
});

test("correction sends only the changed coverage, audit reason and the revision the operator saw", async () => {
  const requests = [];
  const committed = { subscription_payment: { ...payment, tier_at_payment: "custom", revision: 3 },
    organization_entitlement_updated: true };
  const render = mountCorrection({ onSaved: async (result) => requests.push(result) }, {
    async correctSubscriptionPayment(...request) { requests.push(request); return committed; },
  });
  const start = find(render(), (node) => node.props.id?.endsWith("-start") && node.type === "input");
  assert.equal(start.props.value, "2026-09-01");
  const tier = find(render(), (node) => node.type === "select");
  assert.equal(tier.props.value, "1");
  await form(render()).onSubmit(submitEvent);
  assert.match(textOf(render()), /Enter a reason/);
  assert.deepEqual(requests, []);
  textArea(render()).onChange({ target: { value: "  Payment entered under the wrong tier  " } });
  await form(render()).onSubmit(submitEvent);
  assert.match(textOf(render()), /Change at least one date or the tier/);
  tier.props.onChange({ target: { value: "custom" } });
  assert.match(textOf(render()), /Before.*Tier 1.*After.*Unlimited/);
  await form(render()).onSubmit(submitEvent);
  assert.deepEqual(requests, [[org.id, payment.id, {
    period_start: "2026-09-01", period_end: "2026-09-30", tier_at_payment: "custom",
    reason: "Payment entered under the wrong tier", expected_revision: 2,
  }], committed]);
});

test("a pending void cannot repeat; a stale edit refreshes history without retrying", async () => {
  const calls = [];
  let closeCount = 0;
  let fresh = 0;
  const request = deferred();
  const render = mountCorrection({
    mode: "void", onClose: () => { closeCount++; }, onRefresh: async () => { fresh++; },
  }, {
    async voidSubscriptionPayment(...args) {
      calls.push(args);
      await request.pending;
      throw new localPaymentsApi.PaymentConflict("payment_revision_conflict");
    },
  });
  assert.match(textOf(render()), /does not issue a refund/);
  await form(render()).onSubmit(submitEvent);
  assert.deepEqual(calls, []);
  textArea(render()).onChange({ target: { value: "Duplicate payment" } });
  const submit = form(render()).onSubmit;
  const result = submit(submitEvent);
  await submit(submitEvent);
  assert.equal(button(render(), "Saving…").disabled, true);
  dialog(render()).props.onClose();
  assert.equal(closeCount, 0);
  request.resolve();
  await result;
  assert.equal(fresh, 1);
  assert.match(textOf(render()), /Another operator changed this payment/);
  assert.match(textOf(render()), /Payment History was refreshed/);
  await form(render()).onSubmit(submitEvent);
  assert.deepEqual(calls, [[org.id, payment.id, { reason: "Duplicate payment", expected_revision: 2 }]]);
  button(render(), "Close").onClick();
  assert.equal(closeCount, 1);
});

test("the specialized payment client sends same-origin audited requests and decodes only known 409 codes", async () => {
  const history = [];
  const api = load(apiModule, {
    "./client": {
      ApiError,
      apiFetch: async (path, options) => {
        history.push([path, options.method, JSON.parse(options.body)]);
        if (options.method === "POST") {
          return Response.json({ code: "unsafe_current_payment_void", message: "server-fixture-never-rendered" }, { status: 409 });
        }
        return Response.json({ subscription_payment: { ...payment, revision: 3 }, organization_entitlement_updated: true });
      },
    },
    "./helpers": {},
  });
  const audit = { reason: "Review", expected_revision: 2 };
  const update = { ...audit, period_start: "2026-09-01", period_end: "2026-10-01", tier_at_payment: "custom" };
  const result = await api.correctSubscriptionPayment(42, 17, update);
  assert.equal(result.organization_entitlement_updated, true);
  assert.equal(result.subscription_payment.revision, 3);
  await assert.rejects(api.voidSubscriptionPayment(42, 17, audit), (error) => {
    assert.equal(error.status, 409);
    assert.equal(error.code, "unsafe_current_payment_void");
    assert.doesNotMatch(error.message, /server-fixture/);
    return true;
  });
  assert.deepEqual(history, [
    ["/api/platform/organizations/42/subscription-payments/17?include_receipt_events=1", "PATCH", update],
    ["/api/platform/organizations/42/subscription-payments/17/void?include_receipt_events=1", "POST", audit],
  ]);
});

function mountReceipt(props = {}, api = {}) {
  const hooks = fakeHooks();
  const Dialog = load("src/components/platform/SubscriptionReceiptDialog.tsx", {
    ...widgets, react: hooks.react,
    "@/lib/api/client": { ApiError },
    "@/lib/api/platformPayments": api,
    "@/lib/api/platform": { uploadReceiptToR2: api.uploadReceiptToR2 },
  }).default;
  return () => hooks.render(Dialog, {
    organizationId: org.id, organizationName: org.name,
    payment: { ...payment, receipt_path: null, can_attach_receipt: true }, onSaved: async () => {}, onRefresh: async () => {}, onClose: () => {},
    ...props,
  });
}
function chooseReceipt(tree, name = "receipt.pdf") {
  find(tree, (node) => node.type === "input" && node.props.type === "file").props.onChange({
    target: { files: [{ name, size: 100 }] },
  });
}

test("missing receipt action starts on the original row, refreshes it, then shows View receipt and history", async () => {
  const missing = { ...payment, receipt_path: null, can_attach_receipt: true, audit_events: [] };
  let current = missing;
  const render = await mountDetail({ async listVersionedSubscriptionPayments() { return [current]; } });
  await byLabel(render(), "Add receipt for payment #17").onClick();
  const editor = find(render(), (node) => node.type === "receipt-editor").props;
  assert.equal(editor.payment.id, 17);
  current = { ...missing, receipt_path: "private-final", can_attach_receipt: false, revision: 3,
    audit_events: [{ ...voided.audit_events[0], action: "receipt_attached", reason: "Added a missing receipt.",
      before: { ...snapshot, has_receipt: false }, after: { ...snapshot, revision: 3, has_receipt: true } }] };
  await editor.onSaved({ subscription_payment: current, organization_entitlement_updated: false });
  assert.equal(find(render(), (node) => node.props["aria-label"] === "Add receipt for payment #17"), undefined);
  byLabel(render(), "View receipt for payment #17");
  assert.match(textOf(render()), /Receipt attached. The original payment and account access are unchanged/);
  byLabel(render(), "History for payment #17").onClick();
  assert.match(textOf(dialog(render())), /Receipt added · Revision 3/);
  assert.doesNotMatch(textOf(dialog(render())), /Voided · Revision/);
  assert.equal(localPaymentsApi.canAttachReceipt({ ...missing, can_attach_receipt: undefined }), false);
});

test("later upload sends the checked revision, file and staged key once despite repeated submit", async () => {
  const calls = [];
  const pause = deferred();
  const receipt = { subscription_payment: payment, organization_entitlement_updated: false };
  const render = mountReceipt({ onSaved: async (result) => calls.push(result) }, {
    async presignMissingReceipt(...args) { calls.push(args); return { upload_url: "fixture://upload", headers: {}, upload_key: "staged-key" }; },
    async uploadReceiptToR2(url, headers, file) { calls.push([url, headers, file.name]); await pause.pending; },
    async attachMissingReceipt(...args) { calls.push(args); return receipt; },
  });
  chooseReceipt(render(), "bad.js");
  await form(render()).onSubmit(submitEvent);
  assert.deepEqual(calls, []);
  assert.match(textOf(render()), /Choose a non-empty PDF/);
  chooseReceipt(render());
  const submit = form(render()).onSubmit;
  const pending = submit(submitEvent);
  await submit(submitEvent);
  pause.resolve();
  await pending;
  assert.deepEqual(calls, [[42, 17, 2, "pdf"], ["fixture://upload", {}, "receipt.pdf"],
    [42, 17, { expected_revision: 2, upload_key: "staged-key" }], receipt]);
});

test("failed upload can retry; an uncertain attach refreshes history and never silently resubmits", async () => {
  let puts = 0, attaches = 0, refreshes = 0;
  const render = mountReceipt({ async onRefresh() { refreshes++; } }, {
    async presignMissingReceipt() { return { upload_url: "fixture://upload", headers: {}, upload_key: "fixture" }; },
    async uploadReceiptToR2() { if (!puts++) throw new Error("unavailable"); },
    async attachMissingReceipt() { attaches++; throw new Error("unknown response"); },
  });
  chooseReceipt(render());
  await form(render()).onSubmit(submitEvent);
  assert.equal(attaches, 0);
  assert.match(textOf(render()), /No receipt was attached/);
  await form(render()).onSubmit(submitEvent);
  assert.equal(refreshes, 1);
  assert.match(textOf(render()), /could not confirm the result/);
  await form(render()).onSubmit(submitEvent);
  assert.equal(attaches, 1);
});

test("recording an advance renewal confirms service timing and displays the server's scheduled state", async () => {
  const requested = [];
  const advance = { ...payment, period_start: "2027-01-01", period_end: "2027-01-31", effect: { state: "scheduled" } };
  const render = await mountDetail({
    async getPlatformOrganization() { return { ...org, tier: "custom", service_period_billing: true }; },
    async listVersionedSubscriptionPayments() { return requested.length ? [advance] : []; },
    async recordSubscriptionPayment(id, input) { requested.push([id, input]); return advance; },
  });
  const set = (id, value) => find(render(), (node) => node.props.id === id).props.onChange({ target: { value } });
  set("period-start", advance.period_start);
  set("period-end", advance.period_end);
  set("tier-at-payment", "1");
  form(render()).onSubmit(submitEvent);
  assert.match(textOf(dialog(render())), /future renewal will not change today's tier/);
  assert.equal(requested.length, 0);
  await button(dialog(render()), "Record Payment").onClick();
  assert.equal(requested.length, 1);
  assert.match(textOf(render()), /today's tier is unchanged/);
  assert.match(textOf(render()), /Tier scheduled/);
  assert.match(textOf(render()), /Unlimited/);
});

test("legacy responses do not promise a scheduled plan before the backend supports it", async () => {
  const render = await mountDetail();
  find(render(), (node) => node.props.id === "period-start").props.onChange({ target: { value: "2027-01-01" } });
  find(render(), (node) => node.props.id === "period-end").props.onChange({ target: { value: "2027-01-31" } });
  form(render()).onSubmit(submitEvent);
  assert.match(textOf(dialog(render())), /sets the organization's billing status and tier/);
  assert.doesNotMatch(textOf(dialog(render())), /future renewal will not change/);
});

test("named ACP decision confirms the exact target, preserves peers and retries against the returned revision", async () => {
  const leader = { ...user, role: "leader", acp_assignment: { assigned: false, revision: 0 } };
  const peer = { ...user, id: 24, name: "Peer agent", acp_assignment: { assigned: false, revision: 0 } };
  const calls = [];
  const render = await mountDetail({
    async getPlatformOrganization() { return { ...org, knowledge_sharing_group_id: 7 }; },
    async listPlatformOrgUsers() { return [leader, peer]; },
    async setLeaderAcpAssignment(...args) {
      calls.push(args);
      return { assigned: args[4], revision: args[3]+1 };
    },
  });
  const grant = "Grant individual ACP for " + leader.name;
  assert.equal(find(render(), n => n.props["aria-label"] === "Grant individual ACP for Peer agent"), undefined);
  byLabel(render(), grant).onClick();
  assert.equal(calls.length, 0);
  assert.match(textOf(dialog(render())), /Fixture Agency/);
  button(dialog(render()), "Cancel").onClick();
  byLabel(render(), grant).onClick();
  await button(dialog(render()), "Grant individual ACP").onClick();
  assert.match(textOf(render()), /Existing sign-in and subscription restrictions still apply/);
  byLabel(render(), "Revoke individual ACP for " + leader.name).onClick();
  await button(dialog(render()), "Revoke individual ACP").onClick();
  assert.deepEqual(calls, [[org.id, leader.id, 7, 0, true], [org.id, leader.id, 7, 1, false]]);
  byLabel(render(), grant);
});
