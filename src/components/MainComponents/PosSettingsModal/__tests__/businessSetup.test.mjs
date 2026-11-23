import fs from "node:fs";
import vm from "node:vm";
import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { transformSync } from "@swc/core";
import * as utils from "../../../../utils/businessSetup.js";
import { businessSetupFixture } from "../../../../utils/__tests__/businessSetupFixtures.mjs";

// Execute the real theme defaults and CSS mapping; index.css alone has different
// legacy values and cannot reproduce the light-mode surface/text regression.
const themeVariables = new Map();
const themeContext = { exports: {}, React,
  document: { documentElement: { setAttribute() {}, style: { setProperty: (name, value) => themeVariables.set(name, value) } },
    body: { setAttribute() {}, classList: { toggle() {} }, style: {} } },
  require: (name) => name === "react" ? React : () => "",
};
themeContext.module = { exports: themeContext.exports };
vm.runInNewContext(transformSync(fs.readFileSync(new URL("../../../../context/ThemeContext.jsx", import.meta.url), "utf8")
  + "\nexport { DEFAULT_THEME_SETTINGS, applyCssVariables };", {
  jsc: { parser: { syntax: "ecmascript", jsx: true }, target: "es2020" }, module: { type: "commonjs" },
}).code, themeContext);
const realTheme = themeContext.module.exports;

const compiled = transformSync(fs.readFileSync(new URL("../PosBusinessSetup.jsx", import.meta.url), "utf8")
  .replace("import.meta.env.VITE_POS_BUSINESS_SETUP_ENDPOINT", '"/api/pos_business_setup.php"'), {
  jsc: { parser: { syntax: "ecmascript", jsx: true }, target: "es2020" }, module: { type: "commonjs" },
}).code;

// Existing project Node/SWC interaction approach: real component event handlers,
// deterministic hook state, and isolated query/mutation fixtures.
function harness() {
  const fixture = { apiHost: "http://fixture.invalid", developerMode: true, sessionToken: "developer-one",
    data: { success: true, data: businessSetupFixture() }, postResponse: null, hold: false, discard: true,
    isDark: false, themeSettings: { ...realTheme.DEFAULT_THEME_SETTINGS }, loadError: null };
  let slots = [], cursor = 0, effects = [], dirty = false, tree, release, key;
  const calls = [], reads = [], invalidations = [];
  const same = (left, right) => left && right && left.length === right.length && left.every((value, index) => Object.is(value, right[index]));
  const hooks = {
    ...React,
    useState(initial) {
      const index = cursor++; slots[index] ??= { value: typeof initial === "function" ? initial() : initial };
      return [slots[index].value, (next) => {
        const value = typeof next === "function" ? next(slots[index].value) : next;
        if (!Object.is(value, slots[index].value)) { slots[index].value = value; dirty = true; }
      }];
    },
    useRef(initial) { const index = cursor++; return slots[index] ??= { current: initial }; },
    useMemo(create, deps) { const index = cursor++; if (!same(slots[index]?.deps, deps)) slots[index] = { deps, value: create() }; return slots[index].value; },
    useEffect(effect, deps) {
      const index = cursor++;
      if (!same(slots[index]?.deps, deps)) effects.push(() => { slots[index]?.cleanup?.(); slots[index] = { deps, cleanup: effect() }; });
    },
  };
  const modules = {
    react: hooks,
    "@tanstack/react-query": { useQueryClient: () => ({ invalidateQueries: async () => { invalidations.push(true); } }) },
    "../../../hooks/useApiHost": () => fixture.apiHost,
    "../../../hooks/usePosRoleAccessConfig": { usePosDeveloperSession: () => fixture.developerMode },
    "../../../context/ThemeContext": { useTheme: () => ({ themeSettings: fixture.themeSettings }) },
    "../../../utils/businessSetup": utils,
    "../../../hooks/useCustomQuery": (url, queryKey) => {
      reads.push({ url, queryKey });
      return { data: fixture.data, isLoading: false, isFetching: false, error: fixture.loadError, refetch: async () => fixture.data };
    },
    "../../../hooks/useCustomSecuredMutation": { useCustomSecuredMutation: (url) => ({
      isLoading: false,
      async mutateAsync(body) {
        calls.push({ url, body });
        if (fixture.hold) await new Promise((resolve) => { release = resolve; });
        return fixture.postResponse || { success: true, data: { changed: true, duplicate: false, warnings: [],
          row: { id: body.id || "22", version: "saved-version", values: body.values } } };
      },
    }) },
  };
  const context = { exports: {}, React, console,
    localStorage: { getItem: () => fixture.sessionToken },
    window: { setTimeout, confirm: () => fixture.discard },
    require(name) {
      if (name.startsWith("react-icons/")) return new Proxy({}, { get: (_, icon) => icon });
      assert(name in modules, `Unexpected import ${name}`); return modules[name];
    },
  };
  context.module = { exports: context.exports };
  vm.runInNewContext(compiled, context, { filename: "PosBusinessSetup.jsx" });
  const component = context.module.exports.default;
  return { fixture, calls, reads, invalidations, get tree() { return tree; }, release() { release(); },
    async render() {
      for (let pass = 0; pass < 20; pass++) {
        cursor = 0; dirty = false; effects = [];
        const outer = component({ isDark: fixture.isDark });
        if (typeof outer.type === "function") {
          if (outer.key !== key) { slots.forEach((slot) => slot?.cleanup?.()); slots = []; key = outer.key; }
          tree = outer.type(outer.props);
        } else { slots.forEach((slot) => slot?.cleanup?.()); slots = []; key = undefined; tree = outer; }
        effects.forEach((effect) => effect());
        await new Promise(setImmediate);
        if (!dirty) return tree;
      }
      assert.fail("Business Setup did not settle");
    },
  };
}

