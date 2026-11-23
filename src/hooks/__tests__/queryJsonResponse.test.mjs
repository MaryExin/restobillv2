import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import test from "node:test";
import { transformSync } from "@swc/core";
import { readApiJsonResponse } from "../../utils/apiJsonResponse.js";

function queryHarness(response) {
  let request;
  const context = {
    exports: {}, localStorage: { getItem: () => "test-access-token" },
    require(name) {
      if (name === "@tanstack/react-query") return { useQuery: options => options };
      if (name === "../utils/apiJsonResponse") return { readApiJsonResponse };
      if (name === "../utils/standaloneFetch") return { standaloneFetch: async (url, options) => { request = { url, ...options }; return response; } };
      assert.fail(`Unexpected import ${name}`);
    },
  };
  const { code } = transformSync(fs.readFileSync(new URL("../useCustomQuery.jsx", import.meta.url), "utf8"), {
    jsc: { parser: { syntax: "ecmascript" }, target: "es2020" }, module: { type: "commonjs" },
  });
  vm.runInNewContext(code, context);
  return { query: context.exports.default("http://localhost/api/pos_business_setup.php", "business-setup"), request: () => request };
}

test("Business Setup GET reports the real empty-404 failure without a JSON syntax error", async () => {
  const { query, request } = queryHarness(new Response("", { status: 404, headers: { "Content-Type": "application/json" } }));
  await assert.rejects(query.queryFn(), error => error.code === "API_NOT_FOUND" && /HTTP 404/.test(error.message));
  assert.equal(request().method, "GET");
  assert.equal(request().headers.Authorization, "Bearer test-access-token");
});

test("query consumers retain successful arrays and structured API errors", async () => {
  for (const payload of [[], { success: true, data: { tables: [] } }, { success: false, message: "Developer session required" }]) {
    const { query } = queryHarness(new Response(JSON.stringify(payload), { status: payload.success === false ? 403 : 200 }));
    assert.deepEqual(await query.queryFn(), payload);
  }
});
