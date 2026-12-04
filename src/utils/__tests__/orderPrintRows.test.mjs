import assert from "node:assert/strict";
import test from "node:test";
import { getOrderPrintLabel, getOrderPrintRows, withOrderPrintLabels } from "../../../electron/orderPrintRows.mjs";

const instruction = '2-flavor pizza 12": 5 CHEESE + ALL MEAT\nSauce on the side';
const copy = (value) => structuredClone(value);
function freeze(value) {
  if (value && typeof value === "object") {
    Object.values(value).forEach(freeze);
    Object.freeze(value);
  }
  return value;
}

function legacy(firstQuantity = 1, secondQuantity = firstQuantity) {
  return [
    { ID: 1, product_id: "cheese", item_name: '5 CHEESE HALF 12"', sales_quantity: firstQuantity,
      selling_price: 250, item_instruction: instruction },
    { ID: 2, product_id: "meat", item_name: 'ALL MEAT 12" HALF', sales_quantity: secondQuantity,
      selling_price: 325, item_instruction: instruction },
  ].map((row) => ({ ...row, transaction_id: "TX-1", item_category: "PIZZA HALF", unit_of_measure: "PC",
    vatable: "Yes", isDiscountable: "Yes", order_status: "ACTIVE" }));
}

function snapshot(count = 1, id = "selection-123") {
  const shared = { selection_id: id, group_name: "Pizza", size: '12"', portion: "half_and_half",
    variants: ["cheese", "meat"], variant_names: ["5 CHEESE", "ALL MEAT"], unit_count: count,
    pricing_category: "DINE-IN", whole_prices: { cheese: 500, meat: 650 }, unit_price: 575,
    group_label: 'Pizza · 12" · Half & half: 5 CHEESE / ALL MEAT', sales_type: "DINE-IN" };
  return legacy().map((row, index) => ({ ...row,
    // The installed backend deliberately replaces the original product name.
    item_name: `${shared.group_label} [${index + 1}/2: ${shared.variant_names[index]}]`,
    item_category: "PIZZA", sales_quantity: count / 2, selling_price: index ? 650 : 500,
    item_instruction: "Sauce on the side",
    group_selection: { ...copy(shared), part_index: index,
      recipe_snapshot: { size_id: index ? "meat-12" : "cheese-12", components: [] } },
  }));
}

function assertSeparate(items, message) {
  const rows = getOrderPrintRows(items);
  assert.equal(rows.length, items.length, message);
  rows.forEach((row, index) => {
    assert.equal(row.combined, false, message);
    assert.equal(row.source, items[index], message);
    assert.deepEqual(row.sources, [items[index]], message);
  });
}

test("legacy equal HALF quantities produce one sample-style row without mutating data", () => {
  const items = freeze(legacy(2));
  const before = JSON.stringify(items);
  const [row] = getOrderPrintRows(items);
  assert.equal(row.name, '2 FLVRS 12"');
  assert.equal(row.flavors, "5 Cheese, All Meat");
  assert.equal(row.quantity, 2);
  assert.equal(row.unitPrice, 575);
  assert.equal(row.amount, 1150);
  assert.equal(row.instruction, "Sauce on the side");
  assert.equal(row.combined, true);
  assert.equal(row.source, items[0]);
  assert.deepEqual(row.sources, items);
  assert.equal(JSON.stringify(items), before);
});

test("legacy unequal quantities, partial pairs and unproven names remain separate", () => {
  assertSeparate(legacy(1, 2));
  assertSeparate(legacy().slice(0, 1));
  const wrongName = legacy();
  wrongName[1].item_name = 'ALL MEAT WHOLE 12"';
  assertSeparate(wrongName);
  const oneFlavor = legacy();
  oneFlavor[1].product_id = oneFlavor[0].product_id;
  assertSeparate(oneFlavor);
});

test("legacy pairing respects taxes, discounts, instructions, statuses and transaction boundaries", () => {
  for (const [field, value] of [
    ["vatable", "No"], ["isDiscountable", "No"], ["discount_rate", 10], ["order_status", "VOID"],
    ["item_instruction", `${instruction}\nExtra sauce`], ["transaction_id", "TX-2"],
    ["isLoadedFromDB", true], ["unit_of_measure", "KG"], ["item_category", "PASTA HALF"],
  ]) {
    const items = legacy();
    items[1][field] = value;
    assertSeparate(items, field);
  }
});

