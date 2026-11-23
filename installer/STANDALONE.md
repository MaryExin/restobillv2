# Lightem standalone setup

This is a separate Windows/Mac installer edition. It installs the desktop POS, backend, Composer dependencies and private PHP/Apache/MariaDB services. Client computers do not need XAMPP. The original `installer:*` and `setup:*` commands continue to build the XAMPP edition.

The installer infrastructure was imported from local branch `installer-bundle` at `5ff5b340` into the current POS code. Current QR ordering, occupied-table handling, additional orders, billing protection and printing remain part of the application. Standalone API connections use the configured HTTP origin (normally port 8080), while private database connections use the configured MariaDB port (normally 3307).

Fresh standalone installation asks for a **primary database name**, with no prefilled CNC or Grumpy name. Windows shows a database-name page in its installation wizard; Mac shows a database-name dialog to the signed-in desktop user before changing services or store data. Use 1–64 letters, digits or underscores, starting with a letter. System database names and `reports_database` cannot be used for the primary database. The report database stays **`reports_database`**. App-only updates retain their configured names. Start fresh asks for the primary name again: reuse the current name or choose a new unused name. The report name stays fixed. Interrupted setup/reset resumes its saved choice without asking for a replacement name.

The fresh schema was compared with the existing Grumpy databases on November 13, 2026: 82 primary tables, plus 84 report tables including the reviewed QR additions. It preserves Grumpy's field types, defaults, indexes and nullability. Ordinary fresh setup creates an empty generic store. A private build with `--initial-data` instead copies the supplied starting records into both databases; the separate XAMPP-import choice remains available. Fresh setup and explicit XAMPP imports include the reviewed schema additions. App-only updates do not add or alter tables or records; an incompatible schema blocks the update before app replacement. Schema-only exports are [primary SQL](../database/2026-11-13_grumpy_primary_schema.sql) and [report SQL](../database/2026-11-13_reports_database_schema.sql); the [schema audit](../database/2026-11-13_grumpy_schema_export.json) records their provenance and hashes. Select the destination database before manually importing these exports; they contain no hardcoded database selection or customer rows.

The QR menu still runs on the POS computer's port 8787 while the desktop app is open. Phone requests stay on that same host; they do not connect to a phone's localhost or directly to MariaDB. After fresh setup, sign in and select the store to configure its QR host, then generate the restaurant's Wi-Fi QR code. Fresh installations contain store setup defaults and five dining tables; product/menu data must be configured or imported.

For phone access on Windows, allow **Lightem Pos Standalone** on the restaurant's **Private network** when Windows Firewall asks. The installer opens the backend's port 8080; QR ordering uses the desktop app's separate port 8787. If the prompt was previously denied or suppressed, an administrator must allow inbound TCP 8787 for that app from the local subnet. A working preview on the POS alone does not prove phone access. On Mac, allow incoming connections to Lightem Pos if the application firewall asks. The phone and POS must be on the same local network without client isolation.

## First installation with an existing store backup

Build a private standalone installer with `--initial-data /path/to/store-backup.sql` to initialize **both** the chosen primary database and `reports_database` from the same supplied records. This option applies only to a first installation with empty destination databases. It preserves the backup's business configuration, products, prices, counters and existing POS/developer accounts. Sign in with the existing POS credentials; setup does not replace their passwords or add the generic store/admin defaults. Database connection passwords and the application's signing key are still generated for the new computer. A missing developer account receives a separate generated primary-only developer login; a backup without an active POS account is rejected.

The build validates the dump as data and packages a checksummed row payload. Setup uses reviewed table definitions and prepared inserts; it does not execute the dump's SQL, select its original database name, or overwrite populated destinations. NULL values, explicit zero IDs, UTC timestamps and legacy zero dates are preserved. New feature/report tables absent from the backup start empty. The ordinary **Update app and backend only** path preserves installed databases and never imports this payload. **Start fresh** retains its existing behavior: verify a backup of both databases, then create an empty generic store. Selecting **Copy data from XAMPP** uses that explicit migration instead of the bundled starting data.

