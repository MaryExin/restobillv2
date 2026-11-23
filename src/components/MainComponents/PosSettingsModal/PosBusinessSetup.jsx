/* eslint-disable react/prop-types */
import { useEffect, useMemo, useRef, useState } from "react";
import { useQueryClient } from "@tanstack/react-query";
import { FiEdit2, FiLoader, FiLock, FiPlus, FiRefreshCw, FiSave, FiSearch, FiX } from "react-icons/fi";
import useApiHost from "../../../hooks/useApiHost";
import useCustomQuery from "../../../hooks/useCustomQuery";
import { useCustomSecuredMutation } from "../../../hooks/useCustomSecuredMutation";
import { usePosDeveloperSession } from "../../../hooks/usePosRoleAccessConfig";
import { useTheme } from "../../../context/ThemeContext";
import {
  BUSINESS_SETUP_SECTIONS, buildBusinessSetupPayload, businessSetupRowLabel,
  createBusinessSetupValues, filterBusinessSetupRows, normalizeBusinessSetupCatalog,
  validateBusinessSetupValues,
} from "../../../utils/businessSetup";

const singular = {
  tbl_main_business_category: "business category", tbl_main_corporations: "corporation",
  tbl_main_business_units: "business unit", lkp_sales_type: "sales type", tbl_pricing_by_sales_type: "pricing mapping",
};
const FIELD_LABELS = {
  Category_Code: "Category code", Category_Name: "Category name", Category_Description: "Description",
  Print_Color1: "Print color: red (0–255)", Print_Color2: "Print color: green (0–255)", Print_Color3: "Print color: blue (0–255)",
  Corp_Code: "Corporation code", Corp_Name: "Corporation name", Corp_Address: "Corporation address", Corp_TIN: "Corporation TIN",
  Unit_Code: "Business unit code", Unit_Name: "Business unit name", Unit_TIN: "Business unit TIN", Unit_Address: "Business unit address",
  Business_Type: "Business type", VAT_Registration: "VAT registration", Region_Name: "Region", Area_Name: "Area",
  Code_2: "Alternate code", Date_Open: "Opening date", sales_type_id: "Sales type code", description: "Sales type name",
  deletestatus: "Status", busunitcode: "Business unit", pricing_category: "Pricing category code",
};
const labelFor = (field) => field.label || FIELD_LABELS[field.name] || field.name.replaceAll("_", " ");

