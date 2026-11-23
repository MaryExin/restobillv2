# Business Setup

Sign in with the separate Developer account and open **Settings → Business Setup**.
The single tab has five sections with input fields and existing records. Choose
a section, fill in its fields, and use **Add** to create a record. Select **Edit**
on an existing record to change its details, then **Save changes**.

| Section | Existing database table | Business key |
| --- | --- | --- |
| Business categories | `tbl_main_business_category` | `Category_Code` |
| Corporations | `tbl_main_corporations` | `Corp_Code` |
| Business units | `tbl_main_business_units` | `Category_Code` + `Unit_Code` |
| Sales types | `lkp_sales_type` | `sales_type_id` |
| Pricing by sales type | `tbl_pricing_by_sales_type` | `busunitcode` + `sales_type_id` |

Creating a record with an existing business key shows **Duplicate entry** and
does not overwrite anything. Editing is explicit: the selected record keeps
its business keys and local `ID` or `seq`. Saving identical details makes no
change. If another session changes the record, reload it before editing again.

Category and corporation records are available in the business-unit dropdowns.
A blank corporation means unassigned. Business units and sales types are
available in the pricing form. Create related records in their sections first.
The server manages sales/pricing audit timestamps and user tracking fields.

All changes use the configured primary POS database. `reports_database` and
other records are unchanged. No CSV upload or database reset is needed.
Ordinary administrator accounts cannot access this developer feature.

After Developer authorization, the API automatically creates any missing table
used by these five forms from the reviewed schema catalog. New tables use
`utf8mb4_general_ci`; they start empty. The configured database account needs
CREATE permission for this first use. Existing tables, records, accounts, and
settings are preserved. Automatic setup does not add missing columns or change
an existing table's types or indexes; those differences still need a reviewed
manual migration. A failed table setup returns HTTP 503 with guidance instead
of resetting the database.

The supplied CSV headers and audited
`2026-11-13_grumpy_primary_schema.sql` were inspected for field definitions.
The repository has no `database/schema.sql` or schema `README.md`.
The implementation preserves these existing differences:

- Corporation `Corp_Code` is numeric; business-unit `Corp_Code` is text.
- `Unit_Code` permits 255 characters; pricing `busunitcode` permits 45.
- Sales-type `createdtime` is text; pricing-map `createdtime` is a datetime.
- Existing business master tables may use Latin-1; sales and pricing tables use
  UTF-8. Automatic setup preserves existing encodings and creates missing tables
  with `utf8mb4_general_ci`.
- Fields are non-nullable. Blank descriptive text is supported.
- Dates use `YYYY-MM-DD`. Legacy zero dates are retained only when allowed by
  the database settings.

Numeric codes and local IDs are handled without losing their stored precision.
Pricing resolves the chosen business unit's sales-type mapping, including when
different units have sales types with the same description.

## Local development

The Vite frontend and the XAMPP PHP document root are separate. Starting or
building Vite does not deploy backend files. If
`/api/pos_business_setup.php` returns HTTP 404 on localhost, check that the
document root contains that endpoint plus `src/PosBusinessSetup.php`,
`src/PosBusinessSetupImport.php`, `api/pos_auto_schema.php`, and the complete
`src/pos-schema/` directory, alongside the existing secured API dependencies.
Preserve the local configuration and any customized backend files when syncing.
The standalone installers already bundle these files together with the app.
