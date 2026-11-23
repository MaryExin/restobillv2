import assert from "node:assert/strict";
import test from "node:test";
import { readApiJsonResponse } from "../apiJsonResponse.js";

test("empty 404 JSON responses identify the missing backend endpoint", async () => {
  for (const saving of [false, true]) {
    await assert.rejects(readApiJsonResponse(new Response("", { status: 404, headers: { "Content-Type": "application/json" } }), { saving }), error => {
      assert.equal(error.code, "API_NOT_FOUND");
      assert.equal(error.status, 404);
      assert.match(error.message, /endpoint was not found.*HTTP 404/);
      assert.doesNotMatch(error.message, /Unexpected end|SyntaxError/);
      return true;
    });
  }
});

test("HTML and malformed responses never expose backend diagnostics", async () => {
  for (const body of ["<html>private/path password=secret</html>", '{"partial":']) {
    await assert.rejects(readApiJsonResponse(new Response(body, { status: 500 })), error => {
      assert.equal(error.code, "INVALID_RESPONSE");
      assert.match(error.message, /HTTP 500/);
      assert.doesNotMatch(error.message, /private|password|partial/);
      return true;
    });
  }
});

test("save failures describe an unconfirmed result without claiming success or rollback", async () => {
  await assert.rejects(readApiJsonResponse(new Response("", { status: 200 }), { saving: true }), error => {
    assert.match(error.message, /did not confirm whether the record was saved/);
    assert.match(error.message, /Reload the records before retrying/);
    return true;
  });
});

test("valid existing JSON payloads and JSON errors retain their original shape", async () => {
  for (const payload of [{ success: true, data: { tables: [] } }, [], null, { success: false, code: "DUPLICATE_ENTRY", message: "Duplicate entry" }]) {
    assert.deepEqual(await readApiJsonResponse(new Response(JSON.stringify(payload), { status: payload?.success === false ? 409 : 200 })), payload);
  }
  assert.deepEqual(await readApiJsonResponse(new Response('\uFEFF{"ok":true}')), { ok: true });
});

test("an interrupted response is readable and explicit request cancellation is preserved", async () => {
  await assert.rejects(readApiJsonResponse({ status: 200, text: async () => { throw new TypeError("stream ended"); } }), /invalid response/);
  const aborted = new DOMException("cancelled", "AbortError");
  await assert.rejects(readApiJsonResponse({ status: 200, text: async () => { throw aborted; } }), error => error === aborted);
});
