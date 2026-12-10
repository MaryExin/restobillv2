import { useMemo, useState } from "react";
import { FaPrint } from "react-icons/fa";
import { FiX } from "react-icons/fi";
import ButtonComponent from "../Common/ButtonComponent";
import { buildXReadingView, buildZReadingView } from "./readingSections";

const money = (value) =>
  Number(value || 0).toLocaleString("en-PH", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

/**
 * On-screen X/Z-Reading. Double-click a highlighted row to see the
 * transactions behind it (loaded with `loadTransactions(drill)`).
 */
export default function ReadingViewModal({
  isZReading,
  data,
  isPrinting = false,
  onClose,
  onPrint,
  loadTransactions,
}) {
  const view = useMemo(
    () => (isZReading ? buildZReadingView(data) : buildXReadingView(data)),
    [isZReading, data],
  );
  const title = isZReading ? "Z-Reading" : "X-Reading";
  const [drill, setDrill] = useState(null);
  const [showFormulas, setShowFormulas] = useState(true);

  const openDrill = async (row) => {
    if (!row.drill) return;

    setDrill({ label: row.label, value: row.value, isLoading: true });

    try {
      const result = await loadTransactions(row.drill);
      setDrill((prev) =>
        prev?.label === row.label
          ? {
              ...prev,
              isLoading: false,
              rows: result.rows,
              total: result.total,
            }
          : prev,
      );
    } catch (error) {
      setDrill((prev) =>
        prev?.label === row.label
          ? {
              ...prev,
              isLoading: false,
              error: error.message || "Failed to load transactions.",
            }
          : prev,
      );
    }
  };

  return (
    <div
      className="fixed inset-0 z-[220] flex items-center justify-center bg-black/50 px-4 py-6 backdrop-blur-[2px] ui-fade-in"
    >
      <div
        className="flex max-h-[95vh] w-full max-w-5xl flex-col rounded-[28px] bg-white p-6 shadow-[0_24px_70px_rgba(15,23,42,0.30)] ui-scale-in"
      >
        <div className="flex items-start justify-between gap-4">
          <div>
            <div className="font-[Poppins-SemiBold] text-sm uppercase tracking-[0.18em] text-zinc-400">
              Preview
            </div>
            <h3 className="mt-0.5 font-[Poppins-Bold] text-3xl text-zinc-900">
              {title}
            </h3>
            <p className="mt-1 font-[Poppins-Regular] text-sm text-zinc-500">
              Double-click a highlighted row to see its transactions.
              {isZReading
                ? " The shift is closed only when you click Print Now."
                : ""}
            </p>
          </div>

          <button
            type="button"
            onClick={onClose}
            disabled={isPrinting}
            className="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-800 disabled:cursor-not-allowed disabled:opacity-60"
          >
            <FiX size={20} />
          </button>
        </div>

        <div className="mt-4 min-h-0 flex-1 overflow-y-auto pr-1">
          <div className="grid grid-cols-2 gap-x-6 gap-y-1 rounded-2xl bg-softerPrimary px-4 py-3 sm:grid-cols-3 lg:grid-cols-4">
            {view.info.map(([label, value]) => (
              <div key={label} className="min-w-0 py-1">
                <div className="font-[Poppins-Regular] text-xs text-zinc-500">
                  {label}
                </div>
                <div className="truncate font-[Poppins-SemiBold] text-sm text-zinc-800">
                  {value === "" || value === null || value === undefined
                    ? "—"
                    : String(value)}
                </div>
              </div>
            ))}
          </div>

          <label className="mt-3 inline-flex cursor-pointer select-none items-center gap-2 font-[Poppins-Regular] text-sm text-zinc-600">
            <input
              type="checkbox"
              checked={showFormulas}
              onChange={(e) => setShowFormulas(e.target.checked)}
              className="h-4 w-4 accent-[var(--color-brandPrimary)]"
            />
            Show how each amount is computed
          </label>

          <div className="mt-3 columns-1 gap-4 md:columns-2">
            {view.sections.map((section) => (
              <div
                key={section.title}
                className="mb-4 break-inside-avoid rounded-2xl border border-zinc-200 p-3"
              >
                <div className="mb-1 px-2 font-[Poppins-SemiBold] text-xs uppercase tracking-[0.14em] text-darkPrimary">
                  {section.title}
                </div>
                {section.rows.map((row, index) => (
                  <ReadingRow
                    key={`${section.title}-${row.label}-${index}`}
                    row={row}
                    showFormula={showFormulas}
                    onOpen={openDrill}
                  />
                ))}
              </div>
            ))}
          </div>
        </div>

        <div className="mt-4 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
          <button
            type="button"
            onClick={onClose}
            disabled={isPrinting}
            className="rounded-[20px] bg-[#e5e7eb] px-8 py-4 font-[Poppins-SemiBold] text-base text-zinc-800 transition hover:bg-[#dcdfe4] disabled:cursor-not-allowed disabled:opacity-60"
          >
            Back
          </button>

          <ButtonComponent
            onClick={onPrint}
            isLoading={isPrinting}
            disabled={isPrinting}
            loadingText={`Printing ${title}...`}
            variant="primary"
            icon={<FaPrint className="shrink-0" />}
            fullWidth={false}
            className="px-8 !py-4 text-base rounded-[20px] shadow-[0_12px_30px_rgba(63,95,224,0.28)] !mb-0"
          >
            Print Now
          </ButtonComponent>
        </div>
      </div>

      {drill && (
        <TransactionsModal drill={drill} onClose={() => setDrill(null)} />
      )}
    </div>
  );
}

function ReadingRow({ row, showFormula, onOpen }) {
  const clickable = Boolean(row.drill);
  const negative = row.signed && row.value < 0;

  return (
    <div
      onDoubleClick={() => clickable && onOpen(row)}
      title={clickable ? "Double-click to view transactions" : undefined}
      className={`select-none rounded-lg px-2 py-1.5 ${
        clickable ? "cursor-pointer hover:bg-softerPrimary" : ""
      } ${row.strong ? "mt-1 border-t border-zinc-200 pt-2" : ""}`}
    >
      <div className="flex items-center justify-between gap-3">
        <span
          className={`${row.sub ? "pl-4 text-zinc-500" : "text-zinc-700"} ${
            row.strong ? "font-[Poppins-SemiBold]" : "font-[Poppins-Regular]"
          } text-sm`}
        >
          {row.sub ? `– ${row.label}` : row.label}
        </span>
        <span
          className={`tabular-nums text-sm ${
            row.strong ? "font-[Poppins-Bold]" : "font-[Poppins-Medium]"
          } ${negative ? "text-redAccent" : clickable ? "text-darkPrimary underline decoration-dotted decoration-zinc-300 underline-offset-4" : "text-zinc-800"}`}
        >
          {money(row.value)}
        </span>
      </div>
      {showFormula && row.formula ? (
        <div
          className={`mt-0.5 font-[Poppins-Light] text-xs leading-snug text-zinc-500 ${
            row.sub ? "pl-4" : ""
          }`}
        >
          {row.formula}
        </div>
      ) : null}
    </div>
  );
}

function TransactionsModal({ drill, onClose }) {
  const rows = Array.isArray(drill.rows) ? drill.rows : [];
  const showPayment = rows.some((r) => r.paymentMethod);
  const showDiscount = !showPayment && rows.some((r) => r.discountType);
  const showCustomer = rows.some((r) => r.customerName);

  return (
    <div
      className="fixed inset-0 z-[230] flex items-center justify-center bg-black/40 px-4 py-6 ui-fade-in"
      onClick={onClose}
    >
      <div
        onClick={(e) => e.stopPropagation()}
        className="flex max-h-[85vh] w-full max-w-4xl flex-col rounded-[24px] bg-white p-6 shadow-[0_24px_70px_rgba(15,23,42,0.35)] ui-scale-in"
      >
        <div className="flex items-start justify-between gap-4">
          <div>
            <div className="font-[Poppins-SemiBold] text-sm uppercase tracking-[0.18em] text-zinc-400">
              Transactions
            </div>
            <h4 className="mt-0.5 font-[Poppins-Bold] text-2xl text-zinc-900">
              {drill.label}
            </h4>
            <p className="mt-1 font-[Poppins-Regular] text-sm text-zinc-500">
              Reading amount: ₱ {money(drill.value)}
            </p>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-zinc-100 text-zinc-500 transition hover:bg-zinc-200 hover:text-zinc-800"
          >
            <FiX size={18} />
          </button>
        </div>

        <div className="mt-4 min-h-0 flex-1 overflow-auto rounded-2xl border border-zinc-200">
          {drill.isLoading ? (
            <div className="p-8 text-center font-[Poppins-Regular] text-sm text-zinc-500">
              Loading transactions...
            </div>
          ) : drill.error ? (
            <div className="p-8 text-center font-[Poppins-Regular] text-sm text-redAccent">
              {drill.error}
            </div>
          ) : rows.length === 0 ? (
            <div className="p-8 text-center font-[Poppins-Regular] text-sm text-zinc-500">
              No transactions for this figure.
            </div>
          ) : (
            <table className="w-full border-collapse text-left text-sm">
              <thead className="sticky top-0 bg-zinc-50 font-[Poppins-SemiBold] text-xs uppercase tracking-wide text-zinc-500">
                <tr>
                  <th className="px-3 py-2">#</th>
                  <th className="px-3 py-2">Invoice No.</th>
                  <th className="px-3 py-2">Date / Time</th>
                  <th className="px-3 py-2">Table / Type</th>
                  <th className="px-3 py-2">Cashier</th>
                  {showPayment && <th className="px-3 py-2">Payment</th>}
                  {showDiscount && <th className="px-3 py-2">Discount</th>}
                  {showCustomer && <th className="px-3 py-2">Customer</th>}
                  <th className="px-3 py-2">Status</th>
                  <th className="px-3 py-2 text-right">Amount</th>
                </tr>
              </thead>
              <tbody className="font-[Poppins-Regular] text-zinc-700">
                {rows.map((r, index) => (
                  <tr
                    key={`${r.transactionId}-${index}`}
                    className="border-t border-zinc-100 hover:bg-zinc-50"
                  >
                    <td className="px-3 py-2 text-zinc-400">{index + 1}</td>
                    <td className="px-3 py-2 font-[Poppins-Medium]">
                      {r.invoiceNo && r.invoiceNo !== "0"
                        ? r.invoiceNo
                        : r.billingNo || r.transactionId}
                    </td>
                    <td className="whitespace-nowrap px-3 py-2">
                      {String(r.transactionDate || "").split(" ")[0]}{" "}
                      <span className="text-zinc-400">{r.transactionTime}</span>
                    </td>
                    <td className="px-3 py-2">
                      {[r.tableNumber, r.orderType]
                        .filter(Boolean)
                        .join(" · ") || "—"}
                    </td>
                    <td className="px-3 py-2">{r.cashier || "—"}</td>
                    {showPayment && (
                      <td className="px-3 py-2">
                        {r.paymentMethod || "—"}
                        {r.paymentReference ? (
                          <div className="text-xs text-zinc-400">
                            Ref: {r.paymentReference}
                          </div>
                        ) : null}
                      </td>
                    )}
                    {showDiscount && (
                      <td className="px-3 py-2">{r.discountType || "—"}</td>
                    )}
                    {showCustomer && (
                      <td className="px-3 py-2">{r.customerName || "—"}</td>
                    )}
                    <td className="px-3 py-2">{r.status}</td>
                    <td className="px-3 py-2 text-right font-[Poppins-Medium] tabular-nums">
                      {money(r.amount)}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>

        {!drill.isLoading && !drill.error && rows.length > 0 && (
          <div className="mt-3 flex items-center justify-between px-1 font-[Poppins-SemiBold] text-sm text-zinc-700">
            <span>
              {rows.length} transaction{rows.length === 1 ? "" : "s"}
            </span>
            <span className="tabular-nums">Total: ₱ {money(drill.total)}</span>
          </div>
        )}
      </div>
    </div>
  );
}
