'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const source = fs.readFileSync(path.resolve(__dirname, '../mac-standalone/postinstall'), 'utf8');
const block = source.split('# BEGIN STANDALONE DATABASE CHOICE\n')[1].split('# END STANDALONE DATABASE CHOICE')[0];
const quote = value => `'${String(value).replaceAll("'", "'\\''")}'`;

function run(t, {mode='fresh', phase='none', pinned='', answers=['grumpy_store'], consoleUser='storeowner', proof=false, cancel=false, updateMode='app-only', resume='no', confirmCancel=false, command='select_primary_database; printf "SELECTED:%s" "$DATABASE_NAME"'} = {}) {
  const directory = fs.mkdtempSync(path.join(fs.realpathSync(os.tmpdir()), 'lightem-db-choice-'));
  t.after(() => fs.rmSync(directory, {recursive:true,force:true}));
  if (proof) fs.writeFileSync(path.join(directory,'.lightem-migration.json'), '{}');
  fs.writeFileSync(path.join(directory,'answers'), answers.join('\n')+'\n');
  const code = `set -Eeu -o pipefail
die(){ printf '%s' "$1" >&2; exit 42; }
fixture_stat(){ printf '%s' "$FIXTURE_USER"; }
fixture_id(){ printf '501'; }
run_php(){ printf '%s' "$FIXTURE_PINNED"; }
${block.replaceAll('/usr/bin/stat','fixture_stat').replaceAll('/usr/bin/id','fixture_id')}
prompt_database_name(){
  printf 'prompt\\n' >> "$WEBROOT/calls"
  [ "$FIXTURE_CANCEL" = 0 ] || return 1
  number=1
  [ ! -f "$WEBROOT/cursor" ] || number=$(cat "$WEBROOT/cursor")
  sed -n "$number"p "$WEBROOT/answers"
  printf '%s' "$((number+1))" > "$WEBROOT/cursor"
}
prompt_reset_confirmation(){ printf '%s|%s' "$3" "$4" > "$WEBROOT/confirmation"; [ "$FIXTURE_CONFIRM_CANCEL" = 0 ]; }
${command}
`;
  const result=spawnSync('/bin/bash',['-c',code],{encoding:'utf8',timeout:5000,env:{...process.env,STATE:directory,PAYLOAD:directory,WEBROOT:directory,MODE:mode,PHASE:phase,UPDATE_MODE:updateMode,RESET_RESUME_ONLY:resume,FIXTURE_PINNED:pinned,FIXTURE_USER:consoleUser,FIXTURE_CANCEL:cancel?'1':'0',FIXTURE_CONFIRM_CANCEL:confirmCancel?'1':'0'}});
  assert.ifError(result.error);
  return {...result, confirmation:fs.existsSync(path.join(directory,'confirmation'))?fs.readFileSync(path.join(directory,'confirmation'),'utf8'):null, calls:fs.existsSync(path.join(directory,'calls'))?fs.readFileSync(path.join(directory,'calls'),'utf8').trim().split('\n').length:0};
}

