import assert from "node:assert/strict";
import test from "node:test";
import { mergeOrderPrintItems, prepareOrderPrintItems } from "../prepareOrderPrintItems.js";

const transaction = { transaction_id: "1001", Category_Code: "CAT", Unit_Code: "UNIT" };
const instruction = '2-flavor pizza 12": 5 CHEESE + ALL MEAT';
const clone = (value) => structuredClone(value);
const sourceItems = () => [
  { ID: "11", transaction_id: "1001", product_id: "CHEESE", item_name: '5 CHEESE HALF 12"',
    sales_quantity: "1", selling_price: "250.00", subtotal: "240", vatable: "Yes", isDiscountable: "No" },
  { ID: "12", transaction_id: "1001", product_id: "MEAT", item_name: 'ALL MEAT HALF 12"',
    sales_quantity: "1", selling_price: "325.00", subtotal: "315", vatable: "Yes", isDiscountable: "No" },
];
const responseFor = (items = sourceItems()) => ({
  summary: { transaction_id: 1001, allergy_notes: "Never copy", special_instructions: "Never copy" },
  order_details: items.map((item) => ({ ...clone(item), Category_Code: "CAT", Unit_Code: "UNIT",
    item_instruction: instruction, item_category: "PIZZA HALF", item_name: "Do not overwrite print names",
    subtotal: 999, vatable: "No", isDiscountable: "Yes", allergy_notes: "Never copy", special_instructions: "Never copy" })),
});
const success = (response) => ({ ok: true, json: async () => response });
const snapshotFor = (index) => ({ selection_id: "saved-selection", group_name: "Pizza", size: '12"',
  portion: "half_and_half", variants: ["CHEESE", "MEAT"], variant_names: ["5 CHEESE", "ALL MEAT"],
  unit_count: 2, part_index: index, unit_price: 575 });
function frozen(value) {
  if (value && typeof value === "object") {
    Object.values(value).forEach(frozen);
    Object.freeze(value);
  }
  return value;
}

test("pure merge copies only missing print metadata into immutable matched row clones", () => {
  const items = frozen(sourceItems());
  const response = frozen(responseFor());
  const before = JSON.stringify({ items, response });
  const enriched = mergeOrderPrintItems({ transaction, items, response });
  assert.notEqual(enriched, items);
  enriched.forEach((item, index) => {
    const { item_instruction, item_category, ...unchanged } = item;
    assert.equal(item_instruction, instruction);
    assert.equal(item_category, "PIZZA HALF");
    assert.deepEqual(unchanged, items[index], "names, amounts, taxes and all original fields remain unchanged");
    assert.equal(item.allergy_notes, undefined);
    assert.equal(item.special_instructions, undefined);
  });
  assert.equal(JSON.stringify({ items, response }), before);
});

test("existing item instructions, category and group snapshots are never overwritten", () => {
  const items = sourceItems();
  items[0].itemInstruction = "Existing chef note";
  items[0].item_category = "Existing category";
  items[1].group_selection = { existing: "snapshot" };
  const response = responseFor();
  response.order_details.forEach((item, index) => { item.group_selection = snapshotFor(index); });
  const enriched = mergeOrderPrintItems({ transaction, items, response });
  assert.equal(enriched[0].itemInstruction, "Existing chef note");
  assert.equal(enriched[0].item_instruction, undefined);
  assert.equal(enriched[0].item_category, "Existing category");
  assert.equal(enriched[1].group_selection, items[1].group_selection);
  assert.notEqual(enriched[0].group_selection, response.order_details[0].group_selection);
  enriched[0].group_selection.variant_names[0] = "Print clone only";
  assert.equal(response.order_details[0].group_selection.variant_names[0], "5 CHEESE");
});

test("merge matches exact detail IDs even when endpoint rows arrive in another order", () => {
  const items = sourceItems();
  const response = responseFor();
  response.order_details.reverse();
  response.order_details[0].item_instruction = "Meat note";
  response.order_details[1].item_instruction = "Cheese note";
  const enriched = mergeOrderPrintItems({ transaction, items, response });
  assert.deepEqual(enriched.map((item) => item.item_instruction), ["Cheese note", "Meat note"]);
});

test("cart aliases may match the same saved ID, quantity and price without being rewritten", () => {
  const items = sourceItems().map((item) => ({ databaseID: Number(item.ID), code: item.product_id,
    quantity: Number(item.sales_quantity), price: Number(item.selling_price), name: item.item_name }));
  const enriched = mergeOrderPrintItems({ transaction, items, response: responseFor() });
  assert.equal(enriched[0].item_instruction, instruction);
  assert.equal(enriched[0].databaseID, 11);
  assert.equal(enriched[0].quantity, 1);
  assert.equal(enriched[0].price, 250);
  assert.equal(enriched[0].ID, undefined);
});

