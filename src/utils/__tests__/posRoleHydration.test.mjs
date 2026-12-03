import test, { afterEach, beforeEach } from "node:test";
import assert from "node:assert/strict";
import { hydratePosRoleAccessForHost } from "../posRoleFetch.js";
import {
  getDefaultPosRoleAccessConfig,
  getPosRoleAccessStorageKey,
  getStoredPosRoleAccessConfig,
  POS_ROLE_ACCESS_CHANGE_EVENT,
} from "../posRoleAccessConfig.js";

const originalWindow = globalThis.window;
const originalFetch = globalThis.fetch;
let nextHost = 0;
let host;

class MemoryStorage {
  #values = new Map();

  getItem(key) {
    return this.#values.get(String(key)) ?? null;
  }

  setItem(key, value) {
    this.#values.set(String(key), String(value));
  }

  removeItem(key) {
    this.#values.delete(String(key));
  }

  clear() {
    this.#values.clear();
  }
}

const setSession = (token = "cashier-token", userId = "cashier", role = "0") => {
  window.localStorage.setItem("access_token", token);
  window.localStorage.setItem("user_id", userId);
  window.localStorage.setItem("user_classification", role);
};

const roleConfig = ({ price = true, sales = true, role = "0" } = {}) => {
  const config = getDefaultPosRoleAccessConfig();
  const permissions = config.roles.find((item) => item.value === role).permissions;
  permissions.routes.productPriceSyncing = price;
  permissions.routes.salesRecordSyncing = sales;
  return config;
};

const syncPermissions = (config, role = "0") => {
  const routes = config.roles.find((item) => item.value === role).permissions.routes;
  return [routes.productPriceSyncing, routes.salesRecordSyncing];
};

const response = (config = roleConfig(), role = "0") =>
  new Response(JSON.stringify({
    success: true,
    data: { ...config, current_role_value: role },
  }), { status: 200 });

const deferred = () => {
  let resolve;
  const promise = new Promise((resolvePromise) => { resolve = resolvePromise; });
  return { promise, resolve };
};

beforeEach(() => {
  host = `http://pos-${++nextHost}.test`;
  const fakeWindow = new EventTarget();
  fakeWindow.localStorage = new MemoryStorage();
  fakeWindow.setTimeout = setTimeout;
  fakeWindow.clearTimeout = clearTimeout;
  globalThis.window = fakeWindow;
  setSession();
});

afterEach(() => {
  if (originalWindow === undefined) delete globalThis.window;
  else globalThis.window = originalWindow;
  globalThis.fetch = originalFetch;
});

test("authorized cashier sync permissions are stored and announced before hydration resolves", async () => {
  const announcements = [];
  window.addEventListener(POS_ROLE_ACCESS_CHANGE_EVENT, () => {
    announcements.push(syncPermissions(getStoredPosRoleAccessConfig(host)));
  });
  globalThis.fetch = async (_url, options) => {
    assert.equal(options.headers.get("Authorization"), "Bearer cashier-token");
    return response();
  };

  assert.deepEqual(syncPermissions(getStoredPosRoleAccessConfig(host)), [false, false]);
  const config = await hydratePosRoleAccessForHost(host);

  assert.deepEqual(syncPermissions(config), [true, true]);
  assert.deepEqual(syncPermissions(getStoredPosRoleAccessConfig(host)), [true, true]);
  assert.deepEqual(announcements, [[true, true]]);
});

test("concurrent hydration for the same account shares one request and then uses the cache", async () => {
  const pending = deferred();
  let calls = 0;
  globalThis.fetch = () => { calls += 1; return pending.promise; };

  const first = hydratePosRoleAccessForHost(host);
  const second = hydratePosRoleAccessForHost(`${host}/`, { force: true });
  assert.equal(second, first);
  assert.equal(calls, 1);

  pending.resolve(response());
  await first;
  await hydratePosRoleAccessForHost(host);
  assert.equal(calls, 1);
});

test("logout cache clearing forces a fresh read even when the same account and token return within the TTL", async () => {
  let calls = 0;
  globalThis.fetch = async () => {
    calls += 1;
    return response(roleConfig({ price: calls === 1, sales: calls === 1 }));
  };

  await hydratePosRoleAccessForHost(host);
  window.localStorage.clear();
  setSession();
  const config = await hydratePosRoleAccessForHost(host);

  assert.equal(calls, 2);
  assert.deepEqual(syncPermissions(config), [false, false]);
  assert.deepEqual(syncPermissions(getStoredPosRoleAccessConfig(host)), [false, false]);
});

