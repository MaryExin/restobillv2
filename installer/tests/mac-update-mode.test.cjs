'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const os=require('node:os');
const path=require('node:path');
const {spawnSync}=require('node:child_process');
const source=fs.readFileSync(path.resolve(__dirname,'../mac-standalone/postinstall'),'utf8');
const block=source.split('# BEGIN STANDALONE UPDATE CHOICE\n')[1].split('# END STANDALONE UPDATE CHOICE')[0];

function run({mode='update',phase='ready',receipt='none',matches='yes',pending='no',recovery='no',user='storeowner',choice='app-only',cancel=false,statusError=false,command='select_existing_update_mode; printf "MODE:%s RECOVERY:%s" "$UPDATE_MODE" "$RESET_STARTED_WITH_RECOVERY"'}={}) {
  const code=`set -Eeu -o pipefail
die(){ printf '%s' "$1" >&2; exit 42; }
fixture_stat(){ printf '%s' "$FIXTURE_USER"; }
fixture_id(){ printf '501'; }
${block.replaceAll('/usr/bin/stat','fixture_stat').replaceAll('/usr/bin/id','fixture_id')}
inspect_reset_status(){ [ "$STATUS_ERROR" = no ]; }
prompt_update_mode(){ printf 'PROMPT:%s\\n' "$3" >&2; [ "$CANCEL" = no ] || return 1; printf '%s' "$CHOICE"; }
${command}`;
  const result=spawnSync('/bin/bash',['-c',code],{encoding:'utf8',timeout:5000,env:{...process.env,MODE:mode,PHASE:phase,RESET_PHASE:receipt,RESET_MATCHES_BUILD:matches,RESET_PENDING:pending,RESET_REQUIRES_RECOVERY:recovery,RESET_STARTED_WITH_RECOVERY:'no',FIXTURE_USER:user,CHOICE:choice,CANCEL:cancel?'yes':'no',STATUS_ERROR:statusError?'yes':'no'}});
  assert.ifError(result.error);return result;
}
test('existing Mac update defaults to app and backend only',()=>{
  const result=run();assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'MODE:app-only RECOVERY:no');
  assert.match(block,/default button "Update app and backend only"/);
});
test('explicit Mac reset is selected with both-database backup confirmation',()=>{
  const result=run({choice:'reset'});assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'MODE:reset RECOVERY:no');
  assert.match(source,/Back up and reset BOTH store databases/);
  assert.match(source,/save and verify a full backup first/);
  assert.match(source,/buttons \{"Cancel", "Back up and reset both"\} default button "Cancel"/);
  assert.match(block,/Start fresh asks for the primary database name/);
});
for(const mode of ['fresh','migrate'])test(`${mode} does not offer an existing-store reset`,()=>{
  const result=run({mode,choice:'reset'});assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'MODE:app-only RECOVERY:no');assert.doesNotMatch(result.stderr,/PROMPT/);
});
test('unfinished initial setup cannot request a reset',()=>{
  const result=run({phase:'pending-fresh',choice:'reset'});assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'MODE:app-only RECOVERY:no');assert.doesNotMatch(result.stderr,/PROMPT/);
});
for(const user of ['root','loginwindow','_mbsetupuser'])test(`no signed-in user safely defaults to app-only: ${user}`,()=>{
  const result=run({user,choice:'reset'});assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'MODE:app-only RECOVERY:no');assert.doesNotMatch(result.stderr,/PROMPT/);
});
test('cancelled update stops before changes',()=>{
  const result=run({cancel:true});assert.equal(result.status,42);assert.match(result.stderr,/cancelled/);
});
test('unknown dialog choice fails closed',()=>{
  const result=run({choice:'unexpected'});assert.equal(result.status,42);assert.match(result.stderr,/invalid/);
});
test('unreadable receipt fails before any choice',()=>{
  const result=run({statusError:true});assert.equal(result.status,42);assert.match(result.stderr,/Cannot inspect/);assert.doesNotMatch(result.stderr,/PROMPT/);
});
test('pending same-build reset resumes with original recovery state',()=>{
  const result=run({receipt:'recovery-required',pending:'yes',recovery:'yes',choice:'reset'});assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,'MODE:reset RECOVERY:yes');assert.match(result.stderr,/PROMPT:yes/);
});
test('pending reset cannot switch to app-only',()=>{
  const result=run({receipt:'committed',pending:'yes'});assert.equal(result.status,42);assert.match(result.stderr,/must be resumed/);
});
test('pending reset rejects a different build before any prompt',()=>{
  const result=run({receipt:'resetting',pending:'yes',matches:'no'});assert.equal(result.status,42);assert.match(result.stderr,/same installer build/);assert.doesNotMatch(result.stderr,/PROMPT/);
});
test('pending reset requires signed-in user to confirm resume',()=>{
  const result=run({receipt:'committed',pending:'yes',user:'root'});assert.equal(result.status,42);assert.match(result.stderr,/Sign in/);
});
for(const [receipt,matches,started,retains] of [
  ['prepared','yes','no',false],['staged','yes','no',false],['resetting','yes','no',true],['recovery-required','yes','no',true],
  ['committed','yes','no',true],['completed','yes','no',true],['completed','no','no',false],['rolled-back','yes','no',false],['rolled-back','yes','yes',true],
])test(`failure recovery retains ${receipt} files when prior recovery=${started}: ${retains}`,()=>{
  const result=run({receipt,matches,command:`RESET_STARTED_WITH_RECOVERY=${started}; if retain_reset_files; then printf retained; else printf rollback; fi`});assert.equal(result.status,0,result.stderr);assert.equal(result.stdout,retains?'retained':'rollback');
});
test('mode selection precedes mutations and reset completion follows service and desktop checks',()=>{
  const choice=source.indexOf('\nselect_existing_update_mode\n');
  assert.ok(choice>source.indexOf('\nclassify_installation\n'));
  assert.ok(choice<source.indexOf('\nCHANGED=1\n'));
  assert.match(source,/--before-update --update-mode "\$UPDATE_MODE"/);
  assert.match(source,/--adopt-existing --update-mode app-only/);
  assert.match(source,/--update-mode reset --confirm-reset/);
  assert.match(source,/RESET_RESUME_ONLY="\$RESET_PENDING"/);
  assert.match(source,/RESET_ARGUMENTS=\(--resume-reset\)/);
  const resetCall=source.split('\n').find(line=>line.includes('RESET_RESULT=$(run_php'));
  assert.match(resetCall,/--backup-dir "\$BACKUP\/database-reset"/);
  assert.match(resetCall,/DATABASE_ARGUMENTS/);
  assert.doesNotMatch(resetCall,/\$STATE\/database-backups/);
  assert.ok(source.indexOf('"$PAYLOAD/reset-finish.php"')>source.indexOf('\nrecord_phase ready\n'));
  assert.match(source,/CREDENTIALS=\$\(run_php -r '[\s\S]*?credentialsFile/);
  assert.match(source,/if retain_reset_files; then retain_reset=1; fi/);
});
test('native update dialogs compile without opening UI',{skip:process.platform!=='darwin'},t=>{
  const directory=fs.mkdtempSync(path.join(fs.realpathSync(os.tmpdir()),'lightem-update-dialog-'));t.after(()=>fs.rmSync(directory,{recursive:true,force:true}));
  const script=block.split("<<'UPDATE_APPLESCRIPT'\n")[1].split('\nUPDATE_APPLESCRIPT')[0];
  const file=path.join(directory,'dialog.applescript');fs.writeFileSync(file,script);
  const result=spawnSync('/usr/bin/osacompile',['-o',path.join(directory,'dialog.scpt'),file],{encoding:'utf8'});assert.equal(result.status,0,result.stderr);
});