Use the option for each platform with the same version/build ID, for example:

```sh
npm run standalone -- installer:win --offline --generic-profile --initial-data /path/to/store-backup.sql --build-id 20261119090000
npm run standalone -- installer:mac --offline --generic-profile --initial-data /path/to/store-backup.sql --build-id 20261119090000
```

These installers have `Initial-Data` in their filenames and contain private store records and saved account hashes. Keep them in the store's private distribution; do not publish them to the general update feed. The source backup and generated data belong in external storage or ignored `installer/cache` / `installer/stage` directories, never versioned schema/source files. Omit `--initial-data` for the normal empty generic installer; a new build clears any previous staged starting data.

## Build commands

Run the complete build on a Mac with the project's dependencies and offline packaging/runtime caches prepared:

```sh
npm run standalone -- installer:all --offline --generic-profile
```

This builds the Windows and Mac full installers with one build ID, prepares their update feed, builds both native setup apps with both full installers embedded, and creates the combined ZIP. To combine already-built matching setup apps:

```sh
npm run standalone -- installer:bundle
```

A fix for one platform can be delivered through the same shared setup screen
without rebuilding the other platform's full installer. Keep the working full
installer and its `release-entry.json` in its existing output folder, build only
the changed platform with the same semantic version and a newer build ID, then
rebuild both native setup wrappers:

```sh
npm run standalone -- installer:win --offline --version 0.0.1 --build-id 20261001100000
npm run standalone -- installer:release
npm run standalone -- setup:win --offline
npm run standalone -- setup:mac --offline
npm run standalone -- installer:bundle
```

Both wrappers embed the corrected Windows installer and the unchanged Mac
package. Their common bundle build ID is the newer of the two full installer
build IDs. Each embedded installer keeps its own version/build ID and checksum;
the selected platform's identity controls update comparisons, labels and saved
installer filenames. The Mac setup wrapper is rebuilt to include the new
Windows option, while the working Mac `.pkg` remains byte-for-byte unchanged.
Different semantic versions or mixed standalone/XAMPP editions are rejected.

Individual steps are available:

```sh
npm run standalone -- installer:win --offline --version 0.0.2 --build-id 20261001090000
npm run standalone -- installer:mac --offline --version 0.0.2 --build-id 20261001090000
npm run standalone -- installer:release
npm run standalone -- setup:win --offline
npm run standalone -- setup:mac --offline
npm run standalone -- installer:bundle
```

Output is isolated under `release/standalone/full-setup/` and `release/standalone/setup-app/`. Staging is under `installer/stage/standalone/`. The final download is `Lightem-Standalone-Setup-<version>-<buildId>-Windows-and-Mac.zip`. The command accepts npm's standard `--` separator; it is one `standalone` script followed by a subcommand.

Vendor packages default to `installer/cache/build-vendor`; override with `--vendor /path/to/vendor`. Only declared Composer packages are included. Normal builds package no deployment credentials, uploaded images, existing accounts or sales rows. Explicit `--initial-data` builds include the selected store records and existing account hashes. See [runtime preparation](runtime/README.md) for pinned binary sources, integrity checks, licenses and cache preparation. The runtime currently uses PHP 8.2.4, Apache 2.4.56 and MariaDB 10.4.28; validate newer runtime versions before replacing that pinned set. Runtime binaries are assembled from verified development inputs; XAMPP itself is not installed on customer devices.

## Installation

Extract the combined ZIP, then open the native Windows setup executable or extract the Mac ZIP and open `Lightem Setup.app`. Both show the Windows/Mac selection screen. The **Copy data from XAMPP** checkbox appears above the platform cards and starts unchecked. Leave it unchecked to install without inspecting or starting XAMPP. Selecting this computer installs locally; selecting the other OS saves its default full installer for another computer. To import on another computer, open that platform's native setup app from the combined ZIP there.

