// Visible fields verified against the exported primary schema and CSV headers.
// Local IDs, usertracker and createdtime are managed by the server.
export const BUSINESS_SETUP_SECTIONS = [
  { table: "tbl_main_business_category", label: "Business Categories", keys: ["Category_Code"],
    fields: ["Category_Code", "Category_Name", "Category_Description", "Print_Color1", "Print_Color2", "Print_Color3", "Status", "Remarks"] },
  { table: "tbl_main_corporations", label: "Corporations", keys: ["Corp_Code"],
    fields: ["Corp_Code", "Corp_Name", "Corp_Address", "Corp_TIN", "Status", "Remarks"] },
  { table: "tbl_main_business_units", label: "Business Units", keys: ["Category_Code", "Unit_Code"],
    fields: ["Category_Code", "Corp_Code", "Unit_Code", "Unit_Name", "Unit_TIN", "Unit_Address", "Business_Type", "VAT_Registration", "Region_Name", "Area_Name", "Notes", "MD", "GM", "BP", "Code_2", "Status", "Remarks", "Date_Open"] },
  { table: "lkp_sales_type", label: "Sales Types", keys: ["sales_type_id"], fields: ["sales_type_id", "description", "deletestatus"] },
  { table: "tbl_pricing_by_sales_type", label: "Pricing by Sales Type", keys: ["busunitcode", "sales_type_id"], fields: ["busunitcode", "sales_type_id", "pricing_category", "deletestatus"] },
];

export function normalizeBusinessSetupCatalog(data) {
  if (!Array.isArray(data?.tables)) throw new Error("Business setup data could not be loaded.");
  return BUSINESS_SETUP_SECTIONS.map((section) => {
    const table = data.tables.find((item) => item.table === section.table);
    if (!table || !Array.isArray(table.fields) || !Array.isArray(table.rows) ||
        section.fields.some((name) => !table.fields.some((field) => field.name === name))) {
      throw new Error(`${section.label} fields could not be loaded. Refresh and try again.`);
    }
    return {
      ...table, label: section.label, key_columns: section.keys,
      fields: section.fields.map((name) => {
        const field = table.fields.find((item) => item.name === name);
        return { ...field, immutable: section.keys.includes(name) || field.immutable === true };
      }),
    };
  });
}

export function createBusinessSetupValues(table, row = null) {
  return Object.fromEntries(table.fields.map((field) => [field.name,
    String(row ? row.values?.[field.name] ?? "" : field.default_value ?? ""),
  ]));
}

export function validateBusinessSetupValues(table, values) {
  const errors = {};
  for (const field of table.fields) {
    const raw = String(values[field.name] ?? "");
    const value = raw.trim();
    if (field.required && !value) errors[field.name] = "This field is required.";
    else if (field.max_length && [...raw].length > field.max_length) errors[field.name] = `Use ${field.max_length} characters or fewer.`;
    else if (field.type === "number" && value && !/^\d+(?:\.0+)?$/.test(value)) errors[field.name] = "Enter a whole number.";
    else if (field.type === "number" && value && Number.isFinite(field.min) && Number(value) < field.min) errors[field.name] = `Enter ${field.min} or more.`;
    else if (field.type === "number" && value && Number.isFinite(field.max) && Number(value) > field.max) errors[field.name] = `Enter ${field.max} or less.`;
  }
  return errors;
}

export function buildBusinessSetupPayload(table, values, row = null) {
  const permitted = BUSINESS_SETUP_SECTIONS.find((item) => item.table === table.table);
  if (!permitted) throw new Error("This setup section is not supported.");
  if (row && (!String(row.id || "") || !String(row.version || ""))) throw new Error("This record has no current version. Refresh before editing.");
  const fields = {};
  for (const name of permitted.fields) {
    const value = row && permitted.keys.includes(name) ? row.values?.[name] : values[name];
    fields[name] = String(value ?? "");
  }
  return { action: row ? "update" : "create", table: table.table, values: fields,
    ...(row ? { id: String(row.id), version: String(row.version) } : {}),
  };
}

export function businessSetupRowLabel(row) {
  const values = row.values || {};
  return String(values.Category_Name || values.Corp_Name || values.Unit_Name || values.description || values.pricing_category || "");
}

export function filterBusinessSetupRows(rows, search) {
  const query = String(search).trim().toLocaleLowerCase();
  if (!query) return rows;
  return rows.filter((row) => Object.values(row.values || {}).some((value) => String(value ?? "").toLocaleLowerCase().includes(query)));
}
