import fs from "node:fs";
import vm from "node:vm";
import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { transformSync } from "@swc/core";
import * as acceptedOrder from "../../../utils/qrAcceptedOrder.js";

const compiled = transformSync(fs.readFileSync(new URL("../QrOrdersInbox.jsx", import.meta.url), "utf8"), {
  jsc: { parser: { syntax: "ecmascript", jsx: true }, target: "es2020" },
  module: { type: "commonjs" },
}).code;

function harness(printQrOrder) {
  const states = [], refs = [];
  let stateIndex = 0, refIndex = 0;
  const hooks = {
    ...React,
    useState(initial) {
      const index = stateIndex++;
      if (!(index in states)) states[index] = typeof initial === "function" ? initial() : initial;
      return [states[index], (value) => { states[index] = typeof value === "function" ? value(states[index]) : value; }];
    },
    useRef(initial) { return refs[refIndex++] ??= { current: initial }; },
    useEffect() {},
  };
  const modules = {
    react: hooks,
    "react-dom": { createPortal: (children) => children },
    "qrcode.react": { QRCodeSVG: () => null },
    "react-icons/fi": new Proxy({}, { get: () => () => null }),
    "../../utils/printQrOrder": { printQrOrder },
    "../../utils/qrAcceptedOrder": acceptedOrder,
  };
  const context = { exports: {}, React: hooks, document: { body: {} }, window: {}, require(name) {
    assert(name in modules, `Unexpected dependency: ${name}`);
    return modules[name];
  } };
  vm.runInNewContext(compiled, context);
  return (props) => {
    stateIndex = refIndex = 0;
    return context.exports.default(props);
  };
}

function all(tree, predicate, result = []) {
  if (Array.isArray(tree)) tree.forEach((node) => all(node, predicate, result));
  else if (tree && typeof tree === "object") {
    if (predicate(tree)) result.push(tree);
    all(tree.props?.children, predicate, result);
  }
  return result;
}
function text(tree) {
  if (tree == null || typeof tree === "boolean") return "";
  if (Array.isArray(tree)) return tree.map(text).join("");
  return typeof tree === "object" ? text(tree.props?.children) : String(tree);
}
const button = (tree, label) => all(tree, (node) => node.type === "button" && text(node) === label)[0];
const acceptanceDialog = (tree) => all(tree, (node) => node.props?.role === "dialog" && node.props["aria-labelledby"] === "qr-accept-order-title")[0];
const closeButton = (tree) => all(tree, (node) => node.type === "button" && node.props["aria-label"] === "Close QR orders")[0];

const order = Object.freeze({ order_id: "order-one", table_number: "Table 01", order_type: "DINE IN", customer_head_count: 2,
  allergy_notes: "", total_amount: 50, items: Object.freeze([
    Object.freeze({ product_id: "soup", item_name: "Soup", quantity: 1, selling_price: 50, item_instruction: "No pepper" }),
  ]),
});
const receipt = Object.freeze({ status: "accepted", transaction_id: 100001, is_additional: false, transaction_allergy_notes: "Peanuts" });
function props(decide, overrides = {}) {
  return { orders: { data: { orders: [order] }, ready: true, refetch() {}, decide }, onClose() {}, ...overrides };
}

function deferred() {
  let resolve, reject;
  const promise = new Promise((done, fail) => { resolve = done; reject = fail; });
  return { promise, resolve, reject };
}
function escapeEvent() {
  return { key: "Escape", prevented: false, stopped: false,
    preventDefault() { this.prevented = true; }, stopPropagation() { this.stopped = true; },
  };
}
function openChoice(render, input) {
  button(render(input), "Accept into POS").props.onClick();
  const dialog = acceptanceDialog(render(input));
  assert(dialog, "Accept into POS must open the save-choice dialog");
  return dialog;
}

test("opening twice and canceling the acceptance modal never saves or prints", () => {
  let decisions = 0, prints = 0, closes = 0;
  const render = harness(async () => { prints++; return { success: true }; });
  const input = props(async () => { decisions++; return receipt; }, { onClose: () => { closes++; } });
  const open = button(render(input), "Accept into POS").props.onClick;
  open(); open();
  let tree = render(input);
  const dialogs = all(tree, (node) => node.props?.role === "dialog" && node.props["aria-labelledby"] === "qr-accept-order-title");
  assert.equal(dialogs.length, 1);
  assert(button(dialogs[0], "Save"));
  assert(button(dialogs[0], "Save & Print"));
  assert.match(text(dialogs[0]), /Table 01/);
  assert.equal(closeButton(tree).props.disabled, true);
  assert.equal(decisions, 0);
  assert.equal(prints, 0);
  button(dialogs[0], "Cancel").props.onClick();
  tree = render(input);
  assert.equal(acceptanceDialog(tree), undefined);
  assert.equal(closeButton(tree).props.disabled, false);
  assert.equal(decisions, 0);
  assert.equal(prints, 0);
  assert.equal(closes, 0);
});

