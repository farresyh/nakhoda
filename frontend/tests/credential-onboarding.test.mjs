import assert from "node:assert/strict";
import test from "node:test";
import loader from "./recording-loader.cjs";

const { load } = loader;

test("operator copy distinguishes setup, failed delivery, waiting, and older releases without exposing a secret", () => {
  const { credentialDeliveryMessage: message } = load("src/components/auth/CredentialDeliveryNotice.tsx");
  const to = "fixture@example.test";
  assert.match(message(to, { kind: "invitation", status: "sent" }), /one-time setup link was sent/);
  assert.match(message(to, { kind: "reset", status: "throttled" }), /retry in a minute/);
  assert.match(message(to, { kind: "reset", status: "unavailable" }), /could not be confirmed.*Do not create another account/);
  assert.match(message(to), /has not yet switched/);
  assert.doesNotMatch(message(to), /was sent/);
});

test("password recovery remains reachable with or without a browser session indicator", () => {
  const { proxy } = load("src/proxy.ts", {
    "next/server": {
      NextResponse: {
        next: () => ({ headers: new Headers() }),
        redirect: (url) => ({ redirected: url.pathname }),
      },
    },
  });
  for (const hasIndicator of [false, true]) {
    for (const path of ["/reset-password", "/forgot-password"]) {
      const result = proxy({ cookies: { has: () => hasIndicator }, nextUrl: new URL(`http://localhost${path}`) });
      assert.equal(result.redirected, undefined);
      assert.equal(result.headers.get("Referrer-Policy"), "no-referrer");
      assert.equal(result.headers.get("Cache-Control"), "private, no-store");
    }
  }

  assert.equal(proxy({ cookies: { has: () => false }, nextUrl: new URL("http://localhost/client-tracker"), url: "http://localhost/client-tracker" }).redirected, "/signin");
  assert.equal(proxy({ cookies: { has: () => true }, nextUrl: new URL("http://localhost/signin"), url: "http://localhost/signin" }).redirected, undefined);
});

test("onboarding-safe session info does not grant product AI access before the password step", async () => {
  const calls = [];
  let currentUser = { role: "agent", must_change_password: true };
  const { requireReadySession } = load("src/lib/ai/requireReadySession.ts", {
    "@/lib/ai/accessError": load("src/lib/ai/accessError.ts"),
    "next/server": { NextResponse: { json: (contents, args) => ({ contents, ...args }) } },
    "@/lib/server/backendFetch": {
      async backendFetch(_request, path) {
        calls.push(path);
        return new Response(JSON.stringify({ user: currentUser }), { status: currentUser ? 200 : 401 });
      },
    },
  });
  assert.equal((await requireReadySession({})).status, 403);
  currentUser = { role: "agent", must_change_password: false };
  assert.equal(await requireReadySession({}), null);
  currentUser = null;
  assert.equal((await requireReadySession({})).status, 401);
  assert.deepEqual(calls, ["/api/me", "/api/me", "/api/me"]);
});