test("legacy repeated balanced batches sum their whole counts and saved amounts", () => {
  const items = [...legacy(1), ...legacy(2)];
  const [row] = getOrderPrintRows(items);
  assert.equal(getOrderPrintRows(items).length, 1);
  assert.equal(row.quantity, 3);
  assert.equal(row.amount, 1725);
  assert.equal(row.unitPrice, 575);
  assert.deepEqual(row.sources, items);
  items[2].selling_price = 251;
  assertSeparate(items, "different prices for one SKU make repeated batches ambiguous");
});

test("legacy malformed or inconsistent protected headers never manufacture a pair", () => {
  for (const header of [
    '2-flavor pizza 0": 5 CHEESE + ALL MEAT', '2-flavor pizza 12": 5 CHEESE + OTHER',
    '2-flavor pizza 14": 5 CHEESE + ALL MEAT', '2-flavor pizza 12": 5 CHEESE',
    'Two flavors 12": 5 CHEESE + ALL MEAT', '2-flavor pizza 12": ALL MEAT + ALL MEAT',
  ]) {
    const items = legacy().map((row) => ({ ...row, item_instruction: header }));
    assertSeparate(items, header);
  }
  const reversed = legacy().reverse();
  assert.equal(getOrderPrintRows(reversed)[0].flavors, "5 Cheese, All Meat", "header order controls flavor labels");
});

test("legacy chicken sizes and wings platters retain their established pair labels", () => {
  const chicken = legacy().map((row, index) => ({ ...row,
    item_name: index ? "GJ FRIED CHICKEN SOLO HALF" : "BUFFALO WINGS SOLO SPICY HALF",
    item_category: index ? "GJ FRIED CHICKEN HALF" : "BUFFALO WINGS HALF",
    item_instruction: "2-flavor chicken Solo: BUFFALO WINGS Spicy + GJ FRIED CHICKEN",
  }));
  assert.equal(getOrderPrintRows(chicken)[0].name, "2 FLVRS SOLO");
  assert.equal(getOrderPrintRows(chicken)[0].flavors, "Buffalo Wings Spicy, GJ Fried Chicken");
  const platter = legacy().map((row, index) => ({ ...row,
    item_name: index ? "JAMAICAN JERK HALF" : "HONEY GARLIC HALF", item_category: "CHICKEN WINGS PLATTER HALF",
    item_instruction: "2-flavor chicken wings platter: HONEY GARLIC + JAMAICAN JERK",
  }));
  assert.equal(getOrderPrintRows(platter)[0].name, "2 FLVRS WHOLE PLATTER");
  assert.equal(getOrderPrintRows(platter)[0].flavors, "Honey Garlic, Jamaican Jerk");
});

test("ordinary named rows keep useful fallbacks and original monetary values", () => {
  const inputs = [
    { name: "", item_name: "Soup", quantity: 2, price: 50 },
    { originalName: "Salad", quantity: 1, price: 75 },
    { product_id: "SOUP-SKU", quantity: 1, price: 20 },
    { code: "DRINK-SKU", quantity: 1, price: 30 }, "Fried Rice",
  ];
  assert.deepEqual(getOrderPrintRows(inputs).map((row) => row.name), ["Soup", "Salad", "SOUP-SKU", "DRINK-SKU", "Fried Rice"]);
  assert.deepEqual(getOrderPrintRows(inputs).slice(0, 4).map((row) => row.amount), [100, 75, 20, 30]);
  assert.deepEqual(getOrderPrintRows(null), []);
});

test("explicit snapshots combine fractional saved rows using canonical flavor names", () => {
  const items = freeze(snapshot());
  const before = JSON.stringify(items);
  const rows = getOrderPrintRows(items);
  assert.equal(rows.length, 1);
  assert.equal(rows[0].name, '2 FLVRS 12"');
  assert.equal(rows[0].flavors, "5 Cheese, All Meat");
  assert.equal(rows[0].quantity, 1);
  assert.equal(rows[0].amount, 575);
  assert.equal(rows[0].unitPrice, 575);
  assert.equal(rows[0].instruction, "Sauce on the side");
  assert.deepEqual(rows[0].sources, items);
  assert.equal(JSON.stringify(items), before);
});

