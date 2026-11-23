#!/usr/bin/env python3
"""Reproduce/regress QR acceptance using packaged initial data on private ports.

Use --regression plus --overlay api/save_order.php --overlay src/QrOrderGateway.php
--overlay src/PosOrderAudit.php to compare a proposed fix with an older package.
Use --regression --package PATH --expected-build ID with no overlays to verify a
rebuilt installer. In that mode every packaged backend PHP file stays unchanged.
Without --regression this records the original failure without asserting success.
Only synthetic guest orders are submitted. No installed service is accessed.
"""
from pathlib import Path
import tempfile,subprocess,socket,time,shutil,os,json,urllib.request,urllib.error,urllib.parse,uuid,argparse,hashlib
args=argparse.ArgumentParser();args.add_argument('--overlay',action='append',default=[]);args.add_argument('--regression',action='store_true');args.add_argument('--package');args.add_argument('--expected-build');args.add_argument('--instrument-errors',action='store_true');args.add_argument('--report',default='/private/tmp/restobill-qr-initial-http-result.json');opts=args.parse_args()
repo=Path(__file__).resolve().parents[2];runtime=repo/'installer/cache/standalone-runtime/darwin'
package=Path(opts.package).resolve() if opts.package else repo/'installer/stage/standalone/darwin-universal/setup'
manifest=json.loads((package/'manifest.json').read_text())
assert opts.expected_build is None or manifest['buildId']==opts.expected_build,'Package belongs to a different build.'
assert manifest['runtimeKind']=='standalone' and manifest['initialData']['rowCount']==8081
assert hashlib.sha256((package/'database/initial-data.json').read_bytes()).hexdigest()==manifest['initialData']['sha256']
base=Path(tempfile.mkdtemp(prefix='restobill-qr-initial-',dir='/private/tmp'));os.chmod(base,0o700)
policy=['/usr/bin/sandbox-exec','-p','(version 1)(allow default)(deny file-read* (subpath "/Applications/XAMPP"))']
env={**os.environ,'PATH':'/usr/bin:/bin:/usr/sbin:/sbin','PHP_INI_SCAN_DIR':''};processes=[];checks=[]
def run(cmd,**kw):return subprocess.run(policy+[str(x)for x in cmd],env=env,check=True,**kw)
def port():
 with socket.socket()as s:s.bind(('127.0.0.1',0));return s.getsockname()[1]
def ready(proc,p):
 for _ in range(150):
  if proc.poll()is not None:raise RuntimeError('Fixture process exited')
  try:
   with socket.create_connection(('127.0.0.1',p),timeout=.2):return
  except OSError:time.sleep(.1)
 raise RuntimeError('Fixture did not listen')
def fixture(mode):
 result=run([runtime/'bin/php','-n','-d','zend.exception_ignore_args=1',Path(__file__).with_name('qr_initial_data_http_fixture.php'),'--fixture',base,'--port',dbport,'--mode',mode],stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=90)
 return json.loads(result.stdout)
def check(ok,label):
 if not ok:
  if(base/'diagnostic.json').exists():print(json.dumps({'sanitizedDiagnostic':json.loads((base/'diagnostic.json').read_text())}),flush=True)
  raise RuntimeError('Regression failed: '+label)
 checks.append({'check':label,'passed':True});print('PASS '+label,flush=True)