test('fresh Mac setup asks for the chosen primary name with no default', t => {
  const result=run(t);
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:grumpy_store');
  assert.equal(result.calls,1);
  assert.match(block,/default answer ""/);
  assert.match(block,/report database remains reports_database/);
  assert.doesNotMatch(block,/db_cnc_pos/);
});
test('invalid or blank names are retried before accepting the custom value', t => {
  const result=run(t,{answers:['','reports_database','mysql','invalid-name','Store_02']});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:Store_02');
  assert.equal(result.calls,5);
});
for(const name of ['', 'reports_database', 'REPORTS_DATABASE', 'mysql', 'SYS', 'performance_schema', 'information_schema', '1store', '_store', 'my store', 'foo-bar', 'x;touch /tmp/nope', '$(touch /tmp/nope)', 'café', 'a'.repeat(65)]) {
  test(`database validation rejects ${JSON.stringify(name)}`, t => {
    const result=run(t,{command:`if valid_database_name ${quote(name)}; then exit 99; fi`});
    assert.equal(result.status,0,result.stderr);
    assert.equal(result.calls,0);
  });
}
for(const name of ['grumpyjoe_pos','Restaurant_2026','a'.repeat(64)]) {
  test(`database validation accepts ${name.length===64?'64 characters':name}`, t => {
    const result=run(t,{command:`valid_database_name ${quote(name)}`});
    assert.equal(result.status,0,result.stderr);
  });
}
test('updates keep the saved database and do not prompt', t => {
  const result=run(t,{mode:'update',consoleUser:'root'});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:');
  assert.equal(result.calls,0);
});
test('Start fresh asks for a primary name then confirms the exact old and new names',t=>{
  const result=run(t,{mode:'update',phase:'ready',updateMode:'reset',pinned:'OldStore',answers:['NewStore']});
  assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'SELECTED:NewStore');assert.equal(result.calls,1);assert.equal(result.confirmation,'OldStore|NewStore');
});
test('Start fresh can explicitly reuse the existing primary name',t=>{
  const result=run(t,{mode:'update',phase:'ready',updateMode:'reset',pinned:'OldStore',answers:['OldStore']});
  assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'SELECTED:OldStore');assert.equal(result.confirmation,'OldStore|OldStore');
});
test('cancelled reset confirmation does not accept the entered name',t=>{
  const result=run(t,{mode:'update',phase:'ready',updateMode:'reset',pinned:'OldStore',confirmCancel:true});
  assert.equal(result.status,42);assert.match(result.stderr,/confirmation was cancelled/);assert.equal(result.stdout,'');
});
test('resuming a reset uses its pinned mapping without a new name or reset confirmation',t=>{
  const result=run(t,{mode:'update',phase:'ready',updateMode:'reset',resume:'yes',consoleUser:'root'});
  assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'SELECTED:');assert.equal(result.calls,0);assert.equal(result.confirmation,null);
});
test('interrupted import uses its verified mapping without asking for a new name', t => {
  const result=run(t,{mode:'migrate',proof:true,consoleUser:'root'});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:');
  assert.equal(result.calls,0);
});
test('new XAMPP copy asks for the destination primary name', t => {
  const result=run(t,{mode:'migrate',answers:['MyNewStore']});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:MyNewStore');
  assert.equal(result.calls,1);
});
test('interrupted fresh setup keeps its protected database choice without another prompt', t => {
  const result=run(t,{phase:'pending-fresh',pinned:'SavedStore',consoleUser:'root'});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:SavedStore');
  assert.equal(result.calls,0);
});
test('invalid saved database selection stops before prompting or creating anything', t => {
  const result=run(t,{phase:'pending-fresh',pinned:'mysql'});
  assert.equal(result.status,42);
  assert.match(result.stderr,/saved primary database name is invalid/);
  assert.equal(result.calls,0);
});
test('older interrupted setup with no saved selection still asks for a name', t => {
  const result=run(t,{phase:'pending-fresh',answers:['ChosenStore']});
  assert.equal(result.status,0,result.stderr);
  assert.equal(result.stdout,'SELECTED:ChosenStore');
  assert.equal(result.calls,1);
});
test('cancelled selection stops setup', t => {
  const result=run(t,{cancel:true});
  assert.equal(result.status,42);
  assert.match(result.stderr,/selection was cancelled/);
});
for(const consoleUser of ['root','loginwindow','_mbsetupuser']) test(`fresh setup cannot silently choose a name without a signed-in user: ${consoleUser}`, t => {
  const result=run(t,{consoleUser});
  assert.equal(result.status,42);
  assert.equal(result.calls,0);
});
test('database choice precedes service and data changes and reaches both PHP paths', () => {
  const choice=source.indexOf('\nselect_primary_database\n');
  assert.ok(choice>source.indexOf('\nclassify_installation\n'));
  assert.ok(choice<source.indexOf('\nCHANGED=1\n'));
  assert.ok(choice<source.indexOf('\nstop_private_http\n'));
  for(const script of ['migrate.php','provision.php']) {
    const call=source.split('\n').find(line=>line.includes(`run_php "$PAYLOAD/${script}"`)&&line.includes('--credentials')&&!line.includes('--adopt-existing'));
    assert.match(call,/DATABASE_ARGUMENTS/);
  }
  const result=spawnSync('/bin/bash',['-eu','-c','args=(); set -- "${args[@]+${args[@]}}"; [ "$#" = 0 ]; args=(--database-name Store_01); set -- "${args[@]+${args[@]}}"; [ "$#" = 2 ] && [ "$1" = --database-name ] && [ "$2" = Store_01 ]'],{encoding:'utf8'});
  assert.equal(result.status,0,result.stderr);
});
for(const delimiter of ['APPLESCRIPT','RESET_APPLESCRIPT'])test(`native ${delimiter} dialog compiles without launching a dialog`, {skip:process.platform!=='darwin'}, t => {
  const directory=fs.mkdtempSync(path.join(fs.realpathSync(os.tmpdir()),'lightem-db-dialog-'));
  t.after(()=>fs.rmSync(directory,{recursive:true,force:true}));
  const script=block.split("<<'"+delimiter+"'\n")[1].split('\n'+delimiter)[0];
  const file=path.join(directory,'dialog.applescript');fs.writeFileSync(file,script);
  const result=spawnSync('/usr/bin/osacompile',['-o',path.join(directory,'dialog.scpt'),file],{encoding:'utf8'});
  assert.equal(result.status,0,result.stderr);
});
test('protected runtime state records the custom name and retains it across a retry', t => {
  const php=path.resolve(__dirname,'../cache/standalone-runtime/darwin/bin/php');
  if(process.platform!=='darwin'||!fs.existsSync(php)){t.skip('Bundled Mac PHP required');return;}
  const directory=fs.mkdtempSync(path.join(fs.realpathSync(os.tmpdir()),'lightem-name-state-'));
  t.after(()=>fs.rmSync(directory,{recursive:true,force:true}));
  fs.writeFileSync(path.join(directory,'manifest.json'),JSON.stringify({runtimeSha256:'fixture'}));
  const classification=source.split('# BEGIN STANDALONE CLASSIFICATION\n')[1].split('# END STANDALONE CLASSIFICATION')[0];
  const code=`set -Eeu -o pipefail\nrun_php(){ "$PHP_BINARY" -n "$@"; }\n${classification}\nrecord_phase initializing\nDATABASE_NAME=''\nrecord_phase ready`;
  const result=spawnSync('/bin/bash',['-c',code],{encoding:'utf8',env:{...process.env,PHP_BINARY:php,STATE:directory,PAYLOAD:directory,DATA:path.join(directory,'data'),WEBROOT:path.join(directory,'backend'),SOURCE_KIND:'fresh',HTTP_PORT:'8080',DATABASE_NAME:'Grumpy_Custom'}});
  assert.equal(result.status,0,result.stderr);
  const file=path.join(directory,'standalone-runtime.json');
  const state=JSON.parse(fs.readFileSync(file,'utf8'));
  assert.equal(state.databaseName,'Grumpy_Custom');
  assert.equal(state.reportDatabaseName,'reports_database');
  assert.equal(state.status,'ready');
  assert.equal(fs.statSync(file).mode&0o777,0o600);
});