Install the standalone server on the main store computer. New Windows installations use `http://<store-computer-LAN-IP>:8080/api` for POS/tablet devices; macOS uses `http://<store-computer-LAN-IP>:8080/api`. Existing Windows standalone installations retain their recorded HTTP port when updated. The backend accepts local/private network clients. MariaDB listens on loopback port 3307 only. The primary database uses the name entered during installation; the report database remains `reports_database`. Root and application accounts receive generated passwords; credentials are never included in the public installation descriptor. Administrator/root control of the host still permits access to its local files.

Windows installs a separate **Lightem Pos Standalone** desktop app and profile. It uses `C:\ProgramData\LightemStandalone` and the `LightemDatabase` / `LightemApache` services. macOS uses `/Library/Application Support/LightemStandalone`, versioned binaries under `/Library/Lightem/runtime`, and launchd jobs `com.lightem.standalone.database` / `com.lightem.standalone.http`. Services start automatically with the operating system. On Apple Silicon, the bundled Intel server binaries need Rosetta; its first installation requires internet. Installation is otherwise offline.

Fresh installs create empty databases, an initial administrator login, and a separate developer login. Configure the store before trading. Close connected standalone POS applications before updating. The installer checks its own occupied ports and service ownership before replacement.

**Windows coexistence:** new standalone installations use HTTP port 8080. Only checking **Copy data from XAMPP** requests source inspection and copying into the private databases. Unchecked setup creates an empty store when no standalone store exists; it does not require XAMPP to be installed or running. Keep the recognized `C:\xampp` MySQL server running on localhost port 3306 and pause sales during the copy. For direct or unattended Windows setup, `/COPYXAMPP` explicitly requests a copy; the default without it starts empty when no private store exists. Setup validates both databases with its own bundled PHP, copies settings/media and data, then checks the copy against the source. XAMPP PHP is never executed or reconfigured, so GD may remain disabled or absent there. XAMPP services and their startup settings are not changed. Its apps and database browser continue using their original server on port 80.

The Windows desktop has a separate install identity, directory and settings, and rejects a destination containing another app. Existing XAMPP sales, POS logins and settings are retained in the copied backend; the standalone database account gets a generated password. The two stores are independent after copying; they do not synchronize subsequent changes. If source data changes while copying, setup refuses to activate an inconsistent copy. The original databases stay intact.

Existing Windows standalone updates retain their recorded port (80 for older installations, 8080 for new ones), without copying over their databases from XAMPP. The default app-only option preserves both databases; the separately confirmed Start fresh option asks for the primary name and resets both after verified backups. When upgrading an earlier standalone desktop that shared the old app name, setup copies only its proven matching terminal, printer and business settings to the new separate app; the previous application remains installed. An unfinished copy retains its private data and credentials; select the import checkbox again to resume it. With import unchecked, setup stops before accessing XAMPP and explains how to resume instead of replacing partial data with an empty store. If another program occupies standalone's selected port or database port 3307, setup stops without changing that program.

Windows updates and copies of older stores accept the complete absence of two legacy optional tables: `tbl_pos_discount_type_sales_type` and `tbl_pos_zreading_archive_log`. Setup preserves that schema rather than creating these tables. Without the discount mapping table, custom discount setup is unavailable and custom-discount queries return no options; built-in statutory/manual discounts continue to use their existing behavior. An authorized database reset skips only these two tables when absent. Missing columns in a present table, and missing required tables, still block an update. Fresh databases must pass the complete bundled schema check. Verification reports the absent optional tables in `optionalTablesUnavailable`.

