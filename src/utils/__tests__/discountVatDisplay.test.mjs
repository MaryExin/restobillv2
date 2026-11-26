import test from "node:test";
import assert from "node:assert/strict";
import { withDiscountVatDisplay, VAT_ON_DISCOUNT_KEY } from "../discountVatDisplay.js";

const employee = { key: "custom-1", label: "EMP", qualifiedCount: 1, discountAmount: 20, vatExemption: 0 };
const senior = { key: "senior", label: "Senior Citizen Discount", qualifiedCount: 1, discountAmount: 124.64, vatExemption: 74.79 };

test("a regular discount is shown without VAT plus a VAT on Discount line (paper format)", () => {
  const shown = withDiscountVatDisplay({ discountBreakdown: [employee], totalDiscount: 20, regularVatableShare: 1 });
  assert.equal(shown.discountBreakdown[0].discountAmount, 17.86);
  assert.equal(shown.discountBreakdown[0].discountAmountWithVat, 20);
  const vatLine = shown.discountBreakdown.at(-1);
  assert.equal(vatLine.key, VAT_ON_DISCOUNT_KEY);
  assert.equal(vatLine.discountAmount, 2.14);
  assert.equal(shown.totalDiscount, 17.86);
  assert.equal(shown.totalDiscountWithVat, 20);
  assert.equal(shown.vatOnDiscount, 2.14);
});

test("VAT-exempt statutory discounts and non-vatable items are not split", () => {
  const onlySenior = { discountBreakdown: [senior], totalDiscount: 124.64, regularVatableShare: 1 };
  assert.equal(withDiscountVatDisplay(onlySenior), onlySenior);
  const nonVatable = { discountBreakdown: [employee], totalDiscount: 20, regularVatableShare: 0 };
  assert.equal(withDiscountVatDisplay(nonVatable), nonVatable);
});

test("mixed vatable share splits only the vatable part and the call is idempotent", () => {
  const shown = withDiscountVatDisplay({ discountBreakdown: [senior, employee], totalDiscount: 144.64, regularVatableShare: 0.5 });
  assert.equal(shown.discountBreakdown[0], senior);
  assert.equal(shown.discountBreakdown[1].discountAmount, 18.93);
  assert.equal(shown.vatOnDiscount, 1.07);
  assert.equal(shown.totalDiscount, 143.57);
  assert.equal(withDiscountVatDisplay(shown), shown);
});