test("mismatched or stale identities and financial values reject the entire enrichment", () => {
  for (const [field, value] of [["ID", "999"], ["product_id", "OTHER"], ["transaction_id", "1002"],
    ["sales_quantity", 2], ["selling_price", 251], ["Category_Code", "OTHER"], ["Unit_Code", "OTHER"]]) {
    const items = sourceItems();
    const response = responseFor();
    response.order_details[1][field] = value;
    assert.equal(mergeOrderPrintItems({ transaction, items, response }), items, field);
  }
  for (const [field, value] of [["transaction_id", "1002"], ["Category_Code", "OTHER"], ["Unit_Code", "OTHER"],
    ["databaseID", "999"], ["code", "OTHER"], ["quantity", 2], ["price", 251]]) {
    const items = sourceItems();
    items[0][field] = value;
    assert.equal(mergeOrderPrintItems({ transaction, items, response: responseFor() }), items, field);
  }
});

test("missing scopes, duplicate IDs, partial matches and archived responses leave originals intact", () => {
  for (const change of [
    (response) => { delete response.order_details[0].Category_Code; },
    (response) => { response.order_details.push(clone(response.order_details[0])); },
    (response) => { response.order_details.pop(); },
    (response) => { response.order_details = []; },
    (response) => { response.summary.transaction_id = 1002; },
    (response) => { response.summary.Unit_Code = "OTHER"; },
    (response) => { response.status = "error"; },
    (response) => { response.success = false; },
    (response) => { delete response.summary; },
  ]) {
    const items = sourceItems();
    const response = responseFor();
    change(response);
    assert.equal(mergeOrderPrintItems({ transaction, items, response }), items);
  }
  for (const items of [[...sourceItems(), clone(sourceItems()[0])], sourceItems().map(({ ID, ...item }) => item)]) {
    assert.equal(mergeOrderPrintItems({ transaction, items, response: responseFor() }), items);
  }
});

test("fetch uses one existing GET and returns safely hydrated print-only data", async () => {
  const items = frozen(sourceItems());
  let calls = 0;
  const enriched = await prepareOrderPrintItems({ apiHost: "http://localhost:8080/", transaction, items,
    fetchImpl: async (url, options) => {
      calls += 1;
      assert.equal(url, "http://localhost:8080/api/view_table_transaction.php?transaction_id=1001");
      assert.equal(options.method, "GET");
      assert.equal(options.cache, "no-store");
      assert(options.signal instanceof AbortSignal);
      assert.equal(options.body, undefined);
      return success(responseFor());
    } });
  assert.equal(calls, 1);
  assert.equal(enriched[0].item_instruction, instruction);
  assert.equal(items[0].item_instruction, undefined);
});

test("whole names and integer half-part quantities still fetch saved explicit group metadata", async () => {
  const items = sourceItems().map((item, index) => ({ ...item, item_name: index ? "ALL MEAT" : "5 CHEESE",
    selling_price: index ? 650 : 500 }));
  const response = responseFor(items);
  response.order_details.forEach((row, index) => { row.group_selection = snapshotFor(index); });
  const enriched = await prepareOrderPrintItems({ apiHost: "https://pos.example", transaction, items,
    fetchImpl: async () => success(response) });
  assert.deepEqual(enriched.map((item) => item.group_selection.part_index), [0, 1]);
  assert.deepEqual(enriched.map((item) => item.sales_quantity), ["1", "1"]);
  assert.deepEqual(enriched.map((item) => item.selling_price), [500, 650]);
});

test("complete metadata, missing identities and invalid numeric transaction IDs skip networking", async () => {
  const noFetch = () => assert.fail("No metadata request should be made");
  const completeLegacy = sourceItems().map((item) => ({ ...item, item_instruction: instruction }));
  const completeGroups = sourceItems().map((item, index) => ({ ...item, group_selection: snapshotFor(index) }));
  for (const items of [[], completeLegacy, completeGroups, sourceItems().map(({ ID, ...item }) => item)]) {
    assert.equal(await prepareOrderPrintItems({ apiHost: "http://localhost", transaction, items, fetchImpl: noFetch }), items);
  }
  for (const id of ["TX-1", "0", "-1", "1.5", "9007199254740992", "001", ""]) {
    const items = sourceItems();
    assert.equal(await prepareOrderPrintItems({ apiHost: "http://localhost", transaction: { transaction_id: id }, items,
      fetchImpl: noFetch }), items);
  }
  for (const apiHost of ["", "not a host", "file:///tmp"]) {
    const items = sourceItems();
    assert.equal(await prepareOrderPrintItems({ apiHost, transaction, items, fetchImpl: noFetch }), items);
  }
});

test("HTTP errors, malformed JSON and network failures return the exact original array", async () => {
  for (const fetchImpl of [
    async () => ({ ok: false }), async () => { throw new Error("Offline"); },
    async () => ({ ok: true, json: async () => { throw new SyntaxError("Invalid JSON"); } }),
    async () => success({ summary: {}, order_details: [] }),
  ]) {
    const items = sourceItems();
    assert.equal(await prepareOrderPrintItems({ apiHost: "http://localhost", transaction, items, fetchImpl }), items);
  }
});

test("the five-second deadline aborts and releases even a fetch that ignores cancellation", async (context) => {
  context.mock.timers.enable({ apis: ["setTimeout"] });
  const items = sourceItems();
  let signal;
  const pending = prepareOrderPrintItems({ apiHost: "http://localhost", transaction, items,
    fetchImpl: (_url, options) => { signal = options.signal; return new Promise(() => {}); } });
  context.mock.timers.tick(5000);
  assert.equal(await pending, items);
  assert.equal(signal.aborted, true);
});
