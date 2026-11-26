// Display-only split of regular (not VAT-exempt) discounts, used by the
// Apply Discount screen and the printed receipts.
//
// A regular discount is saved VAT-inclusive (10% of P200.00 = P20.00) so the
// totals stay `gross - discount + charges`. For display it is shown the way
// it is computed on paper: the discount without VAT plus a separate
// "VAT on Discount" line:
//   Employee Discount  P17.86   (P20.00 / 1.12 for the vatable share)
//   VAT on Discount     P2.14
// Senior/PWD/NAAC/Solo Parent entries (which carry a VAT exemption) are left
// unchanged. Never use the returned object to save a transaction.

const roundMoney = (value) => Math.round(Number(value || 0) * 100) / 100;

export const VAT_ON_DISCOUNT_KEY = "vatOnDiscount";
export const VAT_ON_DISCOUNT_LABEL = "VAT on Discount";

export const isVatOnDiscountEntry = (entry) => entry?.key === VAT_ON_DISCOUNT_KEY;

export function withDiscountVatDisplay(computed) {
  if (!computed || !Array.isArray(computed.discountBreakdown)) return computed;
  if (computed.discountBreakdown.some(isVatOnDiscountEntry)) return computed;

  // Share of the discountable amount that is vatable (1 = all vatable).
  const rawShare = Number(computed.regularVatableShare);
  const vatableShare = Number.isFinite(rawShare) ? Math.min(Math.max(rawShare, 0), 1) : 1;
  const netFactor = 1 - vatableShare * (1 - 1 / 1.12);

  let vatOnDiscount = 0;
  const discountBreakdown = computed.discountBreakdown.map((entry) => {
    const amount = roundMoney(entry?.discountAmount);
    if (amount <= 0 || Number(entry?.vatExemption || 0) > 0) return entry;
    const withoutVat = roundMoney(amount * netFactor);
    vatOnDiscount += amount - withoutVat;
    return { ...entry, discountAmount: withoutVat, discountAmountWithVat: amount };
  });

  vatOnDiscount = roundMoney(vatOnDiscount);
  if (vatOnDiscount <= 0) return computed;

  return {
    ...computed,
    discountBreakdown: [
      ...discountBreakdown,
      {
        key: VAT_ON_DISCOUNT_KEY,
        label: VAT_ON_DISCOUNT_LABEL,
        shortLabel: VAT_ON_DISCOUNT_LABEL,
        qualifiedCount: 0,
        discountAmount: vatOnDiscount,
        vatExemption: 0,
      },
    ],
    // Discount shown without its VAT; the VAT part is its own line.
    totalDiscount: roundMoney(Number(computed.totalDiscount || 0) - vatOnDiscount),
    totalDiscountWithVat: roundMoney(computed.totalDiscount),
    vatOnDiscount,
  };
}