**macOS coexistence:** standalone uses HTTP port 8080, including when updating an earlier standalone installation from port 80. Local desktop connection settings follow the new port; intentionally configured remote servers are preserved. Only checking **Copy data from XAMPP** copies a recognized local XAMPP store with both databases, backend settings and media. Default setup ignores XAMPP and creates an empty store when no standalone store exists. Keep XAMPP MySQL running and pause sales on connected devices during the copy. Its services and startup jobs are not stopped or reconfigured. Setup verifies schema, rows and stored database objects before activating the private backend. Existing POS logins and JWT settings are retained, and the application database password is rotated. The original XAMPP files/databases remain available for recovery. Interrupted migrations require the import checkbox to be selected again and may resume only when both source and copied data still match the saved verification record; changed data requires review. Failed checks stop setup without silently replacing an unrecognized database. Keep XAMPP until migration and store testing have succeeded.

Operational database backups use the private `database-backups` directory outside the web root. Installer recovery copies and generated credential files remain administrator-only.

## Desktop configuration included in the build

Use `--generic-profile` for a clean-store installer. This clears packaged tenant, store, terminal and printer defaults while retaining the software provider details, and sets `LOCAL` to `http://localhost:8080`. It does not edit `public/`. Configure the store and online sync tenant after installation. Existing standalone settings are still preserved during updates.

Without `--generic-profile`, standalone builds use the desktop settings in this checkout's `public/` folder: `ip.txt`, `printer.txt`, `businessInfo.json`, `pos-config.json`, and `printer_categories.json`. The tenant is taken from `public/ip.txt` (currently `GRUMPYJOE`). The builder changes only the `LOCAL` address to `http://localhost:8080`; it preserves the source `WEB` and `TENANT` values. Product and sales sync resolve their online server from `TENANT`. The current source `WEB: https://` is a placeholder, not a resolved server address. Check all five files before making a store-specific build: this checkout's POS profile still contains older Crab & Crack defaults.

These files are written beside `app.asar` in the installed Windows app's `resources/` folder, and under `/Applications/Lightem Pos.app/Contents/Resources/` on Mac. Matching copies are packaged in `resources/images/` and the frontend bundle. The original `public/` files are not modified by the build. Edit those source files before building for a different store or terminal. Receipt and printer defaults are copied as provided, including any placeholders in the source.

Updates restore existing desktop settings first, then fill missing or blank values from the packaged defaults. Existing nonblank tenant, endpoint, printer, business and terminal settings are retained. A different existing tenant is not populated with this build's store profile. Existing arrays are retained, including deliberately empty printer category lists. This repairs the blank tenant from earlier standalone installers without resetting databases or overwriting configured devices.

Electron generates the application archive, native unpacked modules, icons and Windows elevation helper. Standalone updates use `system-release.json` and the built-in updater; the legacy `app-update.yml` file is not needed.

The Mac build produces a default `.pkg` and a separate `-import-xampp.pkg` with the same application/backend payload. Only the protected installer script's fixed import selection differs. Both checksums are recorded in release metadata and both variants are embedded in each native setup app; the checkbox selects the verified variant without writing a shared migration flag to the client. Online updates use the default package, whose existing-installation choice defaults to preserving the standalone databases. Keep the import package with its release when publishing setup bundles.

## Existing-installation choices

**Update app and backend only** is the default. It replaces application and backend files while leaving both databases' schema, records, accounts, passwords and JWT settings unchanged. Compatibility checks are read-only. Missing required tables or columns block the update before app replacement; setup does not silently migrate an existing database in this mode.

**Start fresh** requires a separate confirmation. It asks for the target primary name and keeps `reports_database` fixed. Reuse the current primary name or enter a new unused name. Setup exports both original databases with their rows and stored objects, and verifies the backup through a temporary restore before clearing either active database. It stages and validates the fresh schema first. Successful reset creates the generic store defaults, five tables and new POS administrator/developer logins; database connection credentials stay unchanged. When the primary name changes, setup updates the backend mapping and adds the required account privileges for that target. Existing target databases or conflicting privileges block the reset. Recovery restores the original names, records, configuration and grants. Existing desktop printer, terminal and business settings remain available. This option is for completed standalone installations, not an interrupted first installation or import.

