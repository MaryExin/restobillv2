import test from "node:test";
import assert from "node:assert/strict";
import {
  computeDiscountLine,
  resolveDiscountLineAmount,
} from "../discountLineMath.js";

// One P698.00 VAT-inclusive bill, one customer.
const gross = 698;
const base = gross / 1.12; // 623.21 net of VAT
const employee = { calculation_type: "percentage", percent: 10, is_vat_exempt: false };
const senior = { calculation_type: "percentage", percent: 20, is_vat_exempt: true };

test("a discount that is not VAT-exempt takes its percent of the VAT-inclusive gross", () => {
  const line = computeDiscountLine(employee, base, gross);
  assert.deepEqual(line, { discountAmount: 69.8, vatExemption: 0 });
  assert.equal((gross - line.discountAmount).toFixed(2), "628.20");
});

test("VAT-exempt statutory discounts still use the net-of-VAT base", () => {
  const line = computeDiscountLine(senior, base, gross);
  assert.deepEqual(line, { discountAmount: 124.64, vatExemption: 74.79 });
  assert.equal((gross - line.discountAmount - line.vatExemption).toFixed(2), "498.57");
});

test("shared bills prorate the gross the same way as the base", () => {
  assert.equal(computeDiscountLine(employee, base / 2, gross / 2).discountAmount, 34.9);
});

test("fixed amounts and callers without a gross base are unchanged", () => {
  assert.deepEqual(
    computeDiscountLine({ calculation_type: "fixed", manualAmount: 50 }, base, gross),
    { discountAmount: 50, vatExemption: 0 },
  );
  assert.equal(computeDiscountLine(employee, base).discountAmount, 62.32);
});

test("payment screen recomputes with the gross base and still reuses saved amounts", () => {
  const recomputed = resolveDiscountLineAmount({
    label: "EMPLOYEE DISCOUNT",
    qualifiedCount: 1,
    line: employee,
    proratedBase: base,
    proratedGrossBase: gross,
    storedCountsByLabel: {},
  });
  assert.equal(recomputed.discountAmount, 69.8);

  const reused = resolveDiscountLineAmount({
    label: "EMPLOYEE DISCOUNT",
    qualifiedCount: 1,
    line: employee,
    proratedBase: base,
    proratedGrossBase: gross,
    storedCountsByLabel: { "EMPLOYEE DISCOUNT": { count: 1, amount: 62.32 } },
  });
  assert.equal(reused.discountAmount, 62.32, "amount already saved at billing is kept");
});
