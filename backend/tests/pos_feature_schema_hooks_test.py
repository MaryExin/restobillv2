"""Endpoint control-flow checks; no database connection or production writes.

Run with python3 backend/tests/pos_feature_schema_hooks_test.py.
The copied endpoints use a failing schema helper to verify authorization order,
HTTP/JSON error handling, and that business SQL cannot begin after DDL failure.
"""
import json
import os
from pathlib import Path
import re
import subprocess
import tempfile
import unittest

ROOT = Path(__file__).resolve().parents[2]
PHP = os.environ.get('POS_TEST_PHP', '/Applications/XAMPP/xamppfiles/bin/php')
FILES = [
    'pos_business_setup.php', 'pos_table_layout.php', 'pos_table_rooms.php',
    'pos_role_access_settings.php', 'pos_loyalty_config.php', 'pos_loyalty_members.php',
    'pos_discount_ceiling.php', 'pos_discount_mode.php', 'pos_discount_types.php',
    'pos_customer_info_settings.php', 'pos_print_settings.php',
    'pos_product_subcategories_settings.php', 'pos_table_layout_settings.php',
    'pos_user_permissions.php', 'pos_billing_settings.php',
    'pos_order_slip_settings.php', 'pos_second_screen_settings.php',
    'printers.php', 'toggle_kiosks_type.php', 'import_order_ids.php',
    'pos_report_mirror_settings.php',
]
STUBS = {
    'pdo.php': '<?php $pdo = new FixturePdo(); $config = require __DIR__."/config.php";',
    'config.php': '<?php return ["host"=>"unused","db"=>"primary_fixture","report_db"=>"report_fixture","charset"=>"utf8mb4","user"=>"unused","pass"=>""];',
    'secure_guard.php': '''<?php fixtureAuth(); $pos_developer_mode=true; $pos_user_id='developer';''',
    'pos_role_access_guard.php': '<?php require __DIR__."/secure_guard.php";',
    'pos_role_authorization.php': '''<?php
function posRoleAuthRequirePermission(...$args) { fixtureAuth('permission'); }
function posRoleAuthRequireActiveAccount(...$args) { fixtureAuth('account'); return ['classification'=>'2']; }
function posRoleAuthIsDeveloperSession() { return true; }
function posDeveloperEnv($key) { return 'fixture'; }
''',
    'pos_legacy_optional_tables.php': '<?php function posLegacyOptionalTableAvailable(...$args) { return true; }',
    'bootstrap.php': '''<?php
$_ENV['SECRET_KEY']='fixture';
class Database { public function __construct(...$args) {} }
class UserGateway { public function __construct(...$args) {} }
class JWTCodec { public function __construct(...$args) {} }
class Auth { public function __construct(...$args) {} public function authenticateAccessToken() { fixtureAuth(); return true; } public function getUserID() { return 'fixture'; } }
class CorsPolicy { public function cors() {} }
''',
    'pos_report_mirror.php': '<?php function posReportMirrorIdentifier($value, $label) { return $value; }',
    'pos_report_initial_month_backfill.php': '<?php',
    'pos_auto_schema.php': '''<?php
class PosAutoSchemaException extends RuntimeException {}
function posEnsureTables($connection, array $tables, string $catalog='primary'): void {
    $GLOBALS['events'][]=['ensure', $catalog, $tables, $connection->selected];
    $GLOBALS['ensureCount']++;
    if ($GLOBALS['ensureCount'] >= (int)getenv('FAIL_CALL')) throw new PosAutoSchemaException('Required storage could not be prepared.',503);
}
''',
}
RUNNER = '''<?php
$GLOBALS['events']=[]; $GLOBALS['ensureCount']=0;
class FixturePdo extends PDO { public string $selected='primary_fixture'; public function __construct($selected='primary_fixture') {$this->selected=$selected;} public function inTransaction(): bool {return false;} public function prepare(string $query, array $options=[]): PDOStatement|false {throw new RuntimeException('Business SQL ran after failed schema creation');} }
class FixtureMysqli {public string $selected='primary_fixture'; public bool $connect_error=false; public function set_charset($value){} public function close(){}}
function fixtureAuth($kind='auth') {$GLOBALS['events'][]=[$kind]; if (getenv('DENY')==='1') {http_response_code(403);echo json_encode(['success'=>false,'message'=>'Denied']);exit;}}
function getConfiguredReportPdo() {return new FixturePdo('report_fixture');}
if (!function_exists('posDeveloperEnv')) {function posDeveloperEnv($key) {return 'fixture';}}
$_SERVER['REQUEST_METHOD']=getenv('METHOD'); $_SERVER['CONTENT_TYPE']='application/json';
register_shutdown_function(function(){file_put_contents(__DIR__.'/result.json', json_encode(['status'=>http_response_code(),'events'=>$GLOBALS['events']]));});
require __DIR__.'/endpoint.php';
'''