try:
 data=base/'data';data.mkdir(mode=0o700);temp=base/'tmp';temp.mkdir(mode=0o700)
 with(base/'init.log').open('wb')as log:run([runtime/'bin/mysql_install_db','--no-defaults',f'--basedir={runtime}',f'--datadir={data}',f'--tmpdir={temp}','--auth-root-authentication-method=normal','--skip-test-db'],stdout=log,stderr=subprocess.STDOUT,timeout=60)
 run([runtime/'bin/php','-n',package/'database-admin.php','--prepare-init-file',base/'init.sql','--credentials',base/'root.txt','--data-dir',data],stdout=subprocess.DEVNULL)
 dbport=port()
 with(base/'mysql.log').open('wb')as log:
  db=subprocess.Popen(policy+[str(x)for x in[runtime/'bin/mysqld','--no-defaults',f'--basedir={runtime}',f'--datadir={data}',f'--socket={base}/mysql.sock',f'--pid-file={base}/mysql.pid',f'--tmpdir={temp}','--bind-address=127.0.0.1',f'--port={dbport}','--skip-name-resolve','--event-scheduler=OFF',f'--init-file={base}/init.sql','--innodb-buffer-pool-size=32M']],env=env,stdout=log,stderr=subprocess.STDOUT);processes.append(db);ready(db,dbport)
  web=base/'http-backend';shutil.copytree(package/'backend',web)
  for sub in['uploads','item_pictures','api/images']:(web/sub).mkdir(mode=0o700,parents=True,exist_ok=True)
  payload=base/'payload';payload.mkdir(mode=0o700);shutil.copytree(package/'database',payload/'database')
  shutil.copyfile(package/'manifest.json',payload/'manifest.json')
  for file in package.glob('*.php'):shutil.copyfile(file,payload/file.name)
  for relative in opts.overlay:
   assert relative.startswith(('api/','src/'))and'..'not in relative and relative.endswith('.php')and not relative.endswith('config.php')
   shutil.copyfile(repo/'backend'/relative,web/relative)
  endpoint=web/'api/qr-ordering.php';content=endpoint.read_text()
  original="if ($code >= 500) error_log('QR ordering: ' . $error->getMessage());"
  diagnostic="""if ($code >= 500) {
    $diagnostic=['class'=>get_class($error),'code'=>(string)$error->getCode(),'file'=>basename($error->getFile()),'line'=>$error->getLine()];
    if($error instanceof PDOException){$diagnostic['sqlstate']=$error->errorInfo[0]??null;$diagnostic['driverCode']=$error->errorInfo[1]??null;}
    if(preg_match('/(?:Field|column) [\\\'`]([A-Za-z0-9_]+)[\\\'`]/i',$error->getMessage(),$match))$diagnostic['column']=$match[1];
    if(preg_match('/for column ((?:[\\\'`][A-Za-z0-9_]+[\\\'`]\\.)*[\\\'`][A-Za-z0-9_]+[\\\'`])/i',$error->getMessage(),$qualified)){
        preg_match_all('/[\\\'`]([A-Za-z0-9_]+)[\\\'`]/',$qualified[1],$identifiers);$diagnostic['column']=end($identifiers[1]);
    }
    if(preg_match('/Call to undefined function ([A-Za-z0-9_\\\\\\\\]+)\\(\\)/',$error->getMessage(),$match))$diagnostic['function']=$match[1];
    file_put_contents(dirname(__DIR__,2).'/diagnostic.json',json_encode($diagnostic));
    error_log('QR fixture diagnostic captured without field values.');
} """
  instrument_errors=bool(opts.instrument_errors or opts.overlay)
  if instrument_errors:
   assert original in content;endpoint.write_text(content.replace(original,diagnostic))
  packaged_php_matches=0
  if not opts.overlay and not instrument_errors:
   for original_php in(package/'backend').rglob('*.php'):
    assert original_php.read_bytes()==(web/original_php.relative_to(package/'backend')).read_bytes(),'Packaged PHP changed in the fixture.'
    packaged_php_matches+=1
  state=fixture('init');print(json.dumps({'stage':'initialized',**state}),flush=True)
  context=json.loads((base/'request-context.json').read_text());httpport=port()
  with(base/'http.log').open('wb')as httpLog:
   http=subprocess.Popen(policy+[str(runtime/'bin/php'),'-n','-d','zend.exception_ignore_args=1','-S',f'127.0.0.1:{httpport}','-t',str(web)],env=env,stdout=httpLog,stderr=subprocess.STDOUT);processes.append(http);ready(http,httpport)
   def request(action,extra=None,host=None):
    body={'action':action,'category_code':context['category_code'],'unit_code':context['unit_code'],**(extra or{})};get=action in['menu','status','pending'];headers={'Content-Type':'application/json'}
    if host:headers['X-QR-Host-Token']=host
    else:headers['Authorization']='Bearer '+context['token']
    url=f'http://127.0.0.1:{httpport}/api/qr-ordering.php'
    if get:url+='?'+urllib.parse.urlencode(body)
    req=urllib.request.Request(url,method='GET'if get else'POST',headers=headers,data=None if get else json.dumps(body).encode())
    try:
     with urllib.request.urlopen(req,timeout=30)as response:return response.status,json.loads(response.read())
    except urllib.error.HTTPError as error:return error.code,json.loads(error.read())
   code,result=request('setup');checks.append({'action':'setup','httpStatus':code,'success':result.get('success')});assert code==200
   host=result['data']['host_token'];code,result=request('menu',host=host);checks.append({'action':'menu','httpStatus':code,'success':result.get('success'),'products':len(result.get('data',{}).get('products',[]))});assert code==200
   menu=result['data'];product=next(x for x in menu['products']if float(x['selling_price'])>0)
   table=menu['tables'][0];table=table.get('table_name',table.get('name'))if isinstance(table,dict)else table
   submission={'request_id':str(uuid.uuid4()),'order_type':menu['order_type'],'table_number':table,'customer_head_count':1,'items':[{'product_id':product['product_id'],'quantity':1,'item_instruction':'Fixture kitchen note é'}]}
   code,result=request('submit',submission,host);checks.append({'action':'submit','httpStatus':code,'success':result.get('success')});assert code==200
   first=result['data'];decision={'order_id':first['order_id'],'terminal_number':context['terminal_number']}
   code,result=request('accept',decision);checks.append({'action':'accept','httpStatus':code,'success':result.get('success'),'message':result.get('message')})
   if opts.regression:
    check(code==200 and result.get('success')is True,'first accepted order becomes one unpaid POS transaction')
    first_result=result['data'];before=fixture('inspect');check(before['transactions']==1 and before['unpaidTransactions']==1 and before['details']==1,'first acceptance stores exactly one unpaid header and detail')
    code,again=request('accept',decision);after=fixture('inspect')
    check(code==200 and again['data']['transaction_id']==first_result['transaction_id'] and after['snapshot']==before['snapshot'],'retry acceptance preserves rows, document counters and audit logs')
    continuation={'continuation_order_id':first['order_id'],'continuation_tracking_token':first['tracking_token']}
    second_input={**submission,**continuation,'request_id':str(uuid.uuid4())};second_input['items']=[{**submission['items'][0],'quantity':2}]
    code,second=request('submit',second_input,host);check(code==200,'same guest can submit an additional batch to the unpaid table')
    code,additional=request('accept',{'order_id':second['data']['order_id'],'terminal_number':context['terminal_number']});after=fixture('inspect')
    check(code==200 and additional['data']['transaction_id']==first_result['transaction_id'] and additional['data']['is_additional']is True and after['transactions']==1 and after['details']==2,'additional batch appends to the same unpaid transaction without replacing prior detail')
    check(after['firstDetailHash']==before['firstDetailHash'] and after['snapshot']['tbl_pos_document_counters']==before['snapshot']['tbl_pos_document_counters'],'appending preserves the original detail row and does not allocate document numbers')
    appended_snapshot=after['snapshot'];code,repeated_additional=request('accept',{'order_id':second['data']['order_id'],'terminal_number':context['terminal_number']});after=fixture('inspect')
    check(code==200 and repeated_additional['data']['transaction_id']==first_result['transaction_id'] and after['snapshot']==appended_snapshot,'additional acceptance retry cannot duplicate items, logs or counters')
    check(after['notes']==['Fixture kitchen note é']*2,'new and appended details retain exact Unicode kitchen instructions')
    check(after['auditRows']==2 and after['auditJsonValid'] and after['auditHasTransactionReference'] and after['auditMaximumCharacters']<=255,'first and additional audit records contain valid bounded JSON transaction references')
    check(after['exactLogIdentityPreserved'],'legacy numeric log compatibility preserves exact original unit and actor identities in audit context')
    paid_state=fixture('mark-paid')
    third_input={**submission,**continuation,'request_id':str(uuid.uuid4())};code,third=request('submit',third_input,host);check(code==200,'guest can submit after the previous transaction is paid')
    code,new_sale=request('accept',{'order_id':third['data']['order_id'],'terminal_number':context['terminal_number']});after=fixture('inspect')
    check(code==200 and new_sale['data']['transaction_id']!=first_result['transaction_id'] and after['transactions']==2 and after['details']==3,'order after payment receives a new POS transaction')
    check(after['paidRowsHash']==paid_state['paidRowsHash'],'new order leaves the previously paid transaction unchanged')
    fourth_input={**submission,'request_id':str(uuid.uuid4()),'continuation_order_id':third['data']['order_id'],'continuation_tracking_token':third['data']['tracking_token']}
    code,fourth=request('submit',fourth_input,host);check(code==200,'rollback probe has a pending additional order')
    fixture('block-log');before=fixture('inspect');failure_decision={'order_id':fourth['data']['order_id'],'terminal_number':context['terminal_number']}
    code,failure=request('accept',failure_decision);after=fixture('inspect')
    check(code==500 and after['snapshot']==before['snapshot'],'late audit failure rolls back details, headers, counters and QR processing together')
    check(any(x['status']=='pending'and int(x['count'])==1 for x in after['orders']),'failed acceptance leaves the customer order pending for retry')
    fixture('unblock-log');code,recovered=request('accept',failure_decision);after=fixture('inspect')
    check(code==200 and recovered['data']['transaction_id']==new_sale['data']['transaction_id']and after['details']==4,'retry after transient failure accepts the original pending batch exactly once')
    check(after['sqlMode']==state['sqlMode']and'STRICT_TRANS_TABLES'in after['sqlMode'],'all acceptance paths retain the original strict SQL mode')
    check(after['auditJsonValid']and after['auditMaximumCharacters']<=255,'all successful audit records remain valid JSON within the actual VARCHAR limit')
   diagnostic=json.loads((base/'diagnostic.json').read_text())if(base/'diagnostic.json').exists()else None
   tested_php={name:hashlib.sha256((web/name).read_bytes()).hexdigest() for name in ['api/save_order.php','src/QrOrderGateway.php','src/PosOrderAudit.php'] if(web/name).is_file()}
   report={'requestChecks':checks,'diagnostic':diagnostic,'finalDatabaseState':fixture('inspect'),'initialState':state,'sourceBuildId':manifest['buildId'],'initialDataSha256':manifest['initialData']['sha256'],'overlaidFiles':opts.overlay,'overlaySha256':{name:hashlib.sha256((repo/'backend'/name).read_bytes()).hexdigest() for name in opts.overlay},'testedPhpSha256':tested_php,'packagedBackendPhpFilesUnmodified':packaged_php_matches,'sanitizedDiagnosticsEnabled':instrument_errors,'regression':opts.regression,'syntheticRollbackFailureVerified':opts.regression,'diagnosticExpectedSyntheticFailure':bool(opts.regression and diagnostic and diagnostic.get('sqlstate')=='45000')}
   proof=Path(opts.report);proof.write_text(json.dumps(report,indent=2)+'\n');print(json.dumps(report,indent=2),flush=True)
finally:
 for proc in reversed(processes):
  if proc.poll()is None:
   proc.terminate()
   try:proc.wait(timeout=20)
   except subprocess.TimeoutExpired:proc.kill();proc.wait()
 shutil.rmtree(base);print('Stopped isolated QR HTTP/database servers and removed data, tokens, and configuration.',flush=True)
