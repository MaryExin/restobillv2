const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const { EventEmitter } = require("node:events");
const { test } = require("node:test");
const vm = require("node:vm");

const electronDirectory = path.resolve(__dirname, "..");
const mainFilename = path.join(electronDirectory, "main.cjs");
const mainSource = fs.readFileSync(mainFilename, "utf8");

async function loadPrinting({ categories = {}, printerConfig = "" } = {}) {
  const handlers = new Map();
  const printed = [];
  const errors = [];
  const app = new EventEmitter();
  Object.assign(app, {
    isPackaged: false,
    whenReady: () => Promise.resolve(),
    getPath: () => "/fake-user-data",
    quit() {},
  });
  class Window extends EventEmitter {
    constructor() { super(); this.webContents = { openDevTools() {} }; }
    maximize() {}
    loadURL() {}
    static getAllWindows() { return []; }
  }
  const electron = {
    app, BrowserWindow: Window,
    ipcMain: { handle: (name, handler) => handlers.set(name, handler), on() {} },
    protocol: { registerSchemesAsPrivileged() {} },
    session: { defaultSession: { webRequest: { onHeadersReceived() {} } } },
    screen: {}, dialog: {},
    Menu: { getApplicationMenu: () => null, buildFromTemplate: () => ({ append() {} }), setApplicationMenu() {} },
    MenuItem: class { constructor(options) { Object.assign(this, options); } },
    shell: {},
  };
  const context = vm.createContext({
    require: (name) => {
      if (name === "electron") return electron;
      if (name === "./standalone-routing.cjs") return require(path.join(electronDirectory, "standalone-routing.cjs"));
      if (name === "./system-updater.cjs") return { registerSystemUpdater: () => ({ check: async () => {} }) };
      if (name === "./qrOrderingServer.cjs") return { QrOrderingServer: class {
        start() { return Promise.resolve({ running: true }); }
        stop() { return Promise.resolve({ running: false }); }
      } };
      if (name === "fs") return {
        existsSync: () => true,
        readFileSync: (filename) => filename.endsWith("printer_categories.json")
          ? JSON.stringify(categories)
          : filename.endsWith("printer.txt") ? printerConfig : "{}",
      };
      if (name === "net") return { Socket: class {
        constructor() { throw new Error("Tests must not contact a printer"); }
      } };
      if (name === "serialport" || name === "escpos-usb") {
        throw new Error("Tests must not contact a printer");
      }
      return require(name);
    },
    process: { platform: "win32", resourcesPath: "/test-resources", on() {} },
    __dirname: electronDirectory,
    Buffer, setTimeout, clearTimeout,
    console: { log() {}, error: (...args) => errors.push(args), warn() {} },
    capturePrint: async (buffer, options) => {
      assert(Buffer.isBuffer(buffer), "print transport receives rendered bytes, not a Promise");
      printed.push({ text: buffer.toString("ascii"), buffer, options });
      return { success: true };
    },
  });
  // Use Node's actual module loader so the cached CJS -> ESM import resolves
  // the same shared formatter used by the app. All printer/file I/O is isolated.
  vm.runInContext(mainSource, context, {
    filename: mainFilename,
    importModuleDynamically: vm.constants.USE_MAIN_CONTEXT_DEFAULT_LOADER,
  });
  vm.runInContext("writeEscposBuffer = capturePrint;", context);
  await new Promise((resolve) => setImmediate(resolve));
  return { handlers, printed, errors, context };
}

function deepFreeze(value) {
  if (value && typeof value === "object") {
    for (const child of Object.values(value)) deepFreeze(child);
    Object.freeze(value);
  }
  return value;
}

function orderItem(name, id, price = 267.5) {
  return {
    name, item_name: name, product_id: id, code: id,
    item_category: "CHICKEN WINGS PLATTER", quantity: 2, sales_quantity: 2,
    qty: 2, price, selling_price: price, amount: price * 2,
    unit_of_measure: "PCS", isDiscountable: "Yes", vatable: "Yes",
    itemInstruction: "Sauce on side", qrValue: `QR:${id}`,
  };
}

