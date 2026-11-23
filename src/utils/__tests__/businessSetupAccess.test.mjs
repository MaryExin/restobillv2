import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import test from "node:test";
import { transformSync } from "@swc/core";

function accessHarness(payload = null) {
  const token = payload ? `test.${Buffer.from(JSON.stringify(payload)).toString("base64url")}.signature` : "";
  const context = {
    exports: {},
    window: { localStorage: { getItem: () => token }, atob: value => Buffer.from(value, "base64").toString() },
    require: () => ({
      getStoredPosRoleAccessConfig: () => ({}),
      POS_REPORT_PERMISSION_BY_LABEL: {}, POS_ROUTE_PERMISSION_BY_PATH: {}, POS_SETTINGS_PERMISSION_BY_LABEL: {},
    }),
  };
  const source = fs.readFileSync(new URL("../posRoleAccess.js", import.meta.url), "utf8");
  const { code } = transformSync(source, {
    jsc: { parser: { syntax: "ecmascript" }, target: "es2020" }, module: { type: "commonjs" },
  });
  vm.runInNewContext(code, context);
  return context.exports;
}

test("Business Setup cannot be granted through an ordinary role or tab-name assignment", () => {
  const access = accessHarness();
  for (const rolename of ["SUPER ADMIN", "ADMIN", "CASHIER", "DEVELOPER", "Business Setup"]) {
    assert.equal(access.hasPosSettingsAccess([[{ rolename }]], "Business Setup"), false);
  }
  assert.equal(access.hasPosSettingsAccess([], "Business Setup", true), true);
});

test("developer UI access requires a current full-access session", () => {
  const current = {
    pos_developer_mode: true, pos_developer_full_access: true,
    pos_developer_read_only: false, exp: Math.floor(Date.now() / 1000) + 3600,
  };
  assert.equal(accessHarness(current).hasPosSettingsAccess([], "Business Setup"), true);
  for (const change of [{ exp: 1 }, { pos_developer_read_only: true }, { pos_developer_full_access: false }]) {
    assert.equal(accessHarness({ ...current, ...change }).hasPosSettingsAccess([], "Business Setup"), false);
  }
});
