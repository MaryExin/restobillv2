import assert from "node:assert/strict";
import fs from "node:fs";
import vm from "node:vm";
import test from "node:test";
import { createStandaloneFetch, readStandaloneRoutingConfig } from "../../utils/standaloneFetch.js";

const guestDocument = {
  querySelector: (selector) => selector === 'meta[name="restobill-qr-guest"]'
    ? { content: "true", getAttribute: () => "true" }
    : selector === 'meta[name="lightem-runtime"]'
      ? { content: "windows-standalone", getAttribute: () => "windows-standalone" }
      : null,
};

test("QR guest marker overrides bundled standalone metadata without requiring an Electron bridge", async () => {
  let bridgeCalls = 0;
  const config = await readStandaloneRoutingConfig({ documentRef: guestDocument, bridge: { getStandaloneBackend() { bridgeCalls++; throw new Error("A phone has no desktop runtime"); } } });
  assert.deepEqual(config, { enabled: false });
  assert.equal(bridgeCalls, 0);
  assert.deepEqual(await readStandaloneRoutingConfig({ documentRef: guestDocument, bridge: undefined }), { enabled: false });
});

test("same-origin QR menu and submit never resolve or reroute to phone localhost", async () => {
  const calls = [];
  const guestFetch = createStandaloneFetch({
    getConfig: () => { throw new Error("No runtime host lookup is allowed for QR requests"); },
    fetchImpl: (input, options) => { calls.push({ input, options }); return "response"; },
  });
  const body = { method: "POST", headers: { "Content-Type": "application/json" }, body: '{"items":[]}' };
  assert.equal(await guestFetch("/qr-api/menu"), "response");
  assert.equal(await guestFetch("/qr-api/submit", body), "response");
  assert.deepEqual(calls, [{ input: "/qr-api/menu", options: undefined }, { input: "/qr-api/submit", options: body }]);
});

test("useApiHost exits for QR guests before standalone, IPC, config file or network work", async () => {
  const source = fs.readFileSync(new URL("../useApiHost.jsx", import.meta.url), "utf8")
    .replace(/^import .*;\n/gm, "")
    .replace("export default function useApiHost", "function useApiHost");
  for (const marker of [true, false]) {
    let access = 0;
    const context = vm.createContext({
      document: marker ? guestDocument : { querySelector: () => null },
      window: { location: { hash: marker ? "#/payments" : "#/qr-order?table=Table%2001" }, appConfig: { getApiHost() { access++; throw new Error("IPC must not run"); } } },
      readStandaloneRoutingConfig() { access++; throw new Error("Standalone routing must not initialize"); },
      fetch() { access++; throw new Error("No local config request"); },
    });
    vm.runInContext(`${source}\nglobalThis.readHost = loadApiHost;`, context);
    assert.equal(await context.readHost(), "");
    assert.equal(access, 0);
  }
});