function all(tree, predicate, result = []) {
  if (Array.isArray(tree)) tree.forEach((node) => all(node, predicate, result));
  else if (tree && typeof tree === "object") {
    if (predicate(tree)) result.push(tree);
    if (typeof tree.type === "function") all(tree.type(tree.props), predicate, result);
    else all(tree.props?.children, predicate, result);
  }
  return result;
}
const text = (tree) => tree == null || typeof tree === "boolean" ? "" : Array.isArray(tree) ? tree.map(text).join("")
  : typeof tree === "object" ? typeof tree.type === "function" ? text(tree.type(tree.props)) : text(tree.props?.children) : String(tree);
const button = (app, label) => all(app.tree, (node) => node.type === "button" && text(node).trim() === label)[0];
const field = (app, name) => all(app.tree, (node) => ["input", "select", "textarea"].includes(node.type) && node.props.name === name)[0];
const form = (app) => all(app.tree, (node) => node.type === "form")[0];
async function change(app, name, value) { field(app, name).props.onChange({ target: { value } }); await app.render(); }
async function submit(app) { await form(app).props.onSubmit({ preventDefault() {} }); await app.render(); }
async function addCategory(app) {
  button(app, "Add business category").props.onClick(); await app.render();
  await change(app, "Category_Code", "CAT-NEW"); await change(app, "Category_Name", "  New store  ");
}

test("manual sections have no CSV UI and unauthorized/missing-host sessions issue no reads", async () => {
  const app = harness(); app.fixture.developerMode = false; await app.render();
  assert.equal(app.reads.length, 0); assert.match(text(app.tree), /developer session is required/);
  app.fixture.developerMode = true; app.fixture.apiHost = ""; await app.render(); assert.equal(app.reads.length, 0);
  app.fixture.apiHost = "http://fixture.invalid"; await app.render();
  for (const section of utils.BUSINESS_SETUP_SECTIONS) assert(button(app, section.label));
  assert.equal(all(app.tree, (node) => node.type === "input" && node.props.type === "file").length, 0);
  assert.doesNotMatch(text(app.tree), /CSV|Upload|Preview all/);
});

test("manual create sends JSON business fields only and preserves entered strings", async () => {
  const app = harness(); await app.render(); await addCategory(app); await submit(app);
  const { body, url } = app.calls[0];
  assert.equal(url, "http://fixture.invalid/api/pos_business_setup.php"); assert.equal(body.action, "create");
  assert.equal(body.values.Category_Name, "  New store  "); assert.equal(body.values.Print_Color1, "0");
  assert.equal(body.id, undefined); assert.equal(body.version, undefined);
  assert.equal(field(app, "ID"), undefined); assert.equal(field(app, "createdtime"), undefined); assert.equal(field(app, "usertracker"), undefined);
  assert.match(text(app.tree), /Business category added/); assert.equal(field(app, "Category_Code").props.disabled, true);
  assert.equal(app.invalidations.length, 1);
});

test("duplicate create and backend field errors keep the draft and never overwrite existing rows", async () => {
  const app = harness(); await app.render(); await addCategory(app);
  app.fixture.postResponse = { success: false, code: "DUPLICATE_ENTRY", message: "Duplicate entry" }; await submit(app);
  assert.match(text(app.tree), /Duplicate entry/); assert.equal(field(app, "Category_Code").props.value, "CAT-NEW");
  assert.equal(app.invalidations.length, 0); assert.equal(app.calls[0].body.action, "create");
  app.fixture.postResponse = { success: false, code: "VALIDATION_ERROR", message: "Review the fields.", errors: [{ column: "Category_Name", message: "Unsupported character." }] };
  await submit(app); assert.equal(field(app, "Category_Name").props["aria-invalid"], true); assert.match(text(app.tree), /Unsupported character/);
});

