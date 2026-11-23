"""Run copied core endpoints with a denied schema service; no database access."""
import json
import os
from pathlib import Path
import re
import shutil
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
PHP = str(ROOT / 'installer/cache/standalone-runtime/darwin/bin/php')
WRITES = ['save_order.php', 'update_order.php', 'billing.php', 'pos_payment_post_transaction.php',
          'pos_payment_mark_as_paid.php', 'pos_payment_void.php', 'pos_payment_refund.php',
          'pos_save_discount_per_product.php', 'pos_save_transaction_charges.php', 'pos_discount_customer_info.php']
READS = ['new_transactions.php', 'pos_payment_read_pending.php', 'pos_payment_read_paid.php',
         'pos_payment_read_voided.php', 'pos_payment_read_refunded.php', 'pos_payment_read_mode_of_payment.php',
         'pos_payment_read_other_charges.php', 'pos_payment_read_transaction_details.php']
STUB = '''<?php
$GLOBALS['events']=[];
class CoreStatement extends PDOStatement {
 public function execute(?array $params=null): bool {return true;}
 public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed {
  $GLOBALS['events'][]='admin-auth'; return ['uuid'=>'1','password'=>password_hash('fixture-password',PASSWORD_BCRYPT),'classification'=>'2'];
 }
}
class CorePdo extends PDO {
 public function __construct(...$args) {}
 public function setAttribute(int $attribute,mixed $value): bool {return true;}
 public function inTransaction(): bool {return false;}
 public function beginTransaction(): bool {$GLOBALS['events'][]='begin';throw new RuntimeException('Business transaction began after failed schema setup');}
 public function prepare(string $sql,array $options=[]): PDOStatement|false {
  if(str_contains($sql,'FROM tbl_users_global_assignment')) return new CoreStatement();
  $GLOBALS['events'][]='business-sql';throw new RuntimeException('Business SQL ran before schema setup');
 }
}
class CoreMysqli {
 public bool $connect_error=false; public string $error='';
 public function __construct(...$args) {}
 public function set_charset($value) {}
 public function rollback() {}
 public function close() {}
}
class Database {public function __construct(...$args) {} public function getConnection() {return new CorePdo();}}
class CorsPolicy {public function cors() {}}
class PosAutoSchemaException extends RuntimeException {}
function posEnsureTables($connection,array $tables,string $catalog='primary'): void {
 $GLOBALS['events'][]=['ensure',$tables,$catalog];throw new PosAutoSchemaException('Required storage could not be prepared.',503);
}
function posDeveloperRequestTokenData() {return null;}
function posDeveloperFullAccessTokenIsValid($token) {return false;}
$_ENV=['DB_HOST'=>'fixture','DB_NAME'=>'fixture','DB_USER'=>'fixture','DB_PASS'=>''];
$_SERVER['REQUEST_METHOD']=getenv('CORE_METHOD');
$_POST=json_decode(getenv('CORE_BODY'),true);
register_shutdown_function(function(){file_put_contents(__DIR__.'/result.json',json_encode(['status'=>http_response_code() ?: 200,'events'=>$GLOBALS['events']]));});
'''
BODY = {'transaction_id': '100', 'category_code': 'CAT', 'unit_code': 'UNIT', 'Category_Code': 'CAT',
        'Unit_Code': 'UNIT', 'cart_items': json.dumps([{'product_id': 'P', 'sales_quantity': 1, 'selling_price': 100}]),
        'selected_admin_id': '1', 'admin_password': 'fixture-password', 'TotalAmountDue': 0, 'payment_amount': 0}


