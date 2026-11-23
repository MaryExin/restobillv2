<?php
/** Execute against a disposable, socket-only MariaDB fixture; never the live DB. */
declare(strict_types=1);
$socket = $argv[1] ?? '';
if (!str_starts_with($socket, '/private/tmp/pos-optional-schema-') || !str_ends_with($socket, '/mysql.sock') || !file_exists($socket)) {
    throw new RuntimeException('Use the isolated optional-schema harness socket.');
}
require_once __DIR__ . '/../api/pos_auto_schema.php';
require_once __DIR__ . '/../api/pos_report_initial_month_backfill.php';
function connection(string $socket, string $database = ''): PDO {
    return new PDO('mysql:unix_socket='.$socket.($database!==''?';dbname='.$database:'').';charset=utf8mb4','root','',[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
    ]);
}
$checks=0;
function check(bool $value,string $message):void {global $checks;if(!$value)throw new RuntimeException($message);$checks++;}
class Database {public function __construct(private PDO $pdo){} public function getConnection():PDO{return $this->pdo;}}
require_once __DIR__ . '/../api/PrinterGateway.php';
$admin=connection($socket);$name='pos_optional_'.bin2hex(random_bytes(5));$report=$name.'_report';
$work=dirname($socket).'/endpoint-fixture';mkdir($work,0700);
function endpoint(string $name,string $method,array $body):array {
    global $socket,$work;
    $database=$GLOBALS['name'];
    $source=file_get_contents(__DIR__.'/../api/'.$name);
    $source=str_replace('$config = require __DIR__ . "/config.php";', '$config = ["host"=>"fixture","db"=>"fixture","charset"=>"utf8mb4"];', $source);
    $source=str_replace('require_once __DIR__ . "/pos_auto_schema.php";', 'require_once '.var_export(realpath(__DIR__.'/../api/pos_auto_schema.php'),true).';',$source);
    $source=preg_replace('/new PDO\(.*?\);/s','fixtureConnection();',$source,1,$replaced);
    if($replaced!==1)throw new RuntimeException('Endpoint connection fixture no longer matches.');
    $source=str_replace('file_get_contents("php://input")','getenv("POS_FIXTURE_BODY")',$source);
    file_put_contents($work.'/endpoint.php',$source);
    $dsn='mysql:unix_socket='.$socket.';dbname='.$database.';charset=utf8mb4';
    $runner="<?php\nfunction fixtureConnection(): PDO {return new PDO(".var_export($dsn,true).", 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}\n";
    $runner.='$_SERVER["REQUEST_METHOD"] = getenv("POS_FIXTURE_METHOD"); require __DIR__."/endpoint.php";';
    file_put_contents($work.'/runner.php',$runner);
    $pipes=[];$process=proc_open([PHP_BINARY,'-n',$work.'/runner.php'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['POS_FIXTURE_METHOD'=>$method,'POS_FIXTURE_BODY'=>json_encode($body),'PHP_INI_SCAN_DIR'=>'']);
    fclose($pipes[0]);$output=stream_get_contents($pipes[1]);fclose($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[2]);$code=proc_close($process);
    if($code!==0)throw new RuntimeException('Endpoint fixture failed: '.$error.$output);
    return json_decode($output,true,512,JSON_THROW_ON_ERROR);
}
try {
    foreach([$name,$report]as$db)$admin->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo=connection($socket,$name);$reportPdo=connection($socket,$report);
    posEnsureTables($pdo,['tbl_pos_printers']);
    $printers=new PrinterGateway(new Database($pdo));
    $id=$printers->create(['printer_name'=>'Kitchen','printer_type'=>'LAN','doc_type'=>'order'],'user-fixture');
    $row=$printers->getById($id);
    check($row['printer_name']==='Kitchen'&&$row['deletestatus']==='Active','New printers must be active and readable.');
    check($row['category_code']===null&&$row['unit_code']===null&&$row['terminal_number']===null,'Unassigned printer scope must remain nullable.');
    check((int)$row['sequence_order']===1&&count($printers->getAll())===1,'Default sequence and active ordering must work.');
    $printers->update($id,['printer_name'=>'Receipt','printer_type'=>'USB','doc_type'=>'payment','sequence_order'=>2,'category_code'=>'CAT','unit_code'=>'BU','terminal_number'=>'01'],'user-fixture');
    check($printers->getById($id)['terminal_number']==='01','Printer scope update must preserve string terminal code.');
    $printers->delete($id,'user-fixture');check($printers->getAll()===[],'Soft-deleted printer must disappear from active listing.');
    $toggle=endpoint('toggle_kiosks_type.php','GET',[]);
    check($toggle['success']===true&&$toggle['data']['id']===null,'Missing toggle table must be created with no seeded row.');
    foreach(['qr_item_printing','qr_reader','payment_syncing','automatic_to_payment']as$key){
        $toggle=endpoint('toggle_kiosks_type.php','POST',['key'=>$key,'value'=>true]);
        check($toggle['success']===true&&$toggle['data'][$key]===true,'Toggle write contract must work: '.$key);
    }
    check((int)$pdo->query('SELECT COUNT(*) FROM tbl_toggle_kiosks_type')->fetchColumn()===1,'Repeated toggle changes must reuse the existing row.');
    check(!empty($toggle['data']['created_at']),'Toggle creation timestamp must be populated.');
    $import=endpoint('import_order_ids.php','POST',['order_ids'=>['000123','000123','API-42']]);
    check($import['status']==='success','Order ID import must create its missing table before beginning transaction.');
    check($pdo->query('SELECT order_id FROM tbl_order_id ORDER BY order_id')->fetchAll(PDO::FETCH_COLUMN)===['000123','API-42'],'Order IDs remain strings and duplicates are skipped.');
    endpoint('import_order_ids.php','POST',['order_ids'=>['000123']]);
    check((int)$pdo->query('SELECT COUNT(*) FROM tbl_order_id')->fetchColumn()===2,'Repeated import must preserve existing IDs.');
    posEnsureTables($pdo,['tbl_pos_transactions','tbl_pos_shifting_records','tbl_pos_settings']);
    posEnsureTables($reportPdo,['tbl_pos_report_backfill_jobs','tbl_pos_settings'],'report');
    check((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tbl_pos_report_backfill_jobs'")->fetchColumn()===0,'Backfill jobs must not be created in primary.');
    $config=['db'=>$name,'report_db'=>$report];$key=posReportInitialMonthBackfillJobKey($name,$report);
    $job=posReportInitialMonthBackfillInitializeJob($pdo,$config,$name,$report,$key);
    check($job['phase']==='shifts'&&$job['status']==='pending','Real initialization SQL must transition the job correctly.');
    check($job['cutoff_source_id']==='0'&&$job['source_cursor_id']==='0'&&$job['shift_cursor_id']==='0','Job counters must default to string-safe zero values.');
    check($job['lease_token']===null&&$job['lease_expires_at']===null&&$job['completed_at']===null,'Unused lease and completion fields must remain nullable.');
    posReportInitialMonthBackfillMarkRunning($pdo,$report,$key);$job=posReportInitialMonthBackfillFetchJob($pdo,$report,$key);
    check($job['status']==='running'&&(int)$job['attempt_count']===1&&$job['started_at']!==null,'Running SQL must increment attempts and timestamps.');
    posReportInitialMonthBackfillMarkFailed($pdo,$report,$key,new RuntimeException('fixture failure'));
    $job=posReportInitialMonthBackfillFetchJob($pdo,$report,$key);
    check($job['status']==='failed'&&$job['last_error']==='fixture failure','Failure SQL must retain retry state.');
    check(posReportInitialMonthBackfillInitializeJob($pdo,$config,$name,$report,$key)['id']===$job['id'],'Retry initialization must preserve the existing job.');
    $definition=$reportPdo->query('SHOW CREATE TABLE tbl_pos_report_backfill_jobs')->fetch(PDO::FETCH_NUM)[1];
    posEnsureTables($reportPdo,['tbl_pos_report_backfill_jobs'],'report');
    check($definition===$reportPdo->query('SHOW CREATE TABLE tbl_pos_report_backfill_jobs')->fetch(PDO::FETCH_NUM)[1],'Repeated preparation must not alter an existing table.');
    check((int)$reportPdo->query('SELECT COUNT(*) FROM tbl_pos_report_backfill_jobs')->fetchColumn()===1,'Repeated preparation must preserve job rows.');
    echo json_encode(['passed'=>true,'checks'=>$checks,'scope'=>'isolated socket-only optional POS schema/API contracts']),"\n";
} finally {
    foreach([$report,$name]as$db)$admin->exec("DROP DATABASE IF EXISTS `$db`");
}