test("changing either the user or token refreshes permissions despite a recent host cache", async () => {
  const authorizations = [];
  globalThis.fetch = async (_url, options) => {
    authorizations.push(options.headers.get("Authorization"));
    return response();
  };

  await hydratePosRoleAccessForHost(host);
  setSession("cashier-token", "another-cashier");
  await hydratePosRoleAccessForHost(host);
  setSession("replacement-token", "another-cashier");
  await hydratePosRoleAccessForHost(host);

  assert.deepEqual(authorizations, [
    "Bearer cashier-token", "Bearer cashier-token", "Bearer replacement-token",
  ]);
});

test("an old account response cannot change classification, cache permissions, or clear the new account's pending request", async () => {
  const previous = deferred();
  const current = deferred();
  let calls = 0;
  globalThis.fetch = () => (++calls === 1 ? previous.promise : current.promise);

  const oldRequest = hydratePosRoleAccessForHost(host);
  setSession("new-token", "new-user", "1");
  const newRequest = hydratePosRoleAccessForHost(host);
  const rejectedOldRequest = assert.rejects(oldRequest, /Role access session changed/);

  previous.resolve(response(roleConfig(), "0"));
  await rejectedOldRequest;
  assert.equal(window.localStorage.getItem("user_classification"), "1");
  assert.equal(window.localStorage.getItem(getPosRoleAccessStorageKey(host)), null);
  assert.equal(hydratePosRoleAccessForHost(host), newRequest);
  assert.equal(calls, 2);

  current.resolve(response(roleConfig({ role: "1", price: false, sales: false }), "1"));
  await newRequest;
  await hydratePosRoleAccessForHost(host);
  assert.equal(calls, 2);
  assert.deepEqual(syncPermissions(getStoredPosRoleAccessConfig(host), "1"), [false, false]);
});

test("a stale response arriving after the new account finishes cannot overwrite its loaded cache", async () => {
  const previous = deferred();
  let calls = 0;
  globalThis.fetch = () => {
    calls += 1;
    return calls === 1
      ? previous.promise
      : Promise.resolve(response(roleConfig({ price: false, sales: true }), "0"));
  };

  const oldRequest = hydratePosRoleAccessForHost(host);
  const rejectedOldRequest = assert.rejects(oldRequest, /Role access session changed/);
  setSession("new-token", "new-user");
  await hydratePosRoleAccessForHost(host);
  const savedCache = window.localStorage.getItem(getPosRoleAccessStorageKey(host));

  previous.resolve(response(roleConfig({ role: "1" }), "1"));
  await rejectedOldRequest;

  assert.equal(window.localStorage.getItem("user_classification"), "0");
  assert.equal(window.localStorage.getItem(getPosRoleAccessStorageKey(host)), savedCache);
  assert.deepEqual(syncPermissions(await hydratePosRoleAccessForHost(host)), [false, true]);
  assert.equal(calls, 2);
});

test("a failed role request retries immediately without acquiring a successful TTL", async () => {
  let calls = 0;
  globalThis.fetch = async () => {
    calls += 1;
    if (calls === 1) {
      return new Response(JSON.stringify({ success: false, message: "Temporarily unavailable" }), { status: 503 });
    }
    return response();
  };

  await assert.rejects(hydratePosRoleAccessForHost(host), /Temporarily unavailable/);
  assert.equal(window.localStorage.getItem(getPosRoleAccessStorageKey(host)), null);
  const config = await hydratePosRoleAccessForHost(host);

  assert.equal(calls, 2);
  assert.deepEqual(syncPermissions(config), [true, true]);
  await hydratePosRoleAccessForHost(host);
  assert.equal(calls, 2);
});

test("server-configured sync denials remain denied even for an administrator", async () => {
  setSession("admin-token", "admin", "1");
  globalThis.fetch = async () => response(roleConfig({ role: "1", price: false, sales: false }), "1");

  const config = await hydratePosRoleAccessForHost(host);

  assert.deepEqual(syncPermissions(config, "1"), [false, false]);
  assert.deepEqual(syncPermissions(getStoredPosRoleAccessConfig(host), "1"), [false, false]);
});