test("explicit count, flavor order and interleaved ordinary rows are retained", () => {
  const [cheese, meat] = snapshot(3);
  const soup = { name: "Soup", quantity: 1, price: 50 };
  const rows = getOrderPrintRows([meat, soup, cheese]);
  assert.equal(rows.length, 2);
  assert.equal(rows[0].source, meat);
  assert.equal(rows[0].flavors, "5 Cheese, All Meat");
  assert.equal(rows[0].quantity, 3);
  assert.equal(rows[0].amount, 1725);
  assert.equal(rows[0].unitPrice, 575);
  assert.equal(rows[1].source, soup);
});

test("explicit saved subtotals and renderer callbacks remain authoritative", () => {
  const items = snapshot(2).map((row, index) => ({ ...row, subtotal: index ? 480 : 420 }));
  const [stored] = getOrderPrintRows(items);
  assert.equal(stored.amount, 900);
  assert.equal(stored.quantity, 2);
  assert.equal(stored.unitPrice, 450);
  const [custom] = getOrderPrintRows(items, {
    quantity: (item) => Number(item.sales_quantity), unitPrice: (item) => Number(item.selling_price),
    lineAmount: (item) => Number(item.subtotal) / 2,
  });
  assert.equal(custom.amount, 450);
  assert.equal(custom.unitPrice, 225);
  const [free] = getOrderPrintRows(snapshot().map((row) => ({ ...row, selling_price: 0 })));
  assert.equal(free.amount, 0);
  assert.equal(free.unitPrice, 0);
});

test("explicit pairs stay within selection IDs and transaction scopes", () => {
  const first = snapshot(1, "selection-one");
  const second = snapshot(2, "selection-two");
  const rows = getOrderPrintRows([first[0], second[0], first[1], second[1]]);
  assert.deepEqual(rows.map((row) => row.quantity), [1, 2]);
  assert.deepEqual(rows.map((row) => row.amount), [575, 1150]);
  const otherTransaction = snapshot().map((row) => ({ ...row, transaction_id: "TX-2" }));
  assert.equal(getOrderPrintRows([...snapshot(), ...otherTransaction]).length, 2);
  for (const [field, value] of [["transaction_id", "TX-2"], ["Category_Code", "OTHER"],
    ["Unit_Code", "OTHER"], ["isLoadedFromDB", true]]) {
    const items = snapshot();
    items[1][field] = value;
    assertSeparate(items, field);
  }
});

test("explicit incomplete, repeated or duplicate-part selections remain as original rows", () => {
  assertSeparate(snapshot().slice(0, 1));
  assertSeparate([...snapshot(), ...snapshot()], "repeated selection ID is ambiguous");
  const duplicate = snapshot();
  duplicate[1].group_selection.part_index = 0;
  assertSeparate(duplicate);
  const partialRefund = snapshot();
  partialRefund[0].sales_quantity = 0.25;
  assertSeparate(partialRefund, "partial quantities cannot display a full selected item");
});

test("explicit pairs reject mismatched snapshot fields, product codes and boundaries", () => {
  for (const [field, value] of [
    ["selection_id", "different-id"], ["size", '14"'], ["unit_count", 2], ["group_name", "Chicken"],
    ["portion", "half"], ["part_index", "1"], ["variants", ["meat", "cheese"]],
    ["variant_names", ["5 CHEESE", "HAM"]], ["unit_price", 576], ["pricing_category", "TAKEOUT"],
    ["schema_version", 2], ["new_snapshot_metadata", "different"],
  ]) {
    const items = snapshot();
    items[1].group_selection[field] = value;
    assertSeparate(items, field);
  }
  for (const [field, value] of [
    ["product_id", "another-sku"], ["vatable", "No"], ["isDiscountable", "No"],
    ["order_status", "VOID"], ["status", "REFUND"], ["item_instruction", "Different sauce"],
    ["unit_of_measure", "KG"], ["selling_price", NaN], ["subtotal", Infinity],
  ]) {
    const items = snapshot();
    items[1][field] = value;
    assertSeparate(items, field);
  }
});