test("explicit edit locks keys, sends the original version, and displays unchanged duplicate feedback", async () => {
  const app = harness(); const source = app.fixture.data.data.tables[0].rows[0];
  source.values.Status = "Legacy status"; await app.render();
  button(app, "Edit").props.onClick(); await app.render();
  assert.equal(field(app, "Category_Code").props.disabled, true);
  assert.match(text(field(app, "Status")), /Legacy status \(current value\)/);
  await change(app, "Category_Code", "FORGED-RENAME");
  app.fixture.postResponse = { success: true, data: { changed: false, duplicate: true, row: source } };
  await submit(app);
  assert.equal(app.calls[0].body.action, "update"); assert.equal(app.calls[0].body.version, source.version);
  assert.equal(app.calls[0].body.values.Category_Code, "CAT-1"); assert.match(text(app.tree), /Duplicate entry.*No changes were needed/);
});

test("unit selects allow blank corporation and preserve unknown legacy opening dates", async () => {
  const app = harness(); await app.render(); button(app, "Business Units").props.onClick(); await app.render();
  button(app, "Edit").props.onClick(); await app.render();
  assert.equal(field(app, "Category_Code").type, "select"); assert.equal(field(app, "Corp_Code").type, "select");
  assert.equal(field(app, "Corp_Code").props.value, ""); assert.match(text(field(app, "Corp_Code")), /Unassigned/);
  assert.equal(field(app, "Date_Open").props.value, ""); assert.equal(field(app, "Date_Open").props.disabled, true);
  assert.equal(all(app.tree, (node) => node.type === "input" && node.props.type === "checkbox")[0].props.checked, true);
  await submit(app); assert.equal(app.calls[0].body.values.Date_Open, "0000-00-00"); assert.equal(app.calls[0].body.values.Corp_Code, "");
});

test("stale edits reload the current row and version before retrying", async () => {
  const app = harness(); await app.render(); button(app, "Edit").props.onClick(); await app.render();
  await change(app, "Category_Name", "My edit");
  app.fixture.postResponse = { success: false, code: "STALE_RECORD", message: "This record changed. Reload it before saving." };
  await submit(app); assert(button(app, "Reload record"));
  const latest = businessSetupFixture(); latest.tables[0].rows[0].version = "newest-version"; latest.tables[0].rows[0].values.Category_Name = "Another developer's update";
  app.fixture.data = { success: true, data: latest };
  await button(app, "Reload record").props.onClick(); await app.render();
  assert.equal(field(app, "Category_Name").props.value, "Another developer's update");
  app.fixture.postResponse = null; await change(app, "Category_Name", "Revised edit"); await submit(app);
  assert.equal(app.calls[1].body.version, "newest-version");
});

test("legacy corporation references stay selected without numeric canonicalization", async () => {
  const app = harness(); app.fixture.data.data.tables[2].rows[0].values.Corp_Code = "0201.0";
  await app.render(); button(app, "Business Units").props.onClick(); await app.render(); button(app, "Edit").props.onClick(); await app.render();
  assert.equal(field(app, "Corp_Code").props.value, "0201.0"); assert.match(text(field(app, "Corp_Code")), /0201\.0 \(current value\)/);
  await submit(app); assert.equal(app.calls[0].body.values.Corp_Code, "0201.0");
});

test("session/server switches clear pending forms; duplicate clicks cannot create two requests", async () => {
  const app = harness(); await app.render(); await addCategory(app);
  app.fixture.hold = true;
  const handler = form(app).props.onSubmit; const pending = handler({ preventDefault() {} });
  await handler({ preventDefault() {} }); assert.equal(app.calls.length, 1);
  app.fixture.sessionToken = "another-developer"; await app.render(); assert.equal(form(app), undefined);
  assert.notEqual(app.reads[0].queryKey, app.reads.at(-1).queryKey, "new sessions cannot reuse the old developer's row versions");
  app.release(); await pending; await app.render(); assert.equal(form(app), undefined);
  app.fixture.hold = false; await addCategory(app); app.fixture.apiHost = "http://another.invalid"; await app.render(); assert.equal(form(app), undefined);
});

