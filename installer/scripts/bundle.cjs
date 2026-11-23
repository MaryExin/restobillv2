#!/usr/bin/env node
// One download carries both native setup apps with the same selection screen.
const fs=require('node:fs');
const path=require('node:path');
const crypto=require('node:crypto');
const JSZip=require('jszip');
const {pipeline}=require('node:stream/promises');
async function bundle(standalone=false) {
  const root=path.resolve(__dirname,'../../release',...(standalone?['standalone']:[]),'setup-app');
  const windows=JSON.parse(fs.readFileSync(path.join(root,'win32-x64/launcher-entry.json'),'utf8'));
  const mac=JSON.parse(fs.readFileSync(path.join(root,'darwin-universal/launcher-entry.json'),'utf8'));
  if(windows.version!==mac.version || windows.buildId!==mac.buildId) throw new Error('Both platforms must use the same release.');
  if([windows,mac].some(release=>(release.runtimeKind==='standalone')!==standalone))throw new Error('Do not mix standalone and XAMPP setup apps.');
  const entries=[];
  for(const release of [windows,mac]){
    const file=path.basename(release.file);
    const absolute=path.join(root,`${release.platform}-${release.arch}`,file);
    const digest=crypto.createHash('sha256');
    for await(const chunk of fs.createReadStream(absolute))digest.update(chunk);
    const actual=digest.digest('hex');
    if(actual!==release.sha256 || fs.statSync(absolute).size!==release.size) throw new Error(`Installer integrity check failed: ${file}`);
    entries.push({release,file,absolute,folder:release.platform==='win32'?'Windows':'Mac'});
  }
  const file=path.join(root,`${standalone?'Lightem-Standalone-Setup':'Lightem-Setup'}-${windows.version}-${windows.buildId}-Windows-and-Mac.zip`);
  const archive=new JSZip();
  for(const entry of entries) archive.file(`Lightem Setup/${entry.folder}/${entry.file}`,fs.createReadStream(entry.absolute));
  archive.file('Lightem Setup/READ ME FIRST.txt',`LIGHTEM SETUP — ${windows.version} (build ${windows.buildId})\n\nWindows: open the Windows folder and run ${path.basename(windows.file)}.\nMac: open the Mac folder, extract ${path.basename(mac.file)}, and open Lightem Setup.app.\n\nBoth apps show the same Windows/Mac selection screen.\nChoose this computer's system to install or update everything.\nChoose the other system to save its installer for another computer.\nThe Check for updates button looks for releases online.\n\nBoth full installers are embedded for offline installation.\nDatabase names after setup: db_cnc_pos and reports_database.\nExisting sales and settings are preserved. Close the POS before installing.\nApple Silicon requires Rosetta; its first installation needs internet.\n\nNew installations create an empty store and an initial administrator login.\nConfigure your business, products, receipts and printers before trading.\n\nIF INSTALLATION FAILS\nThis text file contains instructions, not the installation log.\nWindows: keep the error shown in the dialog. The latest setup log is under C:\\ProgramData\\Lightem\\Installer\\logs.\nMac: in the macOS Installer, choose Window > Installer Log (Command+L), select Show All Logs, and save the log. The detailed Lightem log is /var/log/lightem-setup.log.\n`);
  if(standalone){
    archive.file('Lightem Setup/READ ME FIRST.txt',`LIGHTEM STANDALONE SETUP — ${windows.version} (setup bundle ${windows.buildId})

Windows: open Windows/${windows.file}.
Mac: extract Mac/${mac.file}, then open Lightem Setup.app.

Both native apps show the same Windows/Mac selection screen.
Each app includes both full offline installers.
Choose this computer's system to install or update locally.
Choose the other system to save its installer for another computer.
The selected platform's actual version and build appear in the setup screen.
The Check for updates button checks this computer online.

This build includes Lightem's own PHP, Apache and MariaDB services.
XAMPP is not installed or required.
Install on the main store computer. Other devices connect to its API over the local network; the database port stays private.

Fresh setup asks for the primary database name; there is no default. The report database is always reports_database.
Use letters, numbers and underscores, starting with a letter (maximum 64 characters). App-only updates retain the current names. Start fresh asks for the primary name again; reuse it or enter a new unused name.
Database browser on the store computer only:
New Windows standalone: http://localhost:8080/lightem-db/
Older Windows standalone installations that retain port 80: http://localhost/lightem-db/
Mac standalone: http://localhost:8080/lightem-db/
Existing Windows standalone updates keep their current server port. Older Windows standalone /phpmyadmin/ bookmarks redirect to /lightem-db/ on that same port.
Mac standalone moves earlier port-80 installations to port 8080. Older Mac /admin/ bookmarks redirect to /lightem-db/ on port 8080. XAMPP keeps port 80 and /phpmyadmin/.
Tablets use http://<computer-LAN-IP>:8080/api for Mac and new Windows standalone installs. Update existing Mac tablet connection settings to include :8080.
Sign in with the database username/password from the protected initial-access file.
Windows credentials: C:\\ProgramData\\LightemStandalone\\Installer\\credentials
Mac credentials: /Library/Application Support/LightemStandalone/secrets
Use administrator access to read those files. The POS login is separate.

Windows installs a separate Lightem Pos Standalone app with its own settings.
Windows and Mac: Copy data from XAMPP is optional and unchecked by default above the OS choices.
Unchecked: install without checking or starting XAMPP. New installations create an empty standalone store.
Checked: copy the recognized local POS and report databases from XAMPP into your chosen primary database and reports_database. Keep XAMPP MySQL running and pause sales until the copy finishes.
Existing standalone updates do not import XAMPP again. Choose how to update in the system installer. Interrupted imports require selecting the checkbox again to resume.
To import on another computer, open that platform's setup app from this combined ZIP there. Saving the other OS exports its default installer.
Setup uses its own PHP even when XAMPP GD is disabled.
The copied store is separate; future sales are not synchronized between the two servers.
XAMPP can stay running on port 80, including its original database browser and apps.
Its PHP configuration (including disabled GD) and databases are not changed.
Close connected standalone POS apps before updating standalone.
Windows: after administrator approval, wait for the preparation window to extract the installer. Enter the primary database name when the wizard asks. Setup then checks the store and saves the existing app before installation; the offline package needs no update download.
Before retrying an older failed installer, close its setup and Notepad error report.
Mac: close POS on every connected device before installing or updating.
EXISTING INSTALLATION OPTIONS
Update app and backend only (default): replace software files while keeping database tables, records, accounts and credentials unchanged. An incompatible database stops setup before app replacement; this option does not run database upgrades or create a missing developer account.
Start fresh: after a separate confirmation, back up BOTH the primary POS database and reports_database, verify the backup by restoring it into temporary databases, then recreate both with the reviewed structure and empty store defaults. Enter the primary name before confirming: reuse the current name or choose a new unused one. The report database stays reports_database. Existing target databases are never overwritten. New POS administrator and developer logins are generated; database connection credentials are retained.
Keep sales stopped throughout installation. Reset backups are administrator-only under LightemStandalone/Installer/backups on Windows and LightemStandalone/backups on Mac, in the installation run's database-reset folder. Keep the backup and recovery record together. If setup is interrupted, rerun the same installer to finish recovery; already committed databases will not be cleared a second time.
Older stores may omit the two legacy optional custom-discount mapping and archive-log tables; app-only updates leave those tables absent. Custom discount setup stays unavailable when its mapping table is absent; built-in discounts retain their existing behavior.
Fresh installations use the reviewed Grumpy database structure and create an empty store, five available dining tables, an administrator login and a separate developer login. Configure products and prices before taking orders.
DEVELOPER ACCESS: sign in at the normal POS login with username developer and its generated password from the protected initial-access file listed above. It is separate from admin and does not appear in User Accounts. The Desktop login note contains only the store administrator login. App-only updates preserve existing developer credentials or their absence.
BUSINESS SETUP: sign in as developer, then open Settings > Business Setup. One tab contains input forms for business categories, corporations, business units, sales types, and pricing by sales type. Use Add to create a record, or select Edit on an existing record to change its details. An existing business code shows Duplicate entry; creating a record never overwrites another. Existing record IDs and business codes stay fixed during editing. This feature uses the configured primary POS database; reports_database stays unchanged. No CSV upload or database reset is needed.
Generic builds start with blank tenant, printer, business and terminal settings. Store-specific builds include the defaults selected when building.
Editable files are beside app.asar in the installed app's resources folder (Contents/Resources on Mac).
Setup fills missing or blank settings while retaining existing customized values. Review the bundled receipt and printer defaults for this device.
After signing in, select the store and configure QR ordering. Keep the POS app open on the store computer; phones on the same local network use its QR menu on port 8787. Occupied tables are hidden from new guests. Accepted additional orders join the same unpaid transaction; orders after payment create a new transaction.
Windows: allow Lightem Pos Standalone on the restaurant's Private network when the firewall asks. If the prompt was denied or suppressed, an administrator must allow inbound TCP 8787 for the app from the local subnet. The backend's port 8080 firewall rule does not cover QR ordering. Mac: allow incoming connections to Lightem Pos if asked. Phone and POS must share the local network without client isolation.
Apple Silicon needs Rosetta; its first installation needs internet.

IF INSTALLATION FAILS
Windows opens a diagnostic report in Notepad and exits without waiting for you to close the report. Use File > Save As to keep it.
Windows full logs (administrator access): C:\\ProgramData\\LightemStandalone\\Installer\\logs
Mac detailed log: /var/log/lightem-standalone-setup.log
Mac Installer: Window > Installer Log (Command+L), then Show All Logs.
`);
  }
  await pipeline(archive.generateNodeStream({streamFiles:true,compression:'STORE'}),fs.createWriteStream(file));
  console.log(`Combined download ready: ${file}`);
}
if(require.main===module)bundle().catch(error=>{console.error(error.message);process.exitCode=1;});
module.exports={bundle};
