import fs from "node:fs";
import test from "node:test";
import assert from "node:assert/strict";
import { BUSINESS_SETUP_SECTIONS, buildBusinessSetupPayload, createBusinessSetupValues, filterBusinessSetupRows, normalizeBusinessSetupCatalog, validateBusinessSetupValues } from "../businessSetup.js";
import { businessSetupFixture } from "./businessSetupFixtures.mjs";

test("manual forms match audited CSV fields and exclude local IDs and managed audit columns", () => {
  for (const section of BUSINESS_SETUP_SECTIONS) {
    const columns = fs.readFileSync(new URL(`../../../database/${section.table}.csv`, import.meta.url), "utf8").split(/\r?\n/)[0].split(",");
    assert.deepEqual(columns.filter((name) => !["ID", "seq", "usertracker", "createdtime"].includes(name)), section.fields);
  }
});

test("blank creation uses metadata defaults and all input values remain strings", () => {
  const tables = normalizeBusinessSetupCatalog(businessSetupFixture());
  const values = createBusinessSetupValues(tables[0]);
  assert.equal(values.Category_Code, ""); assert.equal(values.Status, "Active"); assert.equal(values.Print_Color1, "0");
  assert(Object.values(values).every((value) => typeof value === "string"));
});

test("updates preserve immutable keys and optimistic version, while ignoring hidden and extra inputs", () => {
  const table = normalizeBusinessSetupCatalog(businessSetupFixture())[0];
  const row = table.rows[0];
  const payload = buildBusinessSetupPayload(table, { ...row.values, Category_Code: "ATTACK", Category_Name: "Updated", ID: 99, usertracker: "forged", createdtime: "forged", extra: "x" }, row);
  assert.equal(payload.action, "update"); assert.equal(payload.id, "11"); assert.equal(payload.version, row.version);
  assert.equal(payload.values.Category_Code, "CAT-1"); assert.equal(payload.values.Category_Name, "Updated");
  assert.deepEqual(Object.keys(payload.values), BUSINESS_SETUP_SECTIONS[0].fields);
  assert.throws(() => buildBusinessSetupPayload(table, row.values, { ...row, version: "" }), /Refresh/);
});

test("exact numeric codes, descriptive whitespace, and legacy dates survive unchanged", () => {
  const tables = normalizeBusinessSetupCatalog(businessSetupFixture());
  const corporation = { ...createBusinessSetupValues(tables[1]), Corp_Code: "9007199254740991", Corp_Name: "  Original  ", Corp_Address: " A\nB " };
  const payload = buildBusinessSetupPayload(tables[1], corporation);
  assert.equal(payload.values.Corp_Code, "9007199254740991");
  assert.equal(payload.values.Corp_Name, "  Original  "); assert.equal(payload.values.Corp_Address, " A\nB ");
  const values = createBusinessSetupValues(tables[2], tables[2].rows[0]);
  assert.equal(values.Date_Open, "0000-00-00"); assert.equal(values.Corp_Code, "");
  assert.equal(buildBusinessSetupPayload(tables[2], values, tables[2].rows[0]).values.Date_Open, "0000-00-00");
});

test("validation checks actual text length, required values and numeric bounds without coercing state", () => {
  const table = normalizeBusinessSetupCatalog(businessSetupFixture())[0];
  table.fields.find((field) => field.name === "Category_Name").max_length = 4;
  const values = { ...table.rows[0].values, Category_Name: " abc ", Category_Code: " ", Print_Color1: "256", Print_Color2: "1.5", Print_Color3: "-1" };
  const errors = validateBusinessSetupValues(table, values);
  for (const field of ["Category_Name", "Category_Code", "Print_Color1", "Print_Color2", "Print_Color3"]) assert(errors[field]);
  assert.equal(values.Print_Color1, "256");
});

test("missing metadata cannot silently hide fields, and search handles blank/null values", () => {
  const fixture = businessSetupFixture(); fixture.tables[0].fields.pop();
  assert.throws(() => normalizeBusinessSetupCatalog(fixture), /fields could not be loaded/);
  const rows = [{ values: { name: "Sample Store", note: null } }, { values: { code: "001" } }];
  assert.equal(filterBusinessSetupRows(rows, "store").length, 1);
  assert.equal(filterBusinessSetupRows(rows, "001")[0], rows[1]);
});
