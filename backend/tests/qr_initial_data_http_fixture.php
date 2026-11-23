<?php
declare(strict_types=1);

// Fixture-only operations: the runner verifies a disposable private datadir.
// Existing imported accounts are authenticated with a fixture JWT; their
// passwords are never changed, printed, or used outside this temporary server.
set_exception_handler(static function(Throwable $error):void {
    fwrite(STDERR,json_encode(['class'=>get_class($error),'code'=>(string)$error->getCode(),'file'=>basename($error->getFile()),'line'=>$error->getLine()])."\n");exit(1);
});
$options=getopt('',['fixture:','port:','mode:']);
$base=realpath((string)($options['fixture']??''));
if(!$base||!preg_match('~/restobill-qr-initial-[A-Za-z0-9_-]+$~',$base))throw new RuntimeException('Invalid fixture');
require_once $base.'/payload/provision.php';
require_once $base.'/payload/database-admin.php';
$port=lightemDatabasePort($options['port']??0);
$adminConfig=['host'=>'127.0.0.1','port'=>$port,'user'=>'root','pass'=>lightemReadRootPassword($base.'/root.txt')];
$admin=lightemConnect($adminConfig);lightemVerifyPrivateDatabase($admin,$base.'/data',$port);
if($admin->query('SELECT @@event_scheduler')->fetchColumn()!=='OFF')throw new RuntimeException('Scheduled writes enabled');
$root=$base.'/http-backend';
if(($options['mode']??'')==='init') {
    $result=lightemProvision(['root'=>$root,'payload'=>$base.'/payload','credentials'=>$base.'/access.txt',
        'database-name'=>'fixture_qr_initial','database-port'=>$port,'bootstrap-password-file'=>$base.'/root.txt'],
        ['writeRuntimeSecret'=>static fn(string $p,string $c)=>lightemWriteFile($p,$c,0600,true)]);
    [$env,$config]=lightemSettings($root);$pdo=lightemConnect($config,$config['db']);
    require_once $root.'/api/pos_role_authorization.php';
    $user=null;
    foreach($pdo->query("SELECT uuid FROM tbl_users_global_assignment WHERE UPPER(TRIM(status))='ACTIVE' AND UPPER(TRIM(deletestatus))='ACTIVE'")->fetchAll(PDO::FETCH_COLUMN)as$id){
        if(posRoleAuthHasPermission($pdo,(string)$id,'routes','newTransaction')){$user=(string)$id;break;}
    }
    if($user===null)throw new RuntimeException('No allowed existing account');
    $branch=$pdo->query("SELECT Category_Code,Unit_Code FROM tbl_main_business_units WHERE Status='Active' ORDER BY ID LIMIT 1")->fetch();
    if(!$branch)throw new RuntimeException('No active branch');
    $terminal='1';$q=$pdo->prepare("SELECT COUNT(*) FROM tbl_pos_shifting_records WHERE Category_Code=? AND Unit_Code=? AND terminal_number=? AND Shift_Status='Open' AND Status='Active'");
    $q->execute([$branch['Category_Code'],$branch['Unit_Code'],$terminal]);
    $createdShift=false;
    if((int)$q->fetchColumn()===0){
        $shift=['Category_Code'=>$branch['Category_Code'],'Unit_Code'=>$branch['Unit_Code'],'terminal_number'=>$terminal,'Shift_ID'=>919191,'Opening_User_ID'=>0,
            'Opening_DateTime'=>date('Y-m-d H:i:s'),'Shift_Status'=>'Open','Status'=>'Active'];
        foreach($pdo->query('SHOW COLUMNS FROM tbl_pos_shifting_records')->fetchAll()as$c){
            if(array_key_exists($c['Field'],$shift)||str_contains($c['Extra'],'auto_increment')||$c['Default']!==null||$c['Null']==='YES')continue;
            $shift[$c['Field']]=preg_match('/int|decimal|double|float/',$c['Type'])?0:(preg_match('/date|time/',$c['Type'])?date('Y-m-d H:i:s'):'');
        }
        lightemInsert($pdo,'tbl_pos_shifting_records',$shift);$createdShift=true;
    }
    require_once $root.'/src/JWTCodec.php';
    $codec=new JWTCodec($env['SECRET_KEY']);
    lightemWriteFile($base.'/request-context.json',json_encode(['category_code'=>$branch['Category_Code'],'unit_code'=>$branch['Unit_Code'],'terminal_number'=>$terminal,'user_id'=>$user,
        'token'=>$codec->encode(['sub'=>$user,'token_type'=>'access','exp'=>time()+1800])],JSON_THROW_ON_ERROR),0600,true);
    lightemWriteFile($base.'/audit-baseline.json',json_encode(['maxActivityId'=>(int)$pdo->query('SELECT COALESCE(MAX(ID),0) FROM tbl_main_activity_logs')->fetchColumn(),
        'maxTransactionLogId'=>(int)$pdo->query('SELECT COALESCE(MAX(ID),0) FROM tbl_main_transaction_logs')->fetchColumn()]),0600,true);
    echo json_encode(['ready'=>true,'initialDataImported'=>$result['initialDataImported'],'syntheticOpenShiftAdded'=>$createdShift,
        'unitFitsLegacyLogInteger'=>ctype_digit((string)$branch['Unit_Code'])&&(float)$branch['Unit_Code']<=2147483647,
        'userFitsLegacyLogInteger'=>ctype_digit($user)&&(float)$user<=2147483647,
        'sqlMode'=>$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(),'globalSqlMode'=>$pdo->query('SELECT @@GLOBAL.sql_mode')->fetchColumn()])."\n";
} else {
    [, $config]=lightemSettings($root);$pdo=lightemConnect($config,$config['db']);$report=lightemConnect($config,$config['report_db']);
    if(($options['mode']??'')==='mark-paid'){
        $sale=$pdo->query('SELECT * FROM tbl_pos_transactions ORDER BY ID LIMIT 1')->fetch();
        $sum=$pdo->prepare('SELECT SUM(sales_quantity*selling_price) FROM tbl_pos_transactions_detailed WHERE transaction_id=? AND Category_Code=? AND Unit_Code=?');
        $sum->execute([$sale['transaction_id'],$sale['Category_Code'],$sale['Unit_Code']]);$gross=(float)$sum->fetchColumn();
        $pdo->prepare("UPDATE tbl_pos_transactions SET remarks='Paid',invoice_no=91919191,TotalSales=?,TotalAmountDue=?,payment_amount=?,payment_method='Cash' WHERE ID=?")
            ->execute([$gross,$gross,$gross,$sale['ID']]);
        lightemInsert($pdo,'tbl_pos_transactions_payments',['transaction_id'=>$sale['transaction_id'],'Category_Code'=>$sale['Category_Code'],'Unit_Code'=>$sale['Unit_Code'],
            'Project_Code'=>'','transaction_date'=>$sale['transaction_date'],'payment_method'=>'Cash','payment_amount'=>$gross,'payment_reference'=>'Synthetic paid-state fixture']);
        $pdo->prepare("UPDATE tbl_pos_tables SET transaction_reference=0,status='Available' WHERE category_code=? AND unit_code=? AND table_name=?")
            ->execute([$sale['Category_Code'],$sale['Unit_Code'],$sale['table_number']]);
    }elseif(($options['mode']??'')==='block-log'){
        $pdo->exec("CREATE TRIGGER fixture_qr_log_failure BEFORE INSERT ON tbl_main_activity_logs FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic rollback probe'");
    }elseif(($options['mode']??'')==='unblock-log'){
        $pdo->exec('DROP TRIGGER fixture_qr_log_failure');
    }
    $snapshot=[];
    foreach(['tbl_pos_transactions','tbl_pos_transactions_detailed','tbl_pos_transactions_payments','tbl_pos_document_counters','tbl_main_activity_logs','tbl_main_transaction_logs','tbl_pos_tables','tbl_pos_qr_orders']as$table){
        $rows=array_map('serialize',$pdo->query('SELECT * FROM '.lightemIdentifier($table))->fetchAll());sort($rows,SORT_STRING);$snapshot[$table]=hash('sha256',implode("\n",$rows));
    }
    foreach(['tbl_pos_transactions','tbl_pos_transactions_detailed']as$table){$rows=array_map('serialize',$report->query('SELECT * FROM '.lightemIdentifier($table))->fetchAll());sort($rows,SORT_STRING);$snapshot['report.'.$table]=hash('sha256',implode("\n",$rows));}
    $paidRowsHash=hash('sha256',serialize($pdo->query("SELECT * FROM tbl_pos_transactions WHERE remarks='Paid' ORDER BY ID")->fetchAll()));
    $context=json_decode((string)file_get_contents($base.'/request-context.json'),true);
    $baseline=json_decode((string)file_get_contents($base.'/audit-baseline.json'),true);$stmt=$pdo->prepare('SELECT values_of_data,user_id FROM tbl_main_activity_logs WHERE ID>? ORDER BY ID');$stmt->execute([$baseline['maxActivityId']]);
    $audits=$stmt->fetchAll();$valid=true;$references=true;$maximum=0;$identities=true;
    foreach($audits as$audit){$value=$audit['values_of_data'];$decoded=json_decode($value,true);$valid=$valid&&is_array($decoded)&&json_last_error()===JSON_ERROR_NONE;
        $identities=$identities&&($decoded['Unit_Code']??null)===$context['unit_code']&&(string)$audit['user_id']===$context['user_id'];
        $references=$references&&is_array($decoded)&&array_key_exists('transaction_id',$decoded);$maximum=max($maximum,mb_strlen($value,'UTF-8'));}
    $stmt=$pdo->prepare('SELECT Description FROM tbl_main_transaction_logs WHERE ID>? ORDER BY ID');$stmt->execute([$baseline['maxTransactionLogId']]);
    foreach($stmt->fetchAll(PDO::FETCH_COLUMN)as$description)$identities=$identities&&str_contains($description,' | Unit_Code: '.$context['unit_code'].' | User ID: '.$context['user_id']);
    echo json_encode(['orders'=>$pdo->query('SELECT status,COUNT(*) AS count FROM tbl_pos_qr_orders GROUP BY status')->fetchAll(),
        'transactions'=>(int)$pdo->query('SELECT COUNT(*) FROM tbl_pos_transactions')->fetchColumn(),
        'unpaidTransactions'=>(int)$pdo->query("SELECT COUNT(*) FROM tbl_pos_transactions WHERE invoice_no=0 AND payment_amount=0 AND remarks IN ('Pending','Pending QR Rebill')")->fetchColumn(),
        'details'=>(int)$pdo->query('SELECT COUNT(*) FROM tbl_pos_transactions_detailed')->fetchColumn(),
        'firstDetailHash'=>hash('sha256',serialize($pdo->query('SELECT * FROM tbl_pos_transactions_detailed ORDER BY ID LIMIT 1')->fetch())),
        'reportTransactions'=>(int)$report->query('SELECT COUNT(*) FROM tbl_pos_transactions')->fetchColumn(),
        'sqlMode'=>$pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn(),'snapshot'=>$snapshot,
        'paidRowsHash'=>$paidRowsHash,
        'auditRows'=>count($audits),'auditJsonValid'=>$valid,'auditHasTransactionReference'=>$references,'auditMaximumCharacters'=>$maximum,
        'exactLogIdentityPreserved'=>$identities,
        'notes'=>$pdo->query('SELECT item_instruction FROM tbl_pos_transactions_detailed ORDER BY ID')->fetchAll(PDO::FETCH_COLUMN)])."\n";
}