Reset backups and configuration snapshots are stored in the installer's administrator-only recovery directory: `C:\ProgramData\LightemStandalone\Installer\backups\standalone-<run>\database-reset` on Windows and `/Library/Application Support/LightemStandalone/backups/<run>/database-reset` on Mac. These are separate from the backend's operational backup directory. The protected backend `.lightem-reset.json` receipt tracks recovery. Do not move these files while setup is unfinished. If resetting or rollback is interrupted, use the same installer build to recover; services remain stopped until recovery is resolved. A retry after the reset committed completes the remaining app/service setup without clearing newly entered data again. After setup is fully completed, a later explicit Start fresh selection can create another backup and reset.

## Developer access

Fresh standalone setup and a confirmed Start fresh reset create a dedicated `developer` login with a generated password. It is stored in the primary database's existing `tbl_pos_developer_account` singleton, outside ordinary User Accounts. It therefore does not appear in the User Accounts list. Sign in through the normal POS login screen using the developer username and password to access developer-only features, including User Roles.

The developer password is recorded only in the protected `initial-access-<run>.txt` file: `C:\ProgramData\LightemStandalone\Installer\credentials` on Windows or `/Library/Application Support/LightemStandalone/secrets` on Mac. The Desktop login note contains the store administrator login and points to the protected file for developer access. Developer and administrator passwords are different. App/backend-only updates preserve the existing developer account or its absence; XAMPP imports retain the source account.

Developer accounts have one **Settings → Business Setup** tab with input forms for categories, corporations, business units, sales types, and pricing mappings. Add creates a new record; Edit explicitly updates a selected record while retaining its codes and local ID. An existing code shows **Duplicate entry**. Other records and `reports_database` stay unchanged. See [fields and usage](../database/BUSINESS_SETUP.md). No CSV upload, schema migration, or database reset is needed.

## Browser database access

On macOS and new Windows standalone installations, open **http://localhost:8080/lightem-db/** on the store computer. Windows installations that retain port 80 use **http://localhost/lightem-db/**. Windows updates keep the recorded server port, and older standalone `/phpmyadmin/` links redirect to `/lightem-db/` on that same port. Older Mac `/admin/` links redirect to `/lightem-db/`, preserving the remaining path and query.

The `/lightem-db/` path keeps standalone browser login cookies separate from XAMPP's `/phpmyadmin/`. On macOS, XAMPP can use port 80 while standalone uses 8080. Update tablet API settings to `http://<Mac-LAN-IP>:8080/api` after upgrading an earlier port-80 standalone installation. The old Mac standalone `/phpmyadmin/` route is no longer served.

phpMyAdmin is included in the standalone installer and works offline without XAMPP or DBeaver. Sign in with the generated database username and password, not the POS login. The server is fixed to `127.0.0.1:3307`; your chosen primary database and `reports_database` are available according to the account's database privileges. The protected initial-access file records the chosen database name. Import, export and SQL actions use those same privileges.

Database credentials are in the protected `initial-access-*.txt` file: on macOS under `/Library/Application Support/LightemStandalone/secrets`, and on Windows under `C:\ProgramData\LightemStandalone\Installer\credentials`. Use administrator access to read that file. Updates keep the existing credentials. Do not use an empty root password.

The browser manager accepts only loopback connections with a localhost/loopback Host header. Other POS devices continue using the LAN API; they cannot open this database manager. Cookie authentication requires a password; no database login is stored in the phpMyAdmin configuration. Its per-device cookie key and temporary files are private. Setup does not create phpMyAdmin storage tables or upgrade either database.

The official phpMyAdmin distribution is separately pinned and verified; see [browser-manager packaging](phpmyadmin/README.md). A browser-manager update does not change the server-runtime hash or database engine.

## Updates