class EndpointSchemaHooks(unittest.TestCase):
    def run_endpoint(self, name, method='GET', deny=False, fail_call=1):
        with tempfile.TemporaryDirectory(prefix='pos-schema-hook-') as tmp:
            root=Path(tmp); api=root/'api'; api.mkdir(); (root/'src').mkdir()
            for file,content in STUBS.items():
                # Business Setup obtains this function from secure_guard dependencies.
                if file=='pos_role_authorization.php': content=content.replace("function posDeveloperEnv($key) { return 'fixture'; }",'')
                (api/file).write_text(content)
            (root/'src/PosBusinessSetup.php').write_text('<?php class PosBusinessSetup { public static function manualMessage($message){return $message;} }')
            source=(ROOT/'backend/api'/name).read_text()
            source=re.sub(r'new PDO\(.*?\);', 'new FixturePdo();', source, flags=re.S)
            source=re.sub(r'new mysqli\(.*?\);', 'new FixtureMysqli();', source, flags=re.S)
            source=source.replace('file_get_contents("php://input")', 'file_get_contents(__DIR__."/input.json")')
            (api/'endpoint.php').write_text(source)
            (api/'input.json').write_text(json.dumps({'order_ids':['000123'],'announcement':'Hello'}))
            (api/'runner.php').write_text(RUNNER)
            env={**os.environ,'METHOD':method,'DENY':'1' if deny else '0','FAIL_CALL':str(fail_call)}
            result=subprocess.run([PHP,str(api/'runner.php')],capture_output=True,text=True,env=env)
            self.assertEqual(result.returncode,0,result.stderr+result.stdout)
            body=json.loads(result.stdout) if result.stdout.strip() else None
            meta=json.loads((api/'result.json').read_text())
            return body,meta

    def test_all_feature_schema_failures_keep_json_and_503(self):
        for name in FILES:
            with self.subTest(endpoint=name):
                body,meta=self.run_endpoint(name,method='POST' if name=='import_order_ids.php' else 'GET')
                self.assertEqual(meta['status'],503,body)
                self.assertEqual(body['message'],'Required storage could not be prepared.')
                self.assertEqual(sum(e[0]=='ensure' for e in meta['events']),1)

    def test_protected_writes_deny_before_schema_hook(self):
        for name in FILES:
            if name in ['pos_table_layout.php','pos_table_rooms.php','pos_user_permissions.php','pos_billing_settings.php','toggle_kiosks_type.php','import_order_ids.php']:
                continue
            with self.subTest(endpoint=name):
                _,meta=self.run_endpoint(name,method='POST',deny=True)
                self.assertEqual(meta['status'],403)
                self.assertFalse(any(e[0]=='ensure' for e in meta['events']))

    def test_report_creation_uses_report_connection_and_catalog(self):
        _,meta=self.run_endpoint('pos_report_mirror_settings.php',fail_call=2)
        self.assertEqual(meta['status'],503)
        ensures=[e for e in meta['events'] if e[0]=='ensure']
        self.assertEqual(ensures[0][1:],[ 'primary',['tbl_pos_settings'],'primary_fixture'])
        self.assertEqual(ensures[1][1:],[ 'report',['tbl_pos_settings','tbl_pos_report_backfill_jobs'],'report_fixture'])
        self.assertLess(next(i for i,e in enumerate(meta['events']) if e[0]=='permission'),next(i for i,e in enumerate(meta['events']) if e[0]=='ensure'))

    def test_preflight_options_does_not_create_tables(self):
        for name in FILES:
            if name in ['printers.php','pos_business_setup.php','pos_role_access_settings.php','pos_report_mirror_settings.php']:
                continue
            with self.subTest(endpoint=name):
                body,meta=self.run_endpoint(name,method='OPTIONS')
                self.assertIsNone(body)
                self.assertEqual(meta['status'],200)
                self.assertFalse(any(e[0]=='ensure' for e in meta['events']))

if __name__=='__main__': unittest.main(verbosity=2)