test("Escape cancels the choice without closing the inbox or saving", () => {
  let decisions = 0, prints = 0, closes = 0;
  const render = harness(async () => { prints++; return { success: true }; });
  const input = props(async () => { decisions++; return receipt; }, { onClose: () => { closes++; } });
  const dialog = openChoice(render, input);
  const event = escapeEvent();
  dialog.props.onKeyDown(event);
  assert.equal(event.prevented, true);
  assert.equal(event.stopped, true);
  assert.equal(acceptanceDialog(render(input)), undefined);
  assert.equal(decisions, 0);
  assert.equal(prints, 0);
  assert.equal(closes, 0);
});

test("Save accepts once without printing and blocks cancellation until acceptance resolves", async () => {
  const acceptedRequest = deferred();
  const decisions = [], accepted = [];
  let prints = 0;
  const render = harness(async () => { prints++; return { success: true }; });
  const input = props((...args) => { decisions.push(args); return acceptedRequest.promise; }, { onAccepted: (result) => accepted.push(result) });
  const dialog = openChoice(render, input);
  const save = button(dialog, "Save").props.onClick;
  const cancel = button(dialog, "Cancel").props.onClick;
  const first = save(), second = save();
  let tree = render(input);
  assert.equal(decisions.length, 1);
  assert.equal(decisions[0][0], "accept");
  assert.equal(decisions[0][1], order.order_id);
  assert.equal(prints, 0);
  assert.equal(closeButton(tree).props.disabled, true);
  assert.equal(button(acceptanceDialog(tree), "Cancel").props.disabled, true);
  cancel();
  const event = escapeEvent();
  acceptanceDialog(render(input)).props.onKeyDown(event);
  assert(acceptanceDialog(render(input)), "Busy acceptance must survive stale Cancel and Escape handlers");
  acceptedRequest.resolve(receipt);
  await Promise.all([first, second]);
  tree = render(input);
  assert.equal(accepted.length, 1);
  assert.equal(decisions.length, 1);
  assert.equal(prints, 0);
  assert.equal(acceptanceDialog(tree), undefined);
  assert.equal(button(tree, "Retry Print Receipt"), undefined);
  assert.equal(button(tree, "Done"), undefined);
  assert.equal(closeButton(tree).props.disabled, false);
  assert.match(text(tree), /100001/);
});

test("Save & Print accepts before printing and ignores repeated choices through completion", async () => {
  const acceptedRequest = deferred(), printedRequest = deferred(), printStarted = deferred();
  const decisions = [], prints = [], accepted = [];
  const render = harness((job) => { prints.push(job); printStarted.resolve(); return printedRequest.promise; });
  const input = props((...args) => { decisions.push(args); return acceptedRequest.promise; }, { onAccepted: (result) => accepted.push(result) });
  const dialog = openChoice(render, input);
  const savePrint = button(dialog, "Save & Print").props.onClick;
  const first = savePrint(), second = savePrint();
  assert.equal(decisions.length, 1);
  assert.equal(prints.length, 0, "Printing cannot begin before acceptance succeeds");
  acceptedRequest.resolve(receipt);
  // Observe print start directly: VM promises can require multiple microtasks.
  await printStarted.promise;
  let tree = render(input);
  assert.equal(prints.length, 1);
  assert.equal(accepted.length, 1);
  assert.equal(prints[0].transactionId, 100001);
  assert.equal(prints[0].printMode, "new");
  assert.equal(prints[0].order.transaction_allergy_notes, "Peanuts");
  assert.equal(closeButton(tree).props.disabled, true);
  await savePrint();
  assert.equal(decisions.length, 1);
  assert.equal(prints.length, 1);
  printedRequest.resolve({ success: true });
  await Promise.all([first, second]);
  tree = render(input);
  assert.equal(acceptanceDialog(tree), undefined);
  assert.equal(button(tree, "Retry Print Receipt"), undefined);
  assert.equal(closeButton(tree).props.disabled, false);
  assert.match(text(tree), /sent to the configured printers/);
});

