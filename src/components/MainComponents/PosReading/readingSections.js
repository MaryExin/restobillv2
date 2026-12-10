// Layout of the X/Z-Reading view modal. Mirrors the printed reading
// (src/utils/BuildXZReadingHtml.js) so the screen matches the paper.
//
// A row with `drill` can be double-clicked to list its transactions through
// backend/api/get_pos_reading_transactions.php (`metric` / `paymentMethod`).
// `formula` explains how the backend got the figure. For totals it spells out
// the arithmetic with the actual numbers, so staff can check it by hand.
// Keep these in step with generate_x_reading_pdf.php / generate_z_reading_data.php.

const num = (value) => Number(value || 0);

const peso = (value) =>
  num(value).toLocaleString("en-PH", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

// "A + B − C" with the numbers filled in, e.g. "16,017.99 + 0.00 − 10,000.00".
const sum = (...parts) =>
  parts
    .map(([sign, value], index) =>
      index === 0 ? peso(value) : `${sign === "-" ? "−" : "+"} ${peso(value)}`,
    )
    .join(" ");

// Same normalisation the backend uses: "Bank Transfer" -> "BANKTRANSFER".
const paymentMethodKey = (label) =>
  String(label || "")
    .toUpperCase()
    .replace(/[\s-]+/g, "");

const row = (label, value, drill = null, extra = {}) => ({
  label,
  value: num(value),
  drill,
  ...extra,
});

const PAID = "paid (active) transactions";
const VOID_NOTE =
  "voided transactions; a void made before billing is valued from its items (qty × price)";
const NOT_TRACKED = "Not recorded by the POS yet, so always 0.00";

export const buildXReadingView = (data = {}) => {
  const breakdown = Array.isArray(data.otherPaymentsBreakdown)
    ? data.otherPaymentsBreakdown
    : Array.isArray(data.paymentBreakdown)
      ? data.paymentBreakdown
      : [];

  const scope = `${PAID} on this shift's date${
    data.cashier && data.cashier !== "All Cashiers" ? ` by ${data.cashier}` : ""
  }`;

  const otherTotal = data.otherPaymentsTotal ?? data.otherPayments;
  const paymentsFormula = (cash, cheque, card, other, result) =>
    `Cash + Cheque + Credit Card + Other Payments = ${sum(
      ["+", cash],
      ["+", cheque],
      ["+", card],
      ["+", other],
    )} = ${peso(result)}`;

  return {
    info: [
      ["Report Date", data.reportDate],
      ["Report Time", data.reportTime],
      ["Start Date/Time", data.startDateTime],
      ["End Date/Time", data.endDateTime],
      ["Cashier", data.cashier],
      ["Beg. INV.", data.begOR],
      ["End INV.", data.endOR],
    ],
    sections: [
      {
        title: "Payments",
        rows: [
          row("Opening Fund", data.openingFund, null, {
            formula: "Cash count entered when the shift was opened",
          }),
          row(
            "Cash",
            data.cash,
            { metric: "cash" },
            {
              formula: `Cash received − change given, ${scope}`,
            },
          ),
          row(
            "Cheque",
            data.cheque,
            { metric: "cheque" },
            {
              formula: `Sum of cheque payments, ${scope}`,
            },
          ),
          row(
            "Credit Card",
            data.creditCard,
            { metric: "creditCard" },
            {
              formula: `Sum of credit card payments, ${scope}`,
            },
          ),
          row(
            "Other Payments",
            otherTotal,
            { metric: "otherPayments" },
            {
              formula:
                breakdown.length > 0
                  ? `${breakdown
                      .map((item) => item?.payment_method || "Other")
                      .join(" + ")} = ${sum(
                      ...breakdown.map((item) => ["+", item?.payment_amount]),
                    )} = ${peso(otherTotal)}`
                  : "No payments other than cash, cheque or credit card",
            },
          ),
          ...breakdown.map((item) =>
            row(
              item?.payment_method || "Other",
              item?.payment_amount,
              {
                metric: "otherPayments",
                paymentMethod: paymentMethodKey(item?.payment_method),
              },
              {
                sub: true,
                formula: `Sum of ${item?.payment_method || "other"} payments, ${scope}`,
              },
            ),
          ),
          row(
            "Total Payments",
            data.totalPayments,
            { metric: "payments" },
            {
              strong: true,
              formula: paymentsFormula(
                data.cash,
                data.cheque,
                data.creditCard,
                otherTotal,
                data.totalPayments,
              ),
            },
          ),
          row(
            "Void",
            data.void,
            { metric: "void" },
            {
              formula: `Total sales of ${VOID_NOTE}`,
            },
          ),
          row(
            "Refund",
            data.refund,
            { metric: "refund" },
            {
              formula: "Amount due of refunded transactions",
            },
          ),
          row("Withdrawal", data.withdrawal, null, { formula: NOT_TRACKED }),
        ],
      },
      {
        title: "Summary",
        rows: [
          row("Cash In Drawer", data.summaryCashInDrawer, null, {
            formula: "Cash counted and entered for this reading",
          }),
          row(
            "Cheque",
            data.summaryCheque,
            { metric: "cheque" },
            {
              formula: "Same as Cheque under Payments",
            },
          ),
          row(
            "Credit Card",
            data.summaryCreditCard,
            { metric: "creditCard" },
            {
              formula: "Same as Credit Card under Payments",
            },
          ),
          row(
            "Other Payments",
            data.summaryOtherPayments,
            { metric: "otherPayments" },
            {
              formula: "Same as Other Payments under Payments",
            },
          ),
          row("Opening Fund", data.summaryOpeningFund, null, {
            formula: "Same as Opening Fund under Payments",
          }),
          row("Withdrawal", data.summaryWithdrawal, null, {
            formula: NOT_TRACKED,
          }),
          row(
            "Payments Received",
            data.summaryPaymentsReceived,
            { metric: "payments" },
            {
              formula: paymentsFormula(
                data.cash,
                data.summaryCheque,
                data.summaryCreditCard,
                data.summaryOtherPayments,
                data.summaryPaymentsReceived,
              ),
            },
          ),
          row("Short / Over", data.summaryShortOver, null, {
            strong: true,
            signed: true,
            formula: `Cash In Drawer + Cheque + Credit Card + Other Payments − Opening Fund − Payments Received = ${sum(
              ["+", data.summaryCashInDrawer],
              ["+", data.summaryCheque],
              ["+", data.summaryCreditCard],
              ["+", data.summaryOtherPayments],
              ["-", data.summaryOpeningFund],
              ["-", data.summaryPaymentsReceived],
            )} = ${peso(data.summaryShortOver)}. Negative = short, positive = over.`,
          }),
        ],
      },
    ],
  };
};

export const buildZReadingView = (data = {}) => {
  const vatExemption =
    data.vatExemption ?? data.lessVatExemption ?? data.vatExemptVat ?? 0;
  const scope = `${PAID} dated ${data.reportDate || "the shift date"}`;
  const hasCash = data.cashPayments !== undefined && data.cashPayments !== null;

  return {
    info: [
      ["Date Issued", data.reportDate],
      ["Time", data.reportTime],
      ["Beg SI No.", data.begSI],
      ["End SI No.", data.endSI],
      ["Beg Void No.", data.begVoid],
      ["End Void No.", data.endVoid],
      ["Beg Return No.", data.begReturn],
      ["End Return No.", data.endReturn],
      ["Reset Counter No.", data.resetCounterNo ?? 0],
      ["Z Counter No.", data.zCounterNo ?? 0],
    ],
    sections: [
      {
        title: "Accumulated Sales",
        rows: [
          row("Present Accum. Sales", data.presentAccumulatedSales, null, {
            formula:
              "Total sales of all paid (active) transactions ever recorded on this terminal",
          }),
          row("Previous Accum. Sales", data.previousAccumulatedSales, null, {
            formula: `Present Accum. Sales − Sales for the Day = ${sum(
              ["+", data.presentAccumulatedSales],
              ["-", data.salesForTheDay],
            )} = ${peso(data.previousAccumulatedSales)}`,
          }),
          row(
            "Sales for the Day",
            data.salesForTheDay,
            { metric: "sales" },
            {
              strong: true,
              formula: `Total sales of ${scope}`,
            },
          ),
        ],
      },
      {
        title: "Breakdown of Sales",
        rows: [
          row(
            "VATable Sales",
            data.vatableSales,
            { metric: "vatableSales" },
            {
              formula: `Sum of VATable sales (net of VAT), ${scope}`,
            },
          ),
          row(
            "VAT Amount",
            data.vatAmount,
            { metric: "vatAmount" },
            {
              formula: `Sum of the 12% VAT on VATable sales, ${scope}`,
            },
          ),
          row(
            "VAT-Exempt Sales",
            data.vatExemptSales,
            { metric: "vatExemptSales" },
            {
              formula: `Sum of VAT-exempt sales (e.g. SC/PWD), ${scope}`,
            },
          ),
          row(
            "VAT Exemption",
            vatExemption,
            { metric: "vatExemption" },
            {
              formula: `VAT removed from VAT-exempt sales, ${scope}`,
            },
          ),
          row(
            "Zero Rated Sales",
            data.zeroRatedSales,
            { metric: "zeroRatedSales" },
            {
              formula: `Sum of zero-rated sales, ${scope}`,
            },
          ),
          row(
            "Other Charges",
            data.otherCharges,
            { metric: "otherCharges" },
            {
              formula: `Sum of other charges (e.g. service charge), ${scope}`,
            },
          ),
        ],
      },
      {
        title: "Net Amount",
        rows: [
          row("Gross Amount", data.grossAmount, null, {
            formula: `Sales for the Day + Refund + Void = ${sum(
              ["+", data.salesForTheDay],
              ["+", data.lessReturn],
              ["+", data.lessVoid],
            )} = ${peso(data.grossAmount)}`,
          }),
          row(
            "Discount",
            data.lessDiscount,
            { metric: "discount" },
            {
              formula: `Sum of discounts, ${scope}`,
            },
          ),
          row(
            "VAT Exemption",
            vatExemption,
            { metric: "vatExemption" },
            {
              formula: "Same as VAT Exemption under Breakdown of Sales",
            },
          ),
          row(
            "Refund",
            data.lessReturn,
            { metric: "refund" },
            {
              formula: "Amount due of refunded transactions on this date",
            },
          ),
          row(
            "Void",
            data.lessVoid,
            { metric: "void" },
            {
              formula: `Amount due of ${VOID_NOTE}`,
            },
          ),
          row("VAT Adjustment", data.lessVatAdjustment, null, {
            formula: NOT_TRACKED,
          }),
          row("Net Amount", data.netAmount, null, {
            strong: true,
            formula: `Gross − Discount − VAT Exemption − Refund − Void − VAT Adjustment = ${sum(
              ["+", data.grossAmount],
              ["-", data.lessDiscount],
              ["-", vatExemption],
              ["-", data.lessReturn],
              ["-", data.lessVoid],
              ["-", data.lessVatAdjustment],
            )} = ${peso(data.netAmount)}`,
          }),
        ],
      },
      {
        title: "Discount Summary",
        rows: [
          ["SC Disc", data.scDisc, "scDisc", "Senior Citizen"],
          ["PWD Disc", data.pwdDisc, "pwdDisc", "PWD"],
          ["NAAC Disc", data.naacDisc, "naacDisc", "NAAC"],
          [
            "Solo Parent Disc",
            data.soloParentDisc,
            "soloParentDisc",
            "Solo Parent",
          ],
          ["Other Disc", data.otherDisc, "otherDisc", "all other"],
        ].map(([label, value, metric, type]) =>
          row(
            label,
            value,
            { metric },
            {
              formula: `Sum of ${type} discount lines on ${
                data.reportDate || "the shift date"
              } (all terminals)`,
            },
          ),
        ),
      },
      {
        title: "Sales Adjustment",
        rows: [
          row(
            "Void",
            data.salesAdjustmentVoid,
            { metric: "void" },
            {
              formula: "Same as Void under Net Amount",
            },
          ),
          row(
            "Return",
            data.salesAdjustmentReturn,
            { metric: "refund" },
            {
              formula: "Same as Refund under Net Amount",
            },
          ),
        ],
      },
      {
        title: "VAT Adjustment",
        rows: [
          row("SC Trans VAT Adj", data.scTransVatAdj, null, {
            formula: NOT_TRACKED,
          }),
          row("PWD Trans VAT Adj", data.pwdTransVatAdj, null, {
            formula: NOT_TRACKED,
          }),
          row("Reg Disc Trans VAT Adj", data.regDiscTransVatAdj, null, {
            formula: NOT_TRACKED,
          }),
          row("Zero Rated Trans VAT Adj", data.zeroRatedTransVatAdj, null, {
            formula: NOT_TRACKED,
          }),
          row("VAT on Return", data.vatOnReturn, null, {
            formula: NOT_TRACKED,
          }),
          row("Other VAT Adjustments", data.otherVatAdjustments, null, {
            formula: NOT_TRACKED,
          }),
        ],
      },
      {
        title: "Transaction Summary",
        rows: [
          row("Cash In Drawer", data.cashInDrawer, null, {
            formula: "Cash counted and entered for this reading",
          }),
          row(
            "Cheque",
            data.cheque,
            { metric: "cheque" },
            {
              formula: `Sum of cheque payments, ${scope}`,
            },
          ),
          row(
            "Credit Card",
            data.creditCard,
            { metric: "creditCard" },
            {
              formula: `Sum of credit card payments, ${scope}`,
            },
          ),
          row(
            "Other Payments",
            data.otherPayments,
            { metric: "otherPayments" },
            {
              formula: `Sum of payments other than cash, cheque or credit card, ${scope}`,
            },
          ),
          row("Opening Fund", data.openingFund, null, {
            formula: "Cash count entered when the shift was opened",
          }),
          row("Less Withdrawal", data.lessWithdrawal, null, {
            formula: NOT_TRACKED,
          }),
          row(
            "Payments Received",
            data.paymentsReceived,
            { metric: "payments" },
            {
              formula: hasCash
                ? `Cash (received − change) + Cheque + Credit Card + Other Payments = ${sum(
                    ["+", data.cashPayments],
                    ["+", data.cheque],
                    ["+", data.creditCard],
                    ["+", data.otherPayments],
                  )} = ${peso(data.paymentsReceived)}`
                : "Cash (received − change) + Cheque + Credit Card + Other Payments",
            },
          ),
          row("Short / Over", data.shortOver, null, {
            strong: true,
            signed: true,
            formula: `Cash In Drawer + Cheque + Credit Card + Other Payments − Opening Fund − Payments Received = ${sum(
              ["+", data.cashInDrawer],
              ["+", data.cheque],
              ["+", data.creditCard],
              ["+", data.otherPayments],
              ["-", data.openingFund],
              ["-", data.paymentsReceived],
            )} = ${peso(data.shortOver)}. Negative = short, positive = over.`,
          }),
        ],
      },
    ],
  };
};
