import { BUSINESS_SETUP_SECTIONS } from "../businessSetup.js";

export function businessSetupFixture() {
  return { tables: BUSINESS_SETUP_SECTIONS.map((section) => {
    const fields = section.fields.map((name) => {
      const number = name.startsWith("Print_Color") || section.table === "tbl_main_corporations" && name === "Corp_Code";
      const status = ["Status", "deletestatus"].includes(name);
      const field = { name, label: name.replaceAll("_", " "), type: number ? "number" : status ? "select" : name.includes("Address") || name === "Notes" ? "textarea" : "text",
        max_length: 1000, required: section.keys.includes(name) || /(_Name|description)$/.test(name) || status || number,
        immutable: section.keys.includes(name), default_value: status ? "Active" : name.startsWith("Print_Color") ? "0" : "" };
      if (status) field.options = [{ value: "Active", label: "Active" }, { value: "Inactive", label: "Inactive" }];
      if (number) { field.min = name === "Corp_Code" ? 1 : 0; field.max = name === "Corp_Code" ? 9007199254740991 : 255; }
      if (name === "Date_Open") Object.assign(field, { type: "date", required: true, allow_unknown: true });
      if (section.table === "tbl_main_business_units" && name === "Category_Code") Object.assign(field, { type: "select", options: [{ value: "CAT-1", label: "Restaurant" }] });
      if (section.table === "tbl_main_business_units" && name === "Corp_Code") Object.assign(field, { type: "select", options: [{ value: "", label: "Unassigned" }, { value: "201", label: "Sample Corp" }] });
      if (section.table === "tbl_pricing_by_sales_type" && name === "busunitcode") Object.assign(field, { type: "select", options: [{ value: "UNIT-1", label: "Sample branch" }] });
      if (section.table === "tbl_pricing_by_sales_type" && name === "sales_type_id") Object.assign(field, { type: "select", options: [{ value: "ST-1", label: "Dine in" }] });
      return field;
    });
    const values = Object.fromEntries(fields.map((field) => [field.name, field.default_value]));
    for (const key of section.keys) values[key] = { Category_Code: "CAT-1", Corp_Code: "201", Unit_Code: "UNIT-1", sales_type_id: "ST-1", busunitcode: "UNIT-1" }[key];
    for (const name of section.fields) {
      if (name.endsWith("_Name") || name === "description") values[name] = "Sample record";
      if (name === "Date_Open") values[name] = "0000-00-00";
    }
    if ("pricing_category" in values) values.pricing_category = "PC-1";
    return { table: section.table, label: section.label, key_columns: section.keys, fields,
      rows: [{ id: "11", version: `version-${section.table}`, key: Object.fromEntries(section.keys.map((key) => [key, values[key]])), values }], row_count: 1, rows_truncated: false };
  }) };
}
