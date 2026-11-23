import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import test from "node:test";
import { transformSync } from "@swc/core";
import { readApiJsonResponse } from "../../utils/apiJsonResponse.js";

function harness(options) {
  const requests = [];
  const context = {
    exports: {}, localStorage: { getItem: () => "fixture-access" },
    require(name) {
      if (name === "@tanstack/react-query") return { useMutation: fn => fn };
      if (name === "../utils/apiJsonResponse") return { readApiJsonResponse };
      if (name === "../utils/standaloneFetch") return {
        standaloneFetch: async (url, request) => {
          requests.push({ url, ...request });
          return new Response(JSON.stringify({ success: true }));
        },
      };
      assert.fail(`Unexpected import ${name}`);
    },
  };
  const { code } = transformSync(fs.readFileSync(new URL("../useCustomSecuredMutation.jsx", import.meta.url), "utf8"), {
    jsc: { parser: { syntax: "ecmascript" }, target: "es2020" }, module: { type: "commonjs" },
  });
  vm.runInNewContext(code, context);
  return { mutate: context.exports.useCustomSecuredMutation("http://localhost/api/pos_business_setup.php", options), requests };
}

test("manual business forms send explicit JSON headers, exact string codes and current bearer auth", async () => {
  const { mutate, requests } = harness({ headers: { "Content-Type": "application/json", Authorization: "must-not-override" } });
  const payload = { action: "create", table: "tbl_main_corporations", values: { Corp_Code: "9007199254740991", Corp_TIN: "001-002" } };
  assert.equal((await mutate(payload)).success, true);
  assert.equal(requests[0].headers["Content-Type"], "application/json");
  assert.equal(requests[0].headers.Authorization, "Bearer fixture-access");
  assert.equal(requests[0].body, JSON.stringify(payload));
});

test("existing one-argument mutation callers retain their request format", async () => {
  const { mutate, requests } = harness();
  await mutate({ enabled: false, optional: null });
  assert.deepEqual(Object.keys(requests[0].headers), ["Authorization"]);
  assert.equal(requests[0].body, '{"enabled":false,"optional":null}');
});