Standalone metadata uses `runtimeKind: standalone` and `latest-standalone.json`. The app checks online using the same update menu/timer as the XAMPP edition, but rejects releases from the other edition. Offline updates use the same full installer from the ZIP. The app-only choice retains existing databases and settings; Start fresh requires separate confirmation and verified backups of both databases. A different server-runtime hash requires a separately tested engine migration and is deliberately rejected.

Full releases normally use the same version/build ID for both platforms. A
standalone platform-only fix may retain the other platform's earlier build at
the same semantic version. Keep every platform's release URL, build ID and
checksum accurate when publishing the combined feed; retain the existing Mac
asset at its original URL if its package is unchanged. `installer:release`
prints the standalone GitHub release tag. Rebuild both native setup wrappers
and the combined ZIP so either platform-selection screen exports the current
Windows and Mac packages. Scripts do not publish releases or install into the
development machine.

Both edition feeds currently use GitHub's `releases/latest/download` address. When making a release the latest stable release, attach **both** `latest.json` and `latest-standalone.json`, retaining the unchanged edition's last valid feed. Each feed points to its own versioned installer URLs. This keeps both channels reachable when only one edition changes. Keep the release a draft until all assets are uploaded and clean-device and existing-store installation tests pass.

## Diagnostics and validation

Windows logs: `C:\ProgramData\LightemStandalone\Installer\logs`. Mac log: `/var/log/lightem-standalone-setup.log`; macOS Installer also shows the failed step. The bundled README is instructions, not an installation log.

After Windows administrator approval, a preparation window stays visible while setup extracts its embedded files and checks the installation destination. The wizard asks for the primary database name on a fresh install; database checks and the existing-app backup follow before app replacement. Existing stores first see the update-mode choice. App-only updates retain their database names; Start fresh then asks for the primary name before showing the final reset confirmation. Interrupted initial installations resume their original setup; pending resets resume only with the original installer build. Silent fresh setup must provide `/DATABASENAME=YourDatabaseName`. Offline setup does not download another update. Close any older setup attempt and its Notepad report before retrying with this build.

Windows setup opens a diagnostic report in Administrator Notepad after an installation failure, then exits without waiting for Notepad. The report stays in a new administrator-only `LightemSetupReport-{GUID}` folder under Common Files; keeping it open no longer blocks another setup attempt. Use **File > Save As** to keep a copy in Documents or on USB. The report includes the exact full log path when logging started; the log folder is hidden under ProgramData and requires administrator access. An interrupted first installation may leave a Windows service even if no desktop app is installed. Setup can complete its service account configuration only when the stopped service, protected installation marker, configuration paths and original runtime inventory prove it belongs to that unfinished setup. Unrelated services and completed installations with changed service accounts are preserved for review.

```sh
npm run installer:test
node --test installer/runtime/*.test.cjs
bash -n installer/mac-standalone/postinstall
# Windows-compatible PowerShell fixture suite; does not install services:
pwsh -NoProfile -File installer/tests/windows-standalone.test.ps1
pwsh -NoProfile -File installer/tests/windows-standalone-recovery.test.ps1
pwsh -NoProfile -File installer/tests/windows-coexistence.test.ps1
pwsh -NoProfile -File installer/tests/windows-desktop-transition.test.ps1
pwsh -NoProfile -File installer/tests/windows-update-mode.test.ps1
# Disposable MariaDB reset/backup/recovery fixture; XAMPP access is denied:
python3 installer/runtime/smoke-reset.py
# Optional isolated Mac-host smoke for Windows browser routing (no live database access):
python3 installer/tests/phpmyadmin-smoke.py --windows-routes
```

The runtime tests include fresh MariaDB initialization, authenticated PHP/DB access, and Apache/PHP under a sandbox that denies access to XAMPP. Disposable database tests cover migration, preservation, failure rollback and resume verification. These checks supplement actual Windows and Mac installation/upgrade/reboot testing; they do not replace it. Packages are unsigned unless signing credentials are configured.
