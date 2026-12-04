import React from "react";

export default function OrderAllergyField({ value, onChange, disabled = false, compact = false }) {
  return (
    <label className={`block font-[Poppins-Regular] ${compact ? "sm:flex sm:items-start sm:gap-4" : ""}`}>
      <span className={`block text-sm font-[Poppins-Medium] ${compact ? "sm:w-48 sm:shrink-0" : "mb-2"}`} style={{ color: "var(--app-text)" }}>
        Customer allergies <span className="text-xs font-[Poppins-Regular]" style={{ color: "var(--app-muted-text)" }}>(optional)</span>
      </span>
      <span className="block min-w-0 flex-1">
        <textarea
          value={value}
          onChange={(event) => onChange(event.target.value)}
          disabled={disabled}
          maxLength={1000}
          rows={compact ? 1 : 2}
          placeholder={disabled ? "Loading saved allergies…" : "e.g. peanuts, shellfish, dairy"}
          className="mt-1 block w-full resize-y rounded-xl border px-3 py-2 text-sm font-[Poppins-Regular] outline-none focus:ring-2 focus:ring-[var(--color-brandPrimary)] disabled:opacity-60 sm:mt-0"
          style={{ backgroundColor: "var(--app-surface-soft)", borderColor: value.trim() ? "var(--color-redaccent)" : "var(--app-border)", color: "var(--app-text)" }}
        />
        <span className="mt-1 block text-xs" style={{ color: "var(--app-muted-text)" }}>
          {value.length > 1000
            ? "Includes multiple declarations. Keep unchanged, or limit an edit to 1,000 characters."
            : "Enter any allergies the customer reports. Leave blank if none are reported."}
        </span>
      </span>
    </label>
  );
}