test("explicit malformed snapshots never fall through to the legacy quantity convention", () => {
  for (const selection of ["invalid", {}, { selection_id: "bad" },
    { ...snapshot()[0].group_selection, portion: "whole" }]) {
    const items = legacy().map((row) => ({ ...row, group_selection: copy(selection) }));
    assertSeparate(items);
  }
  for (const [field, value] of [
    ["variants", ["cheese", "cheese"]], ["variant_names", ["Same", "SAME"]],
    ["variant_names", ["", "All Meat"]], ["unit_count", 0], ["unit_count", 1.5],
    ["unit_count", 10001], ["size", ""], ["size", '0"'], ["size", "Large\nSmall"], ["size", "<Large>"],
  ]) {
    const items = snapshot();
    items.forEach((row) => { row.group_selection[field] = value; });
    assertSeparate(items, field);
  }
});

test("explicit snapshot matching ignores object key order and per-part recipe details", () => {
  const items = snapshot();
  items[1].group_selection = Object.fromEntries(Object.entries(items[1].group_selection).reverse());
  items[1].group_selection.whole_prices = { meat: 650, cheese: 500 };
  items[1].group_selection.recipe_snapshot.components = [{ ingredient: "meat", quantity: 5 }];
  assert.equal(getOrderPrintRows(items).length, 1);
  const withSizes = snapshot();
  withSizes.forEach((row) => Object.assign(row.group_selection, { schema_version: 2,
    variant_options: [{ product_id: "cheese", size_id: "cheese-12" }, { product_id: "meat", size_id: "meat-12" }] }));
  assert.equal(getOrderPrintRows(withSizes).length, 1);
  withSizes[1].group_selection.variant_options[1].size_id = "meat-14";
  assertSeparate(withSizes);
});

test("explicit sizes normalize inches and preserve configured named sizes in print labels", () => {
  for (const [size, expected] of [['12 inches', '12"'], ['12″', '12"'], ['12', '12"'],
    ['Solo', 'SOLO'], ['Large', 'LARGE'], ['Whole Platter', 'WHOLE PLATTER']]) {
    const items = snapshot();
    items.forEach((row) => { row.group_selection.size = size; });
    const labels = withOrderPrintLabels(items);
    assert.equal(getOrderPrintRows(items)[0].name, `2 FLVRS ${expected}`);
    labels.forEach((label) => assert.deepEqual(getOrderPrintLabel(label), {
      name: `2 FLVRS ${expected}`, flavors: "5 Cheese, All Meat",
    }));
  }
});

test("print labels add immutable presentation fields without changing QR identity or copy counts", () => {
  for (const source of [legacy(), snapshot()]) {
    const inputs = freeze([...source.map((row, index) => ({ ...row, qrValue: `ITEM:${row.product_id}`,
      qrCopyPerItem: 2, qrCopyNumber: 1, qrItemNumber: index + 1 })), { name: "Soup", quantity: 1, price: 50 }]);
    const before = JSON.stringify(inputs);
    const labels = withOrderPrintLabels(inputs);
    assert.equal(labels.length, inputs.length);
    assert.equal(labels[2], inputs[2]);
    for (let index = 0; index < 2; index += 1) {
      assert.notEqual(labels[index], inputs[index]);
      const { printCombinationName, printCombinationFlavors, ...unchanged } = labels[index];
      assert.equal(printCombinationName, '2 FLVRS 12"');
      assert.equal(printCombinationFlavors, "5 Cheese, All Meat");
      assert.deepEqual(unchanged, inputs[index]);
    }
    assert.equal(JSON.stringify(inputs), before);
  }
  assert.deepEqual(withOrderPrintLabels(null), []);
  assert.deepEqual(getOrderPrintLabel({ item_name: "Soup", printCombinationName: "2 FLVRS <script>",
    printCombinationFlavors: "Ignored" }), { name: "Soup", flavors: "" });
});