test("failed acceptance keeps the choice for retry and never prints the unsaved order", async () => {
  let decisions = 0, prints = 0, accepted = 0;
  const render = harness(async () => { prints++; return { success: true }; });
  const input = props(async () => { decisions++; if (decisions === 1) throw new Error("Open a shift before accepting orders"); return receipt; }, { onAccepted: () => { accepted++; } });
  await button(openChoice(render, input), "Save & Print").props.onClick();
  let tree = render(input);
  assert(acceptanceDialog(tree));
  assert.match(text(acceptanceDialog(tree)), /Open a shift before accepting orders/);
  assert.equal(button(acceptanceDialog(tree), "Cancel").props.disabled, false);
  assert.equal(prints, 0);
  assert.equal(accepted, 0);
  await button(acceptanceDialog(tree), "Save").props.onClick();
  tree = render(input);
  assert.equal(decisions, 2);
  assert.equal(accepted, 1);
  assert.equal(prints, 0);
  assert.equal(acceptanceDialog(tree), undefined);
});

test("failed printing keeps the saved job for one guarded retry without accepting again", async () => {
  let decisions = 0;
  const prints = [];
  const retryRequest = deferred();
  const render = harness((job) => { prints.push(job); return prints.length === 1 ? Promise.resolve({ success: false, message: "Printer offline" }) : retryRequest.promise; });
  const input = props(async () => { decisions++; return receipt; });
  await button(openChoice(render, input), "Save & Print").props.onClick();
  let tree = render(input);
  assert.equal(acceptanceDialog(tree), undefined);
  assert.match(text(tree), /Printer offline/);
  assert.equal(button(tree, "Accept into POS").props.disabled, true);
  await button(tree, "Accept into POS").props.onClick();
  assert.equal(acceptanceDialog(render(input)), undefined);
  assert.equal(decisions, 1);
  const retry = button(tree, "Retry Print Receipt").props.onClick;
  const first = retry(), second = retry();
  assert.equal(prints.length, 2);
  assert.strictEqual(prints[0], prints[1]);
  assert.equal(decisions, 1);
  retryRequest.resolve({ success: true });
  await Promise.all([first, second]);
  tree = render(input);
  assert.equal(button(tree, "Retry Print Receipt"), undefined);
  assert.equal(closeButton(tree).props.disabled, false);
});

test("Done after an incomplete print preserves the saved order without another print", async () => {
  let decisions = 0, prints = 0;
  const render = harness(async () => { prints++; return { success: false, canceled: true, message: "PDF save canceled" }; });
  const input = props(async () => { decisions++; return receipt; });
  await button(openChoice(render, input), "Save & Print").props.onClick();
  button(render(input), "Done").props.onClick();
  const tree = render(input);
  assert.equal(decisions, 1);
  assert.equal(prints, 1);
  assert.match(text(tree), /Transaction 100001 is saved in the POS/);
  assert.equal(button(tree, "Retry Print Receipt"), undefined);
  assert.equal(closeButton(tree).props.disabled, false);
});

test("additional Save & Print uses only its batch and full transaction allergies in PDF fallback", async () => {
  let job;
  const render = harness(async (value) => { job = value; return { success: true, printFallback: true, filePath: "/tmp/order.pdf" }; });
  const input = props(async () => ({ ...receipt, is_additional: true, requires_rebilling: true, transaction_allergy_notes: "Peanuts\n\nShellfish" }));
  await button(openChoice(render, input), "Save & Print").props.onClick();
  const tree = render(input);
  assert.equal(job.printMode, "additional");
  assert.equal(job.order.items.length, 1);
  assert.equal(job.order.items[0].product_id, "soup");
  assert.equal(job.order.items[0].quantity, 1);
  assert.equal(job.order.transaction_allergy_notes, "Peanuts\n\nShellfish");
  assert.notStrictEqual(job.order.items[0], order.items[0]);
  assert.match(text(tree), /saved as PDF: \/tmp\/order.pdf/);
  assert.match(text(tree), /Update the bill before taking payment/);
});

test("reject still saves the rejection reason without opening the acceptance choice or printing", async () => {
  const decisions = [];
  let prints = 0;
  const render = harness(async () => { prints++; return { success: true }; });
  const input = props(async (...args) => { decisions.push(args); return { status: "rejected" }; });
  button(render(input), "Reject").props.onClick();
  let tree = render(input);
  assert.equal(acceptanceDialog(tree), undefined);
  const reason = all(tree, (node) => node.type === "input" && node.props.placeholder === "Optional reason for the customer")[0];
  reason.props.onChange({ target: { value: "Item unavailable" } });
  await button(render(input), "Confirm rejection").props.onClick();
  tree = render(input);
  assert.equal(decisions.length, 1);
  assert.deepEqual(Array.from(decisions[0]), ["reject", order.order_id, "Item unavailable"]);
  assert.equal(prints, 0);
  assert.equal(acceptanceDialog(tree), undefined);
  assert.match(text(tree), /Order rejected/);
});