class CoreSchemaHooks(unittest.TestCase):
    def endpoint(self, name, body=None, method='POST'):
        body = BODY if body is None else body
        with tempfile.TemporaryDirectory(prefix='restobill-core-hooks-') as temp:
            root = Path(temp)
            api = root / 'api'
            api.mkdir()
            src = root / 'src'
            src.mkdir()
            for helper in ['PosCurrentBillItems.php', 'PosOrderItemInstructions.php', 'PosBillingCharges.php', 'PosOrderSnapshot.php', 'PosOrderAudit.php', 'PosBillAudit.php']:
                shutil.copyfile(ROOT / 'backend/src' / helper, src / helper)
            for helper in ['cors.php', 'bootstrap.php', 'pos_auto_schema.php', 'pos_developer_auth.php', 'pos_report_mirror.php', 'pos_report_mirror_activation.php']:
                (api / helper).write_text('<?php')
            shutil.copyfile(ROOT / 'backend/api/pos_order_schema.php', api / 'pos_order_schema.php')
            (api / 'pdo.php').write_text('<?php $pdo=new CorePdo(); $config=require __DIR__."/config.php";')
            (api / 'config.php').write_text('<?php return ["host"=>"fixture","db"=>"fixture","charset"=>"utf8mb4","user"=>"fixture","pass"=>""];')
            source = (ROOT / 'backend/api' / name).read_text()
            source = source.replace('new PDO(', 'new CorePdo(').replace('new mysqli(', 'new CoreMysqli(')
            source = source.replace('file_get_contents("php://input")', 'file_get_contents("php://stdin")')
            (api / 'endpoint.php').write_text(source)
            (api / 'runner.php').write_text(STUB + '\nrequire __DIR__."/endpoint.php";')
            result = subprocess.run([PHP, '-n', api / 'runner.php'], input=json.dumps(body), capture_output=True, text=True,
                env={**os.environ, 'CORE_METHOD': method, 'CORE_BODY': json.dumps(body)})
            self.assertEqual(result.returncode, 0, result.stderr + result.stdout)
            response = json.loads(result.stdout) if result.stdout.strip() else None
            return response, json.loads((api / 'result.json').read_text())

    def test_every_core_hook_fails_before_business_sql_or_transaction(self):
        for name in WRITES + READS:
            with self.subTest(endpoint=name):
                body, result = self.endpoint(name)
                self.assertEqual(result['status'], 503, body)
                self.assertIn('Required storage could not be prepared.', body['message'])
                self.assertNotIn('begin', result['events'])
                self.assertNotIn('business-sql', result['events'])
                self.assertEqual(sum(isinstance(event, list) and event[0] == 'ensure' for event in result['events']), 1)

    def test_invalid_write_requests_do_not_prepare_tables(self):
        for name in WRITES + ['pos_payment_read_transaction_details.php']:
            with self.subTest(endpoint=name):
                _, result = self.endpoint(name, {})
                self.assertFalse(any(isinstance(event, list) and event[0] == 'ensure' for event in result['events']))

    def test_admin_password_is_verified_before_void_refund_schema(self):
        for name in ['pos_payment_void.php', 'pos_payment_refund.php']:
            with self.subTest(endpoint=name):
                _, denied = self.endpoint(name, {**BODY, 'admin_password': 'wrong-password'})
                self.assertEqual(denied['status'], 401)
                self.assertEqual(denied['events'], ['admin-auth'])
                _, allowed = self.endpoint(name)
                self.assertEqual(allowed['events'][0], 'admin-auth')
                self.assertEqual(allowed['events'][1][0], 'ensure')

    def test_preflight_does_not_prepare_tables(self):
        for name in WRITES + READS:
            with self.subTest(endpoint=name):
                _, result = self.endpoint(name, method='OPTIONS')
                self.assertFalse(any(isinstance(event, list) and event[0] == 'ensure' for event in result['events']))

    def test_library_writer_does_not_prepare_inside_caller_transaction(self):
        # The production branch is tested through a PDO sentinel which allows
        # the legacy column check then stops at the first scoped order query.
        script = '''<?php
        define('RESTOBILL_SAVE_ORDER_LIBRARY',true);
        require %s;
        class LibraryStatement extends PDOStatement {public function fetch(int $mode=PDO::FETCH_DEFAULT,int $orientation=PDO::FETCH_ORI_NEXT,int $offset=0): mixed {return ['Field'=>'item_instruction'];} public function closeCursor():bool{return true;}}
        class LibraryPdo extends PDO {public function __construct(){} public function inTransaction():bool{return true;} public function query(string $sql,?int $mode=null,mixed ...$args):PDOStatement|false {return new LibraryStatement();} public function prepare(string $sql,array $options=[]):PDOStatement|false {throw new RuntimeException('Reached existing order SQL',499);}}
        try {posSaveOrder(new LibraryPdo(),[],['Category_Code'=>'CAT','Unit_Code'=>'UNIT','order_type'=>'DINE IN','table_number'=>'Table 01','cart_items'=>[['product_id'=>'P']]],false);} catch(Throwable $e){echo json_encode(['code'=>$e->getCode(),'message'=>$e->getMessage()]);}
        ''' % repr(str(ROOT / 'backend/api/save_order.php'))
        result = subprocess.run([PHP, '-n'], input=script, capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual(json.loads(result.stdout)['code'], 499)


if __name__ == '__main__':
    unittest.main(verbosity=2)