// Theme colors are configurable: light mode may use either a pale or dark brand.
// Choose button text against that actual brand color, not the theme's background.
function readableBrandText(color, isDark) {
  let hex = String(color || "").replace(/^#/, "");
  if (hex.length === 3) hex = hex.split("").map((value) => value + value).join("");
  if (!/^[0-9a-f]{6}$/i.test(hex)) return isDark ? "#ffffff" : "#0f172a";
  const luminance = (value) => {
    const rgb = [0, 2, 4].map((offset) => parseInt(value.slice(offset, offset + 2), 16) / 255)
      .map((channel) => channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4);
    return rgb[0] * 0.2126 + rgb[1] * 0.7152 + rgb[2] * 0.0722;
  };
  const background = luminance(hex);
  const dark = luminance("0f172a");
  const darkContrast = (Math.max(background, dark) + 0.05) / (Math.min(background, dark) + 0.05);
  const whiteContrast = 1.05 / (background + 0.05);
  if (darkContrast >= 4.5 && darkContrast >= whiteContrast) return "#0f172a";
  return whiteContrast >= 4.5 ? "#ffffff" : "#000000";
}

function SetupField({ field, value, editing, busy, error, onChange, isDark }) {
  const locked = editing && field.immutable;
  const unknownDate = field.type === "date" && field.allow_unknown && value === "0000-00-00";
  const inputId = `business-setup-${field.name}`;
  const options = Array.isArray(field.options) ? field.options : [];
  const missingOption = value && !options.some((option) => String(option.value) === value);
  const shared = {
    id: inputId, name: field.name, value: unknownDate ? "" : value,
    disabled: busy || locked || unknownDate, required: field.required && !unknownDate,
    "aria-invalid": Boolean(error), "aria-describedby": error ? `${inputId}-error` : undefined,
    onChange: (event) => onChange(event.target.value),
    className: "w-full rounded-xl border px-3 py-2.5 text-sm outline-none focus:ring-2 disabled:cursor-not-allowed disabled:opacity-75",
    style: { backgroundColor: "var(--color-medPrimary)", borderColor: error ? "var(--business-setup-error)" : "var(--app-muted-text)", color: "var(--color-lighter)", colorScheme: isDark ? "dark" : "light" },
  };
  return <div className={field.type === "textarea" ? "sm:col-span-2" : ""}>
    <label htmlFor={inputId} className="mb-1.5 flex items-center gap-1.5 text-xs font-[Poppins-Medium]">
      {labelFor(field)}{field.required && <span aria-hidden="true"> *</span>}{locked && <FiLock aria-label="Code cannot be changed" />}
    </label>
    {field.type === "select" ? <select {...shared}>
      {!options.some((option) => String(option.value) === "") && <option value="">Select {labelFor(field).toLowerCase()}</option>}
      {missingOption && <option value={value}>{value} (current value)</option>}
      {options.map((option) => <option key={String(option.value)} value={String(option.value)}>{option.label}</option>)}
    </select> : field.type === "textarea" ? <textarea {...shared} rows={3} maxLength={field.max_length} />
      : <input {...shared} type={field.type === "date" ? "date" : "text"} inputMode={field.type === "number" ? "numeric" : undefined}
          maxLength={field.max_length} list={options.length ? `${inputId}-options` : undefined} autoComplete="off" />}
    {field.type !== "select" && options.length > 0 && <datalist id={`${inputId}-options`}>{options.map((option) => <option key={String(option.value)} value={String(option.value)}>{option.label}</option>)}</datalist>}
    {field.type === "date" && field.allow_unknown && <label className="mt-2 flex items-center gap-2 text-xs">
      <input type="checkbox" checked={Boolean(unknownDate)} disabled={busy || locked} onChange={(event) => onChange(event.target.checked ? "0000-00-00" : "")} /> Opening date unknown
    </label>}
    {field.hint && <p className="mt-1 text-xs opacity-75">{field.hint}</p>}
    {error && <p id={`${inputId}-error`} role="alert" className="mt-1 text-xs" style={{ color: "var(--business-setup-error)" }}>{error}</p>}
  </div>;
}

function BusinessSetupEditor({ apiHost, sessionToken, isDark, buttonText }) {
  const endpoint = import.meta.env.VITE_POS_BUSINESS_SETUP_ENDPOINT || "/api/pos_business_setup.php";
  const url = `${apiHost}${endpoint}`;
  const [queryInstance] = useState(() => `${Date.now()}-${Math.random()}`);
  const { data, isLoading, isFetching, error: loadError, refetch } = useCustomQuery(url, `pos-business-setup:${apiHost}:${queryInstance}`);
  const { mutateAsync, isLoading: saving } = useCustomSecuredMutation(url, { headers: { "Content-Type": "application/json" } });
  const queryClient = useQueryClient();
  const [selected, setSelected] = useState(BUSINESS_SETUP_SECTIONS[0].table);
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(0);
  const [form, setForm] = useState(null);
  const [errors, setErrors] = useState({});
  const [error, setError] = useState("");
  const [stale, setStale] = useState(false);
  const [message, setMessage] = useState("");
  const [warnings, setWarnings] = useState([]);
  const [pending, setPending] = useState(false);
  const submitting = useRef(false);
  const mounted = useRef(true);
  const formRef = useRef(null);
  useEffect(() => {
    mounted.current = true;
    return () => { mounted.current = false; };
  }, []);
  const catalog = useMemo(() => {
    if (data === undefined) return { tables: [], error: "" };
    if (data === null || typeof data !== "object" || Array.isArray(data)) return { tables: [], error: "Business setup returned an invalid response. Refresh and try again." };
    if (!data.success) return { tables: [], error: data.message || "Business setup data could not be loaded." };
    try { return { tables: normalizeBusinessSetupCatalog(data.data), error: "" }; }
    catch (failure) { return { tables: [], error: failure.message }; }
  }, [data]);
  const table = catalog.tables.find((item) => item.table === selected);
  const rows = useMemo(() => filterBusinessSetupRows(table?.rows || [], search), [table?.rows, search]);
  const lastPage = Math.max(0, Math.ceil(rows.length / 50) - 1);
  const currentPage = Math.min(page, lastPage);
  const visibleRows = rows.slice(currentPage * 50, currentPage * 50 + 50);
  const busy = saving || pending;
  const dirty = form && JSON.stringify(form.values) !== JSON.stringify(form.original);
  const panel = { backgroundColor: "var(--color-medPrimary)", borderColor: "var(--color-brandTertiary)", color: "var(--color-lighter)" };
  const secondary = { borderColor: "var(--color-brandTertiary)", color: "var(--color-lighter)" };
  const primary = { backgroundColor: "var(--color-brandPrimary)", color: buttonText };

  const discard = () => !dirty || window.confirm("Discard the unsaved changes to this record?");
  const clearFeedback = () => { setError(""); setErrors({}); setMessage(""); setWarnings([]); setStale(false); };
  const chooseSection = (name) => {
    if (busy || selected === name || !discard()) return;
    setSelected(name); setSearch(""); setPage(0); setForm(null); clearFeedback();
  };
  const openForm = (row = null) => {
    if (!table || busy || !discard()) return;
    const values = createBusinessSetupValues(table, row);
    setForm({ row, values, original: { ...values } }); clearFeedback();
    window.setTimeout(() => formRef.current?.scrollIntoView?.({ behavior: "smooth", block: "nearest" }), 0);
  };
  const reloadRecord = async () => {
    if (!form?.row || busy || !discard()) return;
    setPending(true);
    try {
      const refreshed = await refetch();
      if (!mounted.current || (localStorage.getItem("access_token") || "") !== sessionToken) return;
      const response = refreshed?.data?.success !== undefined ? refreshed.data : refreshed;
      if (!response?.success) throw new Error(response?.message || "The record could not be reloaded.");
      const freshTable = normalizeBusinessSetupCatalog(response.data).find((item) => item.table === selected);
      const row = freshTable?.rows.find((item) => String(item.id) === String(form.row.id));
      if (!row) throw new Error("This record is no longer in the loaded list. Cancel this edit and choose another record.");
      const values = createBusinessSetupValues(freshTable, row);
      setForm({ row, values, original: { ...values } }); clearFeedback(); setMessage("Latest record loaded. You can edit it now.");
    } catch (failure) { if (mounted.current) setError(failure.message || "The record could not be reloaded."); }
    finally { if (mounted.current) setPending(false); }
  };
  const save = async (event) => {
    event.preventDefault();
    if (!table || !form || submitting.current) return;
    if ((localStorage.getItem("access_token") || "") !== sessionToken) {
      setError("The developer session changed. Reopen Business Setup before saving."); return;
    }
    const fieldErrors = validateBusinessSetupValues(table, form.values);
    setErrors(fieldErrors); setError(""); setMessage(""); setWarnings([]);
    if (Object.keys(fieldErrors).length) { setError("Complete the highlighted fields before saving."); return; }
    submitting.current = true; setPending(true);
    try {
      const response = await mutateAsync(buildBusinessSetupPayload(table, form.values, form.row));
      if (!mounted.current || (localStorage.getItem("access_token") || "") !== sessionToken) return;
      if (!response?.success) {
        setStale(response?.code === "STALE_RECORD" || response?.code === "RECORD_NOT_FOUND");
        const fieldIssues = {};
        for (const issue of response?.errors || []) if (issue.column) fieldIssues[issue.column] = issue.message;
        setErrors(fieldIssues);
        throw new Error(response?.code === "DUPLICATE_ENTRY" ? "Duplicate entry" : response?.message || "The record could not be saved.");
      }
      const saved = response.data?.row;
      if (!saved?.id || !saved?.version || !saved?.values) throw new Error("The server did not return the saved record. Refresh the lists before editing again.");
      const values = createBusinessSetupValues(table, saved);
      setForm({ row: saved, values, original: { ...values } });
      setStale(false);
      setMessage(response.data.duplicate ? "Duplicate entry — this record already has these values. No changes were needed."
        : form.row ? "Changes saved." : `${singular[selected][0].toUpperCase()}${singular[selected].slice(1)} added.`);
      setWarnings(Array.isArray(response.data.warnings) ? response.data.warnings : []);
      void queryClient.invalidateQueries().catch(() => {});
    } catch (failure) {
      if (mounted.current) setError(failure.message || "Could not reach the server. Refresh the lists before trying again.");
    } finally {
      submitting.current = false;
      if (mounted.current) setPending(false);
    }
  };

  return <div className="mx-auto max-w-6xl space-y-5 font-[Poppins-Regular]" style={{ color: "var(--color-lighter)", "--business-setup-error": isDark ? "var(--color-redaccent)" : "#b91c1c" }}>
    <header className="rounded-3xl border p-5 sm:p-7" style={panel}>
      <p className="text-xs uppercase tracking-widest font-[Poppins-SemiBold]">Developer settings</p>
      <h2 className="mt-2 text-2xl font-[Poppins-Bold]">Business Setup</h2>
      <p className="mt-3 max-w-3xl text-sm leading-6">Create and edit business categories, corporations, business units, sales types, and their pricing mappings.</p>
      <p className="mt-2 text-xs opacity-75">Changes apply to the primary POS database. The reports database stays unchanged.</p>
    </header>
    <nav className="flex flex-wrap gap-2" aria-label="Business setup sections">
      {BUSINESS_SETUP_SECTIONS.map((section) => <button key={section.table} type="button" aria-pressed={selected === section.table} disabled={busy}
        onClick={() => chooseSection(section.table)} className="rounded-xl border px-4 py-3 text-xs font-[Poppins-SemiBold] disabled:opacity-50" style={selected === section.table ? primary : secondary}>{section.label}</button>)}
    </nav>
    {(isLoading || data === undefined && !loadError) && <p role="status" className="flex items-center gap-2 text-sm"><FiLoader className="animate-spin" /> Loading setup records…</p>}
    {(loadError || catalog.error) && <div role="alert" className="rounded-xl border p-4" style={panel}><p className="text-sm">{catalog.error || loadError.message || "Business setup could not be loaded."}</p><button type="button" onClick={() => refetch()} className="mt-3 rounded-lg border px-4 py-2 text-xs" style={secondary}>Try again</button></div>}
    {table && <div className={`grid min-w-0 gap-5 ${form ? "xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]" : ""}`}>
      <section className="min-w-0 rounded-2xl border p-5" style={panel} aria-label={`${table.label} records`}>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div><h3 className="font-[Poppins-SemiBold]">{table.label}</h3><p className="mt-1 text-xs opacity-75">{table.row_count ?? table.rows.length} saved records</p></div>
          <div className="flex flex-wrap gap-2">
            <button type="button" disabled={busy || isFetching} onClick={() => refetch()} aria-label="Refresh lists" className="rounded-xl border p-3 disabled:opacity-50" style={secondary}><FiRefreshCw className={isFetching ? "animate-spin" : ""} /></button>
            <button type="button" disabled={busy} onClick={() => openForm()} className="inline-flex items-center gap-2 rounded-xl px-4 py-3 text-xs font-[Poppins-SemiBold] disabled:opacity-50" style={primary}><FiPlus /> Add {singular[selected]}</button>
          </div>
        </div>
        <label className="mt-4 flex items-center gap-2 rounded-xl border px-3" style={{ borderColor: "var(--color-brandTertiary)" }}>
          <FiSearch aria-hidden="true" /><input type="search" aria-label={`Search ${table.label}`} value={search} onChange={(event) => { setSearch(event.target.value); setPage(0); }} placeholder="Search name or code" className="min-w-0 flex-1 bg-transparent py-3 text-sm outline-none" style={{ color: "var(--color-lighter)", colorScheme: isDark ? "dark" : "light" }} />
        </label>
        {table.rows_truncated && <p className="mt-3 text-xs">Showing the first {table.rows.length.toLocaleString()} records. Search applies to these loaded records.</p>}
        {visibleRows.length === 0 ? <p className="py-8 text-sm opacity-75">{search ? "No matching records." : `No ${table.label.toLowerCase()} yet. Add the first entry.`}</p>
          : <ul className="mt-3 divide-y" style={{ borderColor: "var(--color-brandTertiary)" }}>
            {visibleRows.map((row) => <li key={row.id} className="flex items-start justify-between gap-3 py-4">
              <div className="min-w-0"><p className="break-words text-sm font-[Poppins-Medium]">{businessSetupRowLabel(row) || "Unnamed record"}</p>
                <p className="mt-1 break-all text-xs opacity-75">{table.key_columns.map((key) => `${key}: ${row.values?.[key] ?? row.key?.[key] ?? ""}`).join(" · ")}</p>
                <p className="mt-1 text-xs opacity-75">{row.values?.Status || row.values?.deletestatus || ""}</p>
              </div>
              <button type="button" disabled={busy} aria-label={`Edit ${businessSetupRowLabel(row) || row.id}`} onClick={() => openForm(row)} className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border px-3 py-2 text-xs disabled:opacity-50" style={secondary}><FiEdit2 /> Edit</button>
            </li>)}
          </ul>}
        {rows.length > 50 && <div className="mt-4 flex items-center justify-between gap-2 text-xs">
          <button type="button" disabled={currentPage === 0} onClick={() => setPage(currentPage - 1)} className="rounded-lg border px-3 py-2 disabled:opacity-50" style={secondary}>Previous</button>
          <span>{currentPage * 50 + 1}–{Math.min(rows.length, currentPage * 50 + 50)} of {rows.length}</span>
          <button type="button" disabled={currentPage === lastPage} onClick={() => setPage(currentPage + 1)} className="rounded-lg border px-3 py-2 disabled:opacity-50" style={secondary}>Next</button>
        </div>}
      </section>
      {form && <form ref={formRef} onSubmit={save} className="min-w-0 space-y-5 rounded-2xl border p-5" style={panel} aria-label={`${form.row ? "Edit" : "Add"} ${singular[selected]}`}>
        <div><h3 className="font-[Poppins-SemiBold]">{form.row ? "Edit" : "Add"} {singular[selected]}</h3>
          <p className="mt-2 text-xs opacity-75">Fields marked * are required.{form.row ? " Matching codes are fixed for existing records." : " Choose a unique code for the new entry."}</p></div>
        <div className="grid gap-4 sm:grid-cols-2">{table.fields.map((field) => <SetupField key={field.name} field={field} value={form.values[field.name] ?? ""} editing={Boolean(form.row)} busy={busy} error={errors[field.name]} isDark={isDark}
          onChange={(value) => { setForm((previous) => ({ ...previous, values: { ...previous.values, [field.name]: value } })); setErrors((previous) => ({ ...previous, [field.name]: "" })); setError(""); setMessage(""); setWarnings([]); }} />)}</div>
        {error && <p role="alert" className="text-sm font-[Poppins-Medium]" style={{ color: "var(--business-setup-error)" }}>{error}</p>}
        {stale && <button type="button" disabled={busy} onClick={reloadRecord} className="inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-xs disabled:opacity-50" style={secondary}><FiRefreshCw /> Reload record</button>}
        {message && <p role="status" className="text-sm font-[Poppins-Medium]">{message}</p>}
        {warnings.length > 0 && <ul className="list-disc space-y-1 pl-4 text-xs" aria-label="Warnings">{warnings.map((warning, index) => <li key={index}>{typeof warning === "string" ? warning : warning.message}</li>)}</ul>}
        <div className="flex flex-wrap gap-3">
          <button type="submit" disabled={busy} className="inline-flex items-center gap-2 rounded-xl px-5 py-3 text-sm font-[Poppins-SemiBold] disabled:opacity-50" style={primary}>{busy ? <FiLoader className="animate-spin" /> : <FiSave />}{busy ? "Saving…" : form.row ? "Save changes" : `Add ${singular[selected]}`}</button>
          <button type="button" disabled={busy} onClick={() => { if (discard()) { setForm(null); clearFeedback(); } }} className="inline-flex items-center gap-2 rounded-xl border px-4 py-3 text-sm disabled:opacity-50" style={secondary}><FiX /> Cancel</button>
        </div>
      </form>}
    </div>}
  </div>;
}

export default function PosBusinessSetup({ isDark = false }) {
  const apiHost = useApiHost();
  const developerMode = usePosDeveloperSession();
  const { themeSettings } = useTheme();
  const sessionToken = localStorage.getItem("access_token") || "";
  const buttonText = readableBrandText(themeSettings?.[isDark ? "Dark_Primary" : "Light_Primary"], isDark);
  if (!developerMode) return <p className="p-6 font-[Poppins-Regular]" style={{ color: "var(--color-lighter)" }}>A developer session is required to manage Business Setup.</p>;
  if (!apiHost) return <p role="status" className="p-6 font-[Poppins-Regular]" style={{ color: "var(--color-lighter)" }}>Waiting for the configured server address…</p>;
  // Remount forms if either the server or developer session changes.
  return <BusinessSetupEditor key={`${apiHost}:${sessionToken}`} apiHost={apiHost} sessionToken={sessionToken} isDark={isDark} buttonText={buttonText} />;
}