test("local required validation blocks a request and unsaved edits are not discarded silently", async () => {
  const app = harness(); await app.render(); button(app, "Add business category").props.onClick(); await app.render(); await submit(app);
  assert.equal(app.calls.length, 0); assert.equal(field(app, "Category_Code").props["aria-invalid"], true);
  await change(app, "Category_Code", "DRAFT"); app.fixture.discard = false;
  button(app, "Sales Types").props.onClick(); await app.render(); assert.equal(field(app, "Category_Code").props.value, "DRAFT");
  app.fixture.discard = true; button(app, "Sales Types").props.onClick(); await app.render(); assert.equal(form(app), undefined);
  button(app, "Add sales type").props.onClick(); await app.render(); assert(field(app, "sales_type_id"));
  assert.equal(field(app, "createdtime"), undefined); assert.equal(field(app, "usertracker"), undefined);
});

function resolvedColor(value, tree) {
  const variables = new Map(themeVariables);
  for (const [key, color] of Object.entries(tree.props.style || {})) if (key.startsWith("--")) variables.set(key, color);
  for (let limit = 0; limit < 5 && /^var\(/.test(value); limit++) value = variables.get(value.slice(4, -1));
  assert.match(value, /^#[a-f0-9]{6}$/i, `Expected resolved hex color, got ${value}`);
  return value;
}
function contrast(foreground, background) {
  const luminance = (hex) => {
    const channels = [1, 3, 5].map((offset) => parseInt(hex.slice(offset, offset + 2), 16) / 255)
      .map((value) => value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4);
    return channels[0] * 0.2126 + channels[1] * 0.7152 + channels[2] * 0.0722;
  };
  const left = luminance(foreground), right = luminance(background);
  return (Math.max(left, right) + 0.05) / (Math.min(left, right) + 0.05);
}

test("real ThemeContext mapping gives readable panels, inputs, errors and buttons in both themes", async () => {
  for (const isDark of [false, true]) {
    const app = harness(); app.fixture.isDark = isDark;
    realTheme.applyCssVariables(isDark ? "dark" : "light", app.fixture.themeSettings);
    await app.render(); await addCategory(app);
    app.fixture.postResponse = { success: false, code: "DUPLICATE_ENTRY", message: "Duplicate entry" }; await submit(app);
    const header = all(app.tree, (node) => node.type === "header")[0];
    const panelColor = resolvedColor(header.props.style.backgroundColor, app.tree);
    assert(contrast(resolvedColor(app.tree.props.style.color, app.tree), panelColor) >= 4.5, "body/header text must use active text, not active surface");
    const input = field(app, "Category_Name");
    assert(contrast(resolvedColor(input.props.style.color, app.tree), resolvedColor(input.props.style.backgroundColor, app.tree)) >= 4.5);
    assert.equal(input.props.style.colorScheme, isDark ? "dark" : "light");
    const error = all(app.tree, (node) => node.props?.role === "alert")[0];
    assert(contrast(resolvedColor(error.props.style.color, app.tree), panelColor) >= 4.5, "error text must remain readable on the surface");
    for (const label of ["Business Categories", "Add business category"]) {
      const control = button(app, label);
      assert(contrast(resolvedColor(control.props.style.color, app.tree), resolvedColor(control.props.style.backgroundColor, app.tree)) >= 4.5, `${label} contrast`);
    }
  }
});

test("configured brand shades choose contrasting button text and theme changes retain the draft", async () => {
  const app = harness(); await app.render(); await addCategory(app);
  for (const [isDark, brand] of [[false, "#093fb4"], [true, "#dbeafe"], [false, "#777777"]]) {
    app.fixture.isDark = isDark; app.fixture.themeSettings[isDark ? "Dark_Primary" : "Light_Primary"] = brand;
    realTheme.applyCssVariables(isDark ? "dark" : "light", app.fixture.themeSettings); await app.render();
    assert.equal(field(app, "Category_Name").props.value, "  New store  ");
    const control = button(app, "Business Categories");
    assert(contrast(resolvedColor(control.props.style.color, app.tree), brand) >= 4.5);
  }
});

test("null or primitive list responses show a recoverable error instead of a blank screen or spinner", async () => {
  for (const invalid of [null, false, 0, "", "unexpected", []]) {
    const app = harness(); app.fixture.data = invalid; await app.render();
    assert.match(text(app.tree), /invalid response/); assert(button(app, "Try again"));
    assert.doesNotMatch(text(app.tree), /Loading setup records/);
  }
  const app = harness(); app.fixture.data = undefined; app.fixture.loadError = new Error("The server returned an empty response (HTTP 500). Refresh and try again.");
  await app.render(); assert.match(text(app.tree), /empty response \(HTTP 500\)/); assert(button(app, "Try again"));
});
