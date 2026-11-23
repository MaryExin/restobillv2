'use strict';
const test=require('node:test'),assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path'),os=require('node:os');
const {spawnSync}=require('node:child_process');
const root=path.resolve(__dirname,'../..');
const nsis=fs.readFileSync(path.join(root,'installer/windows/installer-standalone.nsh'),'utf8');
const powershell=fs.readFileSync(path.join(root,'installer/windows/install-standalone.ps1'),'utf8');
function block(start,end){const from=nsis.indexOf(start);assert(from>=0,start);return nsis.slice(from,nsis.indexOf(end,from+start.length));}
test('fresh native page starts blank, validates before PowerShell, and precedes database preflight',()=>{
 const page=block('Function LightemDatabasePageCreate','FunctionEnd');
 assert.match(page,/\$\{ElseIf\} \$LightemDatabaseChoice == "required"[\s\S]*\$\{Else\}\s+Abort/);
 assert.match(page,/NSD_CreateText[^\n]+"\$LightemDatabaseName"/);
 assert.match(block('Function LightemSelectDatabaseName','FunctionEnd'),/StrCpy \$LightemDatabaseName ""/);
 const leave=block('Function LightemDatabasePageLeave','FunctionEnd');
 assert(leave.indexOf('Call LightemValidateDatabaseName')<leave.indexOf('Call LightemRunPreflight'));
 assert.match(leave,/\$LightemDatabaseValid != "1"[\s\S]*Abort/);
 assert.match(leave,/StrCpy \$LightemDatabaseArgs '-DatabaseName "\$LightemDatabaseName"'/);
 assert.doesNotMatch(nsis,/db_cnc_pos/);
});
test('silent setup requires a validated explicit name and every mutation receives the same safe argument',()=>{
 const init=block('!macro customInit','!macroend');
 assert.match(init,/\$\{OrIf\} \$\{Silent\}[\s\S]*Call LightemValidateDatabaseName[\s\S]*SetErrorLevel 1[\s\S]*Quit/);
 const selection=block('Function LightemSelectDatabaseName','FunctionEnd');
 assert(selection.indexOf('Call LightemValidateDatabaseName')<selection.indexOf('nsExec::ExecToStack'));
 for(const start of ['Function LightemRunPreflight','!macro customInstall'])assert.match(block(start,start.startsWith('Function')?'FunctionEnd':'!macroend'),/nsExec::ExecToStack[^\n]+\$LightemDatabaseArgs'/);
 const validator=block('Function LightemValidateDatabaseName','FunctionEnd');
 for(const name of ['mysql','information_schema','performance_schema','sys','reports_database'])assert(validator.includes(`== "${name}"`));
});
test('selection is before services and persists for retries; PHP gets no empty database option',()=>{
 const at=powershell.indexOf("$databaseSelection = if ($UpdateMode -eq 'reset')");
 assert(at>0&&at<powershell.indexOf('    $allowPendingRegistration = $false'));
 assert.match(powershell,/\$databaseNameArguments = @\(if \(\$selectedDatabaseName -ne '' -and -not \$updateSelection.Resume\)/);
 assert.equal((powershell.match(/\+ \$databaseNameArguments\)/g)||[]).length,3);
 assert.match(powershell,/if \(\$selectedDatabaseName -ne ''\) \{ \$state.primaryDatabase = \$selectedDatabaseName \}/);
 const pin=powershell.indexOf('            Save-InterruptedPrimaryDatabaseName $runtimeState $databaseSelection $runtimeStatePath');
 assert(pin>0&&pin<powershell.indexOf('        $runtimeServicesChanged = $true')&&pin<powershell.indexOf('        Backup-StandaloneBackend'), 'an old pending choice is pinned before services and the rollback backup');
 assert.match(powershell,/if \(\$managed -and \$runtimeState.status -eq 'initializing' -and \$databaseSelection.RequiresName\)/);
 const choice=powershell.slice(powershell.indexOf('if ($DatabaseChoiceOnly)'),powershell.indexOf('\ntry {\n    Assert-StandaloneDesktopDestination'));
 assert.doesNotMatch(choice,/New-Item|Start-Service|Invoke-LightemPhp|Copy-Item|Save-RuntimeState/);
});
test('early callback reads runtime registry keys initialized only after builder defines them',()=>{
 const callback=block('Function LightemRunPreflight','FunctionEnd');
 assert.doesNotMatch(callback,/\$\{(?:INSTALL|UNINSTALL)_REGISTRY_KEY\}/);
 assert.match(callback,/-InstallerRegistryKey "\$LightemInstallerRegistryKey" -UninstallRegistryKey "\$LightemUninstallRegistryKey"/);
 const init=block('!macro customInit','!macroend');
 for(const [variable,define] of [['LightemInstallerRegistryKey','INSTALL_REGISTRY_KEY'],['LightemUninstallRegistryKey','UNINSTALL_REGISTRY_KEY']]){
  const assignment=init.indexOf('StrCpy $'+variable+' "${'+define+'}"');
  assert(assignment>=0&&assignment<init.indexOf('Call LightemRunPreflight'));
 }
});
const pwsh=[process.env.LIGHTEM_TEST_PWSH,'pwsh','/usr/local/bin/pwsh','/opt/homebrew/bin/pwsh'].filter(Boolean).find(file=>spawnSync(file,['-NoProfile','-Command','exit 0']).status===0);
test('PowerShell validates names and preserves existing/resumed selections without services',{skip:!pwsh&&'PowerShell is not installed'},()=>{
 const run=spawnSync(pwsh,['-NoProfile','-File',path.join(__dirname,'windows-database-name.test.ps1')],{encoding:'utf8'});
 assert.equal(run.status,0,run.stdout+run.stderr);assert.match(run.stdout,/Completed \d+ database-name selection checks/);
});
const nsisRoot=process.env.ELECTRON_BUILDER_NSIS_DIR||path.join(os.homedir(),'Library/Caches/electron-builder/nsis/nsis-3.0.4.1-nsis-3.0.4.1');
const compiler=path.join(nsisRoot,process.platform==='darwin'?'mac/makensis':process.platform==='win32'?'makensis.exe':'linux/makensis');
for(const uninstall of [false,true]) test(`native ${uninstall?'BUILD_UNINSTALLER':'installer'} pass compiles warning-free with the custom header before MUI2 and registry definitions`,{skip:!fs.existsSync(compiler)&&'NSIS compiler is unavailable'},t=>{
 const fixture=fs.mkdtempSync(path.join(fs.realpathSync(os.tmpdir()),'lightem-nsis-dbname-'));t.after(()=>fs.rmSync(fixture,{recursive:true,force:true}));
 const payload=path.join(fixture,'payload');for(const name of ['manifest.json','runtime-manifest.json','verify.php','database/schema-manifest.json','database/primary.sql','runtime/fixture.txt']){const file=path.join(payload,name);fs.mkdirSync(path.dirname(file),{recursive:true});fs.writeFileSync(file,'fixture');}
 // Match electron-builder's shared header order. Loading MUI2 before the
 // custom include would hide missing macro imports inside callback functions.
 // Registry keys are defined by multiUser.nsh only after this custom header.
 // Defining them early here would hide unresolved-constant warning 6000.
 const header=`Unicode true\n${uninstall?'!define BUILD_UNINSTALLER\n':''}!define PROJECT_DIR "${root}"\n!define LIGHTEM_SETUP_PAYLOAD_DIR "${payload}"\n!define VERSION "0.0.1"\n!include "${root}/installer/windows/installer-standalone.nsh"\n!include "MUI2.nsh"\n!define INSTALL_REGISTRY_KEY "Software\\LightemFixture"\n!define UNINSTALL_REGISTRY_KEY "Software\\LightemFixtureUninstall"\nName "Synthetic syntax test only"\nOutFile "${fixture}/test.exe"\nRequestExecutionLevel ${uninstall?'user':'admin'}\n`;
 const body=uninstall?`SilentInstall silent\n!insertmacro MUI_UNPAGE_CONFIRM\n!insertmacro MUI_UNPAGE_INSTFILES\n!insertmacro MUI_LANGUAGE "English"\nFunction .onInit\nWriteUninstaller "${fixture}/uninstaller.exe"\nQuit\nFunctionEnd\nSection\nSectionEnd\nSection "Uninstall"\nDetailPrint "Synthetic fixture only"\nSectionEnd\n`:`!insertmacro customWelcomePage\n!insertmacro customPageAfterChangeDir\n!insertmacro MUI_PAGE_INSTFILES\n!insertmacro MUI_LANGUAGE "English"\nFunction .onInit\n!insertmacro customInit\nFunctionEnd\nSection\n!insertmacro customInstall\nSectionEnd\n`;
 const script=path.join(fixture,'test.nsi');fs.writeFileSync(script,header+body);
 const run=spawnSync(compiler,['-WX','-V2',script],{env:{...process.env,NSISDIR:nsisRoot},encoding:'utf8'});assert.equal(run.status,0,run.stdout+run.stderr);assert(fs.statSync(path.join(fixture,'test.exe')).size>0);
 if(!uninstall){
  // Reintroduce the actual failed-build line in a disposable header to prove
  // this fixture catches its warning instead of masking the include order.
  const regressed=nsis.replace('-InstallerRegistryKey "$LightemInstallerRegistryKey" -UninstallRegistryKey "$LightemUninstallRegistryKey"','-InstallerRegistryKey "${INSTALL_REGISTRY_KEY}" -UninstallRegistryKey "${UNINSTALL_REGISTRY_KEY}"');
  assert.notEqual(regressed,nsis);
  const regressionHeader=path.join(fixture,'regressed.nsh');fs.writeFileSync(regressionHeader,regressed);
  const regressionScript=path.join(fixture,'regression.nsi');fs.writeFileSync(regressionScript,(header+body).replace(`${root}/installer/windows/installer-standalone.nsh`,regressionHeader));
  const rejected=spawnSync(compiler,['-WX','-V2',regressionScript],{env:{...process.env,NSISDIR:nsisRoot},encoding:'utf8'});
  assert.notEqual(rejected.status,0,'the previously shipped include-order bug must fail this fixture');
  assert.match(rejected.stdout+rejected.stderr,/warning 6000: unknown variable\/constant "\{INSTALL_REGISTRY_KEY\}"/);
 }
});