function pizzaPair(quantity = 1) {
  return [
    orderItem('5 CHEESE 12" HALF', "5CHEESE-HALF", 267.5),
    orderItem('ALL MEAT HALF 12"', "ALLMEAT-HALF", 300),
  ].map((item) => ({
    ...item, item_category: "PIZZA HALF", quantity, sales_quantity: quantity, qty: quantity,
    subtotal: item.price * quantity,
    itemInstruction: '2-flavor pizza 12": 5 CHEESE + ALL MEAT\nSauce on side',
  }));
}

test("every itemized ESC/POS receipt labels combinations without changing raw items or amounts", async () => {
  const { handlers, printed, errors, context } = await loadPrinting();
  const items = [
    orderItem('5 CHEESE 12" HALF', "PIZZA-HALF"),
    orderItem("5 ALARM HALF", "WINGS-HALF"),
    orderItem("HALF FRIED CHICKEN", "CHICKEN", 429),
    orderItem('5 CHEESE 12"', "WHOLE", 700),
  ];
  const data = deepFreeze({
    items, detailedproduct: items, table: "TEST", total: 3328,
    transaction: { transaction_id: "TEST-ONLY", Discount: 0 },
    computed: { grossTotal: 3328, netAfterDiscount: 3328, amountDue: 3328 },
    totals: { qty: 8, amount: 3328 },
  });
  const before = JSON.stringify(data);
  const firstImport = vm.runInContext("loadOrderItemDisplayName()", context);
  assert.equal(firstImport, vm.runInContext("loadOrderItemDisplayName()", context));
  await firstImport;

  const channels = [
    "print-escpos", "print-escpos-duplicate", "print-escposdiscount",
    "print-escpospospaymentreceipt", "print-escpossalesperproduct",
    "print-escposbilling", "print-escpos-void-refund",
  ];
  for (const channel of channels) {
    const result = await handlers.get(channel)({}, data);
    assert.equal(result.success, true, `${channel}: ${JSON.stringify(errors)}`);
    const text = printed.at(-1).text.toUpperCase();
    assert.equal((text.match(/\(COMBINE/g) || []).length, 2, `${channel} labels both original half SKUs`);
    assert.equal((text.match(/\bHALF\b/g) || []).length, 1, `${channel} retains only the unrelated Half chicken name`);
    if (channel === "print-escpos" || channel === "print-escpos-duplicate") {
      assert.equal((text.match(/2X/g) || []).length, 4, "kitchen quantities remain intact");
      assert.match(text, /SAUCE ON SIDE/);
    } else {
      assert.equal((text.match(/535\.00/g) || []).length, 2, `${channel} preserves each half row's quantity times price`);
      assert.match(text, /858\.00/);
      assert.match(text, /1,400\.00/);
    }
    assert.equal(JSON.stringify(data), before, `${channel} does not mutate the original print payload`);
  }
  assert.equal(printed.length, channels.length);
  assert.equal(errors.length, 0);
});

test("category-routed kitchen printing retains routing and formats every printer buffer", async () => {
  const { handlers, printed, errors } = await loadPrinting({ categories: {
    newTransaction: {
      lan: { categories: ["PIZZA HALF"], connection: "network:192.0.2.1:9100" },
      usb: { categories: ["CHICKEN WINGS PLATTER"], connection: "usb:auto" },
    },
  } });
  const pizza = { ...orderItem('5 CHEESE HALF 12"', "PIZZA-HALF"), item_category: "PIZZA HALF" };
  const data = deepFreeze({ items: [pizza, orderItem("5 ALARM HALF", "WINGS-HALF")] });
  const result = await handlers.get("print-escpos")({}, data);
  assert.equal(result.success, true, JSON.stringify(errors));
  assert.equal(printed.length, 2);
  assert.match(printed[0].text, /ORDER SUMMARY - PIZZA \(COMBINE FLAVOR\)/);
  assert.match(printed[0].text, /-- PIZZA \(COMBINE FLAVOR\) --/);
  assert.match(printed[1].text.replace(/\s+/g, " "), /ORDER SUMMARY - CHICKEN WINGS PLATTER/);
  assert.doesNotMatch(printed[0].text, /PIZZA HALF/);
  for (const output of printed) {
    assert.match(output.text, /\(COMBINE/);
    assert.match(output.text, /FLAVOR\)/);
  }
  assert.equal(data.items[0].name, '5 CHEESE HALF 12"');
  assert.equal(data.items[0].item_category, "PIZZA HALF");
  assert.equal(errors.length, 0);
});

test("shared printer headings format each category while preserving raw group identities", async () => {
  const { handlers, printed, errors } = await loadPrinting({ categories: {
    newTransaction: {
      lan: { categories: ["PIZZA HALF", "CHICKEN WINGS PLATTER HALF"], connection: "network:192.0.2.1:9100" },
    },
  } });
  const data = deepFreeze({ items: [
    { ...orderItem('5 CHEESE 12" HALF', "PIZZA-HALF"), item_category: "PIZZA HALF" },
    { ...orderItem("5 ALARM HALF", "WINGS-HALF"), item_category: "CHICKEN WINGS PLATTER HALF" },
  ] });
  const result = await handlers.get("print-escpos")({}, data);
  assert.equal(result.success, true, JSON.stringify(errors));
  assert.equal(printed.length, 1, "both raw categories retain their shared printer routing");
  const text = printed[0].text.replace(/\s+/g, " ");
  assert.match(text, /ORDER SUMMARY - PIZZA \(COMBINE FLAVOR\) \/ CHICKEN WINGS PLATTER \(COMBINE FLAVOR\)/);
  assert.match(text, /-- PIZZA \(COMBINE FLAVOR\) --/);
  assert.match(text, /-- CHICKEN WINGS PLATTER \(COMBINE FLAVOR\) --/);
  assert.doesNotMatch(text, /\bHALF\b/);
  assert.equal(data.items[1].item_category, "CHICKEN WINGS PLATTER HALF");
});

test("long kitchen instructions keep the full combination name above the separate note", async () => {
  const { handlers, printed, errors } = await loadPrinting();
  const item = orderItem('5 CHEESE HALF 12"', "PIZZA-HALF");
  item.itemInstruction = "Please put all extra sauce into a separate container on the side";
  const data = deepFreeze({ items: [item] });
  const result = await handlers.get("print-escpos")({}, data);
  assert.equal(result.success, true, JSON.stringify(errors));
  assert.match(printed[0].text, /5 CHEESE 12" \(COMBINE FLAVOR\)/);
  assert.match(printed[0].text, /2X/);
  assert.match(printed[0].text, /Please put all extra sauce/);
  assert.equal(item.name, '5 CHEESE HALF 12"');
});

test("both QR label formats display the combination label while preserving QR codes and prices", async () => {
  for (const language of ["escpos", "tspl"]) {
    const { handlers, printed, errors } = await loadPrinting({
      printerConfig: `qr_language: ${language}\nqr: network:192.0.2.1:9100`,
    });
    const item = orderItem("5 ALARM HALF", "WINGS-HALF");
    const data = deepFreeze({ items: [item], table: "TEST" });
    const result = await handlers.get("print-escposqr")({}, data);
    assert.equal(result.success, true, JSON.stringify(errors));
    assert.equal(printed.length, 1);
    assert.match(printed[0].text.toUpperCase(), /5 ALARM \(COMBINE FLAVOR\)/);
    assert.match(printed[0].text, /QR:WINGS-HALF/);
    assert.match(printed[0].text, /267\.50/);
    assert.equal(item.name, "5 ALARM HALF");
    assert.equal(errors.length, 0);
  }
});

test("ESC/POS QR titles wrap long flavor names without truncating the combination label", async () => {
  const { handlers, printed, errors } = await loadPrinting({
    printerConfig: "qr_language: escpos\nqr: network:192.0.2.1:9100",
  });
  const item = orderItem('PEPPERONI W/ JALAPENO AND ANCHOVY 16" HALF', "LONG-PIZZA-HALF");
  const data = deepFreeze({ items: [item] });
  const result = await handlers.get("print-escposqr")({}, data);
  assert.equal(result.success, true, JSON.stringify(errors));
  const text = printed[0].text.replace(/\s+/g, " ");
  assert.match(text, /PEPPERONI W\/ JALAPENO AND ANCHOVY 16" \(COMBINE FLAVOR\)/);
  assert.match(text, /QR:LONG-PIZZA-HALF/);
  assert.equal(item.name, 'PEPPERONI W/ JALAPENO AND ANCHOVY 16" HALF');
});

test("paired flavors print as quantity, size and indented flavors on every order receipt", async () => {
  const { handlers, printed, errors } = await loadPrinting();
  const items = pizzaPair();
  const data = deepFreeze({
    items, detailedproduct: items, table: "TEST", total: 567.5,
    transaction: { transaction_id: "PAIR-ONLY", Discount: 0 },
    computed: { grossTotal: 567.5, netAfterDiscount: 567.5, amountDue: 567.5 },
  });
  const before = JSON.stringify(data);
  for (const [channel, extra, kitchen] of [
    ["print-escpos", { printMode: "new" }, true],
    ["print-escpos", { printMode: "additional" }, true],
    ["print-escpos-duplicate", {}, true],
    ["print-escposdiscount", {}, false],
    ["print-escpospospaymentreceipt", {}, false],
    ["print-escpospospaymentreceipt", { isDuplicateCopy: true }, false],
    ["print-escposbilling", {}, false],
    ["print-escpos-void-refund", { type: "void" }, false],
    ["print-escpos-void-refund", { type: "refund" }, false],
  ]) {
    const result = await handlers.get(channel)({}, { ...data, ...extra });
    assert.equal(result.success, true, `${channel}: ${JSON.stringify(errors)}`);
    const text = printed.at(-1).text;
    assert.equal((text.match(/2 FLVRS/g) || []).length, 1, `${channel} emits one combined heading`);
    assert.match(text, /1   2 FLVRS 12"[^\n]*\n    5 Cheese, All Meat\n/, channel);
    assert.doesNotMatch(text, /2-flavor pizza|5 CHEESE 12"|ALL MEAT 12"/, channel);
    if (kitchen) {
      assert.match(text, /    \*\* Sauce on side\n/);
      assert.doesNotMatch(text, /\b1X\b/);
    } else {
      assert.match(text, /1   2 FLVRS 12"[^\n]*567\.50V?\n/);
      assert.doesNotMatch(text, /267\.50|300\.00/);
    }
    assert.equal(JSON.stringify(data), before, `${channel} leaves quantities, prices and SKUs untouched`);
  }
  assert.equal(errors.length, 0);
});

test("void and refund combined lines add stored subtotals while other receipts retain price-times-quantity", async () => {
  const { handlers, printed, errors } = await loadPrinting();
  const items = pizzaPair(2).map((item, index) => ({ ...item, subtotal: index === 0 ? 500 : 550 }));
  const data = deepFreeze({ items, detailedproduct: items, total: 1050 });
  for (const type of ["void", "refund"]) {
    assert.equal((await handlers.get("print-escpos-void-refund")({}, { ...data, type })).success, true);
    assert.match(printed.at(-1).text, /2   2 FLVRS 12"[^\n]*1,050\.00V/);
  }
  assert.equal((await handlers.get("print-escposbilling")({}, data)).success, true, JSON.stringify(errors));
  assert.match(printed.at(-1).text, /2   2 FLVRS 12"[^\n]*1,135\.00/);
  assert.equal(items[0].sales_quantity, 2);
  assert.equal(items[1].subtotal, 550);
});

test("kitchen keeps a combined pair together even when its halves route to different printers", async () => {
  const items = pizzaPair();
  items[1].item_category = "PIZZA";
  const data = deepFreeze({ items });
  const shared = await loadPrinting({ categories: { newTransaction: {
    lan: { categories: ["PIZZA HALF", "PIZZA"], connection: "network:192.0.2.1:9100" },
  } } });
  assert.equal((await shared.handlers.get("print-escpos")({}, data)).success, true, JSON.stringify(shared.errors));
  assert.equal(shared.printed.length, 1);
  assert.match(shared.printed[0].text, /1   2 FLVRS 12"\n    5 Cheese, All Meat/);

  const split = await loadPrinting({ categories: { newTransaction: {
    lan: { categories: ["PIZZA HALF"], connection: "network:192.0.2.1:9100" },
    usb: { categories: ["PIZZA"], connection: "usb:auto" },
  } } });
  assert.equal((await split.handlers.get("print-escpos")({}, data)).success, true, JSON.stringify(split.errors));
  assert.equal(split.printed.length, 2);
  for (const output of split.printed) {
    assert.match(output.text, /1   2 FLVRS 12"\n    5 Cheese, All Meat/);
    // The PIZZA HALF category heading still reads "(COMBINE FLAVOR)"; no
    // single half may print as its own item line.
    assert.doesNotMatch(output.text, /12" \(COMBINE FLAVOR\)/);
    assert.equal((output.text.match(/2 FLVRS/g) || []).length, 1);
  }
});

test("routed chicken pair prints combined when only one half's category is routed", async () => {
  // Matches the receipt: BUFALLO WINGS routed to a kitchen printer while
  // GJ FRIED CHICKEN is not, so the default printer used to get one half and
  // the routed printer the other, each printing a lone "(COMBINE FLAVOR)" line.
  const instruction = "2-flavor chicken Double: GJ FRIED CHICKEN + BUFFALO WINGS Spicy";
  const items = [
    { ...orderItem("GJ FRIED CHICKEN DOUBLE HALF", "GJ-D"), item_category: "GJ FRIED CHICKEN",
      quantity: 1, itemInstruction: instruction },
    { ...orderItem("BUFFALO WINGS DOUBLE SPICY HALF", "BW-DS"), item_category: "BUFALLO WINGS",
      quantity: 1, itemInstruction: instruction },
    { ...orderItem("BOLOGNESE", "BOLO"), item_category: "PASTA", quantity: 1, itemInstruction: "" },
  ];
  const data = deepFreeze({ items });
  const { handlers, printed, errors } = await loadPrinting({ categories: { newTransaction: {
    lan: { categories: ["BUFALLO WINGS", "PASTA"], connection: "network:192.0.2.1:9100" },
  } } });
  assert.equal((await handlers.get("print-escpos")({}, data)).success, true, JSON.stringify(errors));
  assert.equal(printed.length, 2);
  const [kitchen, fallback] = printed.map((output) => output.text);
  for (const text of [kitchen, fallback]) {
    assert.match(text, /1   2 FLVRS DOUBLE\n    GJ Fried Chicken, Buffalo Wings Spicy\n/);
    assert.doesNotMatch(text, /\(COMBINE FLAVOR\)/);
    assert.doesNotMatch(text, /\*\* 2-flavor/);
  }
  assert.match(kitchen, /BOLOGNESE/);
  assert.doesNotMatch(fallback, /BOLOGNESE/);
  assert.equal(data.items[0].item_category, "GJ FRIED CHICKEN");
  assert.equal(errors.length, 0);
});

test("platter and cross-category chicken pairs retain both flavors on kitchen and payment prints", async () => {
  const { handlers, printed, errors } = await loadPrinting();
  const items = [
    { ...orderItem("5 ALARM HALF", "ALARM"), itemInstruction: "2-flavor chicken wings platter: 5 ALARM + GARLIC PARMESAN" },
    { ...orderItem("GARLIC PARMESAN HALF", "GARLIC"), itemInstruction: "2-flavor chicken wings platter: 5 ALARM + GARLIC PARMESAN" },
    { ...orderItem("BUFFALO WINGS SOLO HALF", "BUFFALO"), item_category: "BUFFALO WINGS", itemInstruction: "2-flavor chicken Solo: BUFFALO WINGS Original + GJ FRIED CHICKEN" },
    { ...orderItem("GJ FRIED CHICKEN SOLO HALF", "CHICKEN"), item_category: "GJ FRIED CHICKEN", itemInstruction: "2-flavor chicken Solo: BUFFALO WINGS Original + GJ FRIED CHICKEN" },
  ];
  const data = deepFreeze({ items });
  for (const channel of ["print-escpos", "print-escpospospaymentreceipt"]) {
    assert.equal((await handlers.get(channel)({}, data)).success, true, JSON.stringify(errors));
    const text = printed.at(-1).text;
    assert.match(text, /2   2 FLVRS WHOLE PLATTER/);
    assert.match(text, /    5 Alarm, Garlic Parmesan/);
    assert.match(text, /2   2 FLVRS SOLO/);
    assert.match(text, /    Buffalo Wings Original, GJ Fried\n    Chicken/);
    assert.equal((text.match(/2 FLVRS/g) || []).length, 2);
    if (channel === "print-escpospospaymentreceipt") {
      assert.equal((text.match(/1,070\.00V/g) || []).length, 2);
    }
  }
});

test("paired QR labels preserve each SKU's barcode, copy count and price in both printer languages", async () => {
  for (const language of ["escpos", "tspl"]) {
    const { handlers, printed, errors } = await loadPrinting({
      printerConfig: `qr_language: ${language}\nqr: network:192.0.2.1:9100`,
    });
    const items = pizzaPair().flatMap((item, index) => [1, 2].map((copy) => ({
      ...item, printCombinationName: '2 FLVRS 12"', printCombinationFlavors: "5 Cheese, All Meat",
      qrItemNumber: index + 1, qrCopyNumber: copy, qrCopyPerItem: 2,
      qrValue: `ORIGINAL:${item.code}:${copy}`,
    })));
    const data = deepFreeze({ items, table: "TEST" });
    const before = JSON.stringify(data);
    assert.equal((await handlers.get("print-escposqr")({}, data)).success, true, JSON.stringify(errors));
    assert.equal(printed.length, 1);
    const text = printed[0].text;
    assert.equal((text.match(/2 FLVRS/g) || []).length, 4);
    assert.equal((text.match(/5 Cheese, All Meat/g) || []).length, 4);
    for (const item of items) assert(text.includes(item.qrValue), `barcode ${item.qrValue} stays intact`);
    assert.equal((text.match(/267\.50/g) || []).length, 2);
    assert.equal((text.match(/300\.00/g) || []).length, 2);
    if (language === "tspl") {
      assert.equal((text.match(/PRINT 1,1/g) || []).length, 4);
      assert(text.includes('1   2 FLVRS 12\\["]'), "TSPL escapes and preserves the inch symbol");
      assert.match(text, /TEXT 79,31,"2",0,1,1,"5 Cheese, All Meat"/);
    } else {
      assert.equal((text.match(/1   2 FLVRS 12"/g) || []).length, 4);
      assert.equal((text.match(/\n\x1bE\x00    5 Cheese, All Meat\n/g) || []).length, 4);
      assert.match(text, /ITEM 1 COPY 1\/2/);
      assert.match(text, /ITEM 2 COPY 2\/2/);
    }
    assert.equal(JSON.stringify(data), before);
  }
});

test("TSPL combined subtitles wrap without losing any flavor words", async () => {
  const { handlers, printed, errors } = await loadPrinting({
    printerConfig: "qr_language: tspl\nqr: network:192.0.2.1:9100",
  });
  const flavors = "Pepperoni With Jalapeno And Anchovy, Bacon Cheeseburger";
  const item = deepFreeze({ ...pizzaPair()[0], printCombinationName: '2 FLVRS 12"', printCombinationFlavors: flavors });
  assert.equal((await handlers.get("print-escposqr")({}, { items: [item] })).success, true, JSON.stringify(errors));
  const lines = [...printed[0].text.matchAll(/TEXT 79,\d+,"2",0,1,1,"([^"]+)"/g)].map((match) => match[1]);
  assert(lines.length > 1);
  assert.equal(lines.join(" "), flavors);
});

test("TSPL rejects oversized combined captions or QR symbols before sending any label", async () => {
  const sample = {
    ...pizzaPair()[0], printCombinationName: '2 FLVRS 12"', printCombinationFlavors: "5 Cheese, All Meat",
    qrValue: "ITEM:BD-bb539a496e0b|TABLE:Table 05|TX:1000000001|NO:1",
  };
  for (const [extraConfig, item] of [
    ["", { ...sample, printCombinationFlavors: "Very Long Flavor Name With Lots Of Words ".repeat(8).trim() }],
    ["\nqr_size: 8", sample],
  ]) {
    const { handlers, printed } = await loadPrinting({
      printerConfig: `qr_language: tspl\nqr: network:192.0.2.1:9100${extraConfig}`,
    });
    const result = await handlers.get("print-escposqr")({}, deepFreeze({ items: [sample, item], table: "Table 05" }));
    assert.equal(result.success, false);
    assert.match(result.message, /label is too small/);
    assert.match(result.message, /PDF/);
    assert.equal(printed.length, 0, "PDF fallback can handle the whole batch without partial physical labels");
  }
});

test("a category assigned to two printers prints its items on both", async () => {
  const items = [
    { ...orderItem("BOLOGNESE", "BOLO"), item_category: "PASTA", quantity: 1, itemInstruction: "" },
    { ...orderItem("DUBAI CHEWY COOKIE", "COOKIE"), item_category: "DESSERT", quantity: 1, itemInstruction: "" },
  ];
  const data = deepFreeze({ items });
  const { handlers, printed, errors } = await loadPrinting({ categories: { newTransaction: {
    bluetooth: { categories: ["PASTA"], connection: "bt:COM5" },
    lan: { categories: ["PASTA", "DESSERT"], connection: "network:192.0.2.1:9100" },
  } } });
  assert.equal((await handlers.get("print-escpos")({}, data)).success, true, JSON.stringify(errors));
  assert.equal(printed.length, 2);
  const [bluetooth, lan] = printed.map((output) => output.text);
  assert.match(bluetooth, /BOLOGNESE/);
  assert.doesNotMatch(bluetooth, /DUBAI CHEWY COOKIE/);
  assert.match(lan, /BOLOGNESE/);
  assert.match(lan, /DUBAI CHEWY COOKIE/);
  assert.equal(errors.length, 0);
});

test("printer list routes categories to several printers of the same type", async () => {
  const items = [
    { ...orderItem("BOLOGNESE", "BOLO"), item_category: "PASTA", quantity: 1, itemInstruction: "" },
    { ...orderItem("DUBAI CHEWY COOKIE", "COOKIE"), item_category: "DESSERT", quantity: 1, itemInstruction: "" },
    { ...orderItem("RM PORK RIBS", "RIBS"), item_category: "RICE MEAL", quantity: 1, itemInstruction: "" },
  ];
  const data = deepFreeze({ items });
  const { handlers, printed, errors } = await loadPrinting({ categories: { newTransaction: {
    printers: [
      { type: "usb", connection: "windows:KITCHEN-1", categories: ["PASTA"] },
      { type: "usb", connection: "windows:KITCHEN-2", categories: ["pasta", "DESSERT"] },
      { type: "usb", connection: "windows:BAR", categories: [] },
      { type: "lan", connection: "", categories: ["RICE MEAL"] },
    ],
    // Old single-printer keys are ignored once a printer list exists.
    usb: { connection: "windows:OLD", categories: ["RICE MEAL"] },
  } } });
  assert.equal((await handlers.get("print-escpos")({}, data)).success, true, JSON.stringify(errors));
  assert.equal(printed.length, 3);
  const [kitchen1, kitchen2, fallback] = printed;
  assert.equal(kitchen1.options.config.printerName, "KITCHEN-1");
  assert.match(kitchen1.text, /BOLOGNESE/);
  assert.doesNotMatch(kitchen1.text, /COOKIE|RIBS/);
  assert.equal(kitchen2.options.config.printerName, "KITCHEN-2");
  assert.match(kitchen2.text, /BOLOGNESE/);
  assert.match(kitchen2.text, /DUBAI CHEWY COOKIE/);
  assert.equal(fallback.options.configKey, "printEscpos");
  assert.match(fallback.text, /RM PORK RIBS/);
  assert.equal(errors.length, 0);
});

test("the same printer listed twice prints the order once", async () => {
  const items = [
    { ...orderItem("BOLOGNESE", "BOLO"), item_category: "PASTA", quantity: 1, itemInstruction: "" },
    { ...orderItem("DUBAI CHEWY COOKIE", "COOKIE"), item_category: "DESSERT", quantity: 1, itemInstruction: "" },
  ];
  const { handlers, printed, errors } = await loadPrinting({ categories: { newTransaction: { printers: [
    { type: "lan", connection: "192.0.2.7", categories: ["PASTA"] },
    { type: "lan", connection: "192.0.2.7", categories: ["DESSERT", "PASTA"] },
  ] } } });
  assert.equal((await handlers.get("print-escpos")({}, deepFreeze({ items }))).success, true, JSON.stringify(errors));
  assert.equal(printed.length, 1);
  assert.equal((printed[0].text.match(/BOLOGNESE/g) || []).length, 1);
  assert.match(printed[0].text, /DUBAI CHEWY COOKIE/);
});
