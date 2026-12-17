import assert from "node:assert/strict";
import test from "node:test";
import loader from "./recording-loader.cjs";

const { ApiError, parseErrorResponse } = loader.load("src/lib/api/client.ts");

test("verified sign-in denial can carry an accessible title and body, with plain-text fallback", async () => {
  const notice = { title: "Test title", body: "Test body" };
  const payload = { message: "Test title Test body", sign_in_notice: notice };
  const { login } = loader.load("src/lib/api/auth.ts", { "./client": {
    ensureCsrfCookie: async () => {}, apiFetch: async () => Response.json(payload, { status: 403 }), parseErrorResponse,
  } });
  await assert.rejects(login("agent@example.test", "fixture-only"), e => {
    assert.ok(e instanceof ApiError);
    assert.equal(e.message, payload.message);
    assert.deepEqual(e.signInNotice, notice);
    return true;
  });
});

test("an old backend or validation response uses ordinary copy, not a billing notice", async () => {
  for (const [status, payload, copy] of [
    [403, { message: "Suspended." }, "Suspended."],
    [403, { message: "Fallback", sign_in_notice: { title: "Incomplete" } }, "Fallback"],
    [422, { errors: { email: ["Invalid credentials"] }, sign_in_notice: { title: "No", body: "Ignore" } }, "Invalid credentials"],
  ]) {
    await assert.rejects(parseErrorResponse(Response.json(payload, { status })), e => {
      assert.equal(e.message, copy);
      assert.equal(e.signInNotice, undefined);
      return true;
    });
  }
});
