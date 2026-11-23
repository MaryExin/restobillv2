# Manual business setup integration tests

From the repository root on macOS:

```sh
python3 installer/runtime/smoke-business-import.py
```

The runner requires the existing standalone installer caches at
`installer/cache/standalone-runtime/darwin` and `installer/cache/build-vendor`.
It starts disposable MariaDB and PHP HTTP servers on randomly selected loopback
ports. It denies access to `/Applications/XAMPP`, verifies the temporary database
directory before any writes, uses the schema-only installer SQL with synthetic
records, and stops both servers and removes their temporary data on success or
failure. It does not read an installed backend configuration.

The PHP fixture retains internal merge-engine checks for previews, references,
unchanged `Duplicate entry` skips, preserved local IDs and generic defaults,
large numeric corporation keys, database collation conflicts, stale previews,
and full rollback when a trigger rejects the final insert. It also exercises the
production unit-scoped sales-type pricing helper. Manual-service race checks
ensure a concurrent create cannot become an update and a stale edit cannot
overwrite another saved change.

The HTTP fixture calls the actual developer-only manual setup endpoint with GET
and JSON POST requests. It checks missing/ordinary/invalid authentication, field
metadata, creation for all five forms, duplicate rejection, explicit edits,
immutable keys, stale versions, large numeric IDs and reference validation.
There is no CSV upload in the public form workflow. A final database read confirms
the HTTP results and report-data isolation. Synthetic credentials and JWTs stay
in private temporary files and are never printed.
