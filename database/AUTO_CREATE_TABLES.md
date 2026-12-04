# Automatic creation of missing POS tables

The packaged PHP backend creates approved missing POS tables when the relevant
API is used. Existing access checks still apply. QR host authorization is
created only through an authorized POS request; public QR calls must first
present an existing valid host token.

The helper only runs `CREATE TABLE IF NOT EXISTS` for the requested table names
and their foreign-key parents. It checks the database selected on the supplied
connection. It does not create databases, import sample data, create accounts,
reset passwords, activate report mirroring, truncate rows, or alter existing
tables. An existing table with missing columns still needs a reviewed migration.

The configured database account needs `CREATE` permission when a required table
is absent. A failed preparation returns HTTP 503 using the API's existing JSON
response format and a safe explanation. Alternatively, an administrator can
select the correct database and run the matching CREATE-only file:

- [Primary POS tables](2026-11-16_auto_create_primary.sql): select your existing/custom primary database.
- [Report tables](2026-11-16_auto_create_report.sql): select `reports_database`.

Both files preserve existing tables and rows. They contain 88 approved primary
definitions and 87 report definitions, no `USE`, `CREATE DATABASE`, `INSERT`, `DROP`, or `ALTER`
statements. New tables use `utf8mb4_general_ci`; new InnoDB tables use dynamic
row formatting so wider UTF-8 fields fit. No frontend payload names changed.

Order allergy declarations use the additional primary-only
`tbl_pos_order_allergy_logs` table. QR setup/intake, normal POS order saving and
editing, and existing-order reads prepare it automatically before accessing it.
Its create-only SQL is also available in
[the allergy log migration](2026-12-03_pos_order_allergy_logs.sql). Existing table
contents are preserved. Each declaration or change is linked to its branch and
QR order or POS transaction; empty input is optional, and explicit POS clears
retain the prior history. The optional API field is `allergy_notes`.

## Verified sources and explicit design choices

The main definitions come from the audited November 13 Grumpy primary/report
exports. CSV headers were checked for the affected tables. This checkout has no
`database/schema.sql` or `database/README.md`; the product CSV also contains
pre-existing conflict markers, so the audited SQL is used for its field types.
Existing migrations provide announcement settings and user permissions. The
layout definition matches the previous layout API and its CSV header.

Four previously absent tables are newly defined from their actual API read/write
contracts in [the optional API definitions](2026-11-16_pos_optional_api_tables.sql):
`tbl_pos_printers`, `tbl_toggle_kiosks_type`, `tbl_order_id`, and the report-only
`tbl_pos_report_backfill_jobs`. Their types, defaults, nullable fields and indexes
are explicit new schema decisions, not recovered historical definitions. Order
identifiers remain strings with a unique key; report job initialization and retry
fields retain the defaults required by the existing code.

The unrelated legacy HRIS table `tbl_payroll_employee_masterlist` is deliberately
excluded from automatic creation: its 86 VARCHAR fields exceed MySQL's row-size
limit if converted to UTF-8 without redesigning field types. Its existing schema
is untouched and remains documented in the original audited export. Other
unreviewed ERP tables are not inferred from a failed query.

## Backend implementation

`backend/api/pos_auto_schema.php` accepts PDO or mysqli connections:

```php
require_once __DIR__ . '/pos_auto_schema.php';
// Keep the endpoint's existing authorization and input validation before this.
posEnsureTables($pdo, ['tbl_pos_qr_orders', 'tbl_pos_qr_order_items']);
$pdo->beginTransaction();
// Existing business transaction logic follows.
```

For report-only storage, pass a connection already selecting the report database
and the `'report'` catalog. Never call the helper inside a business transaction:
MySQL DDL can commit it implicitly, so the helper rejects that situation before
any creation. Its request cache is scoped to the connection, selected database,
and catalog. It does not accept request-supplied schema paths or unapproved names.

The runtime catalogs are shipped in `backend/src/pos-schema/`. Keep that directory
when copying the backend. Rebuild the catalogs and manual SQL after a reviewed
schema change with `python3 backend/tools/build_auto_schema.py`.

## Validation

`python3 backend/tests/run_pos_auto_schema_test.py` uses a private temporary
MariaDB instance with installed XAMPP access blocked. It validates every catalog
definition, both PDO and mysqli, foreign-key order, repeated requests, preserving
existing rows/schema, selected-database cache isolation, views, transaction
rollback, and missing CREATE privileges. QR and optional-feature suites exercise
real HTTP requests and database writes only against disposable fixtures.
