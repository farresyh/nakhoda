import assert from "node:assert/strict";
import test from "node:test";
import { createElement } from "react";
import { renderToStaticMarkup } from "react-dom/server";
import loader from "./recording-loader.cjs";
const { load } = loader;

const user = { id: 1, role: "agent", must_change_password: false };
const response = (status, data) => Response.json(data, { status });

test("a temporary profile failure is not a signed-out identity", async () => {
  let answer;
  const { getMe } = load("src/lib/api/auth.ts", {
    "./client": {
      apiFetch: async () => { if (answer instanceof Error) throw answer; return answer; },
      parseErrorResponse: async () => { throw Error("temporary"); },
    },
  });
  for (const code of [401, 403]) {
    answer = response(code, { message: "Fixture rejection" });
    assert.equal(await getMe(), null);
  }
  for (const value of [response(503, {}), new Error("offline"), new Response("gateway", { status: 403 }), response(401, {}), response(200, {}), response(200, { user: {} })]) {
    answer = value;
    await assert.rejects(getMe());
  }
  answer = response(200, { user });
  assert.deepEqual(await getMe(), user);
});

test("session routing is based on verified identity, not the UI hint", () => {
  const { sessionDestination: target } = load("src/components/auth/SessionBoundary.tsx", {
    "@/context/AuthContext": {}, "@/components/ui/button/Button": () => null,
  });
  for (const role of ["agent", "leader", "platform_admin"]) {
    const who = { ...user, role };
    assert.equal(target("sign-in", who), role === "platform_admin" ? "/platform/organizations" : "/");
    assert.equal(target("password", who), null);
    assert.equal(target("agency", who), role === "platform_admin" ? "/platform/organizations" : null);
    assert.equal(target("console", who), role === "platform_admin" ? null : "/");
    for (const view of ["agency", "console", "sign-in", "password"]) {
      assert.equal(target(view, { ...who, must_change_password: true }), view === "password" ? null : "/change-password");
    }
  }
  assert.equal(target("sign-in", null), null);
  assert.equal(target("console", null), "/platform/login");
  assert.equal(target("agency", null), "/signin");
});

test("explicit sign-out refreshes expired CSRF once, but does not mask an outage", async () => {
  let replies = [419, 204];
  let csrf = 0;
  const { logout } = load("src/lib/api/auth.ts", {
    "./client": {
      apiFetch: async () => new Response(null, { status: replies.shift() }),
      ensureCsrfCookie: async () => { csrf++; },
      parseErrorResponse: async () => { throw Error("failed"); },
    },
  });
  await logout();
  assert.equal(csrf, 1);
  for (const statuses of [[503], [419, 419]]) {
    replies = [...statuses];
    await assert.rejects(logout());
    assert.equal(replies.length, 0);
  }
  assert.equal(csrf, 2);
});

test("private shells conceal their contents during a failed identity check and offer retry", () => {
  let session = { status: "unavailable" };
  const { default: Boundary } = load("src/components/auth/SessionBoundary.tsx", {
    "@/context/AuthContext": { useAuth: () => ({ session, user: session.user ?? null, refresh: async () => {} }) },
    "@/components/ui/button/Button": { default: ({ children }) => createElement("button", {}, children) },
  });
  const render = (view) => renderToStaticMarkup(createElement(Boundary, { view }, "private fixture"));
  for (const view of ["agency", "console", "password", "sign-in"]) {
    assert.match(render(view), /Try again/);
    assert.doesNotMatch(render(view), /private fixture/);
  }
  session = { status: "checking" };
  assert.doesNotMatch(render("agency"), /private fixture/);
  session = { status: "guest" };
  assert.doesNotMatch(render("agency"), /private fixture/);
  assert.match(render("sign-in"), /private fixture/);
  session = { status: "authenticated", user };
  assert.match(render("agency"), /private fixture/);
  assert.doesNotMatch(render("console"), /private fixture/);
});
