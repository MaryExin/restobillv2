<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/pos_auto_schema.php';
require_once __DIR__ . '/../../installer/common/provision.php';
require_once __DIR__ . '/../../installer/common/database-admin.php';

$options = getopt('', ['fixture:', 'port:']);
$fixture = realpath((string)($options['fixture'] ?? ''));
if (!$fixture || !preg_match('~/restobill-schema-helper-[A-Za-z0-9_-]+$~', $fixture)) throw new RuntimeException('Disposable fixture required.');
$port = lightemDatabasePort($options['port'] ?? 0);
$config = ['host'=>'127.0.0.1', 'port'=>$port, 'user'=>'root', 'pass'=>lightemReadRootPassword($fixture . '/root.txt')];
$admin = lightemConnect($config);
lightemVerifyPrivateDatabase($admin, $fixture . '/data', $port);
$checks = 0;
function schemaCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    ++$checks; echo 'PASS ' . $label . PHP_EOL;
}
function schemaRejects(callable $action, string $part, string $label): void {
    try { $action(); } catch (PosAutoSchemaException $error) {
        schemaCheck($error->getCode() === 503 && str_contains($error->getMessage(), $part), $label); return;
    }
    throw new RuntimeException('FAIL expected schema exception: ' . $label);
}
function schemaTables(PDO $pdo): array { return $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN); }
foreach (['fixture_primary','fixture_report','fixture_existing','fixture_switched','fixture_mysqli','fixture_denied','fixture_view'] as $name) {
    $admin->exec('CREATE DATABASE `' . $name . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
}
$primary = lightemConnect($config, 'fixture_primary');
schemaRejects(fn()=>posEnsureTables($primary, ['not_an_approved_table']), 'no approved', 'unknown table rejected without SQL execution');
schemaRejects(fn()=>posEnsureTables($primary, ['tbl_pos_qr_hosts; DROP DATABASE fixture_primary']), 'no approved', 'table identifier injection rejected');
schemaRejects(fn()=>posEnsureTables($primary, ['tbl_pos_qr_hosts'], '../report'), 'Unknown', 'catalog path injection rejected');
schemaCheck(schemaTables($primary) === [], 'rejected requests leave empty database untouched');
posEnsureTables($primary, ['tbl_pos_qr_order_items']);
schemaCheck(schemaTables($primary) === ['tbl_pos_qr_order_items','tbl_pos_qr_orders'], 'only requested table and FK parent are created');
$primary->exec("INSERT INTO tbl_pos_qr_orders (order_id,category_code,unit_code,request_id,request_hash,tracking_token,order_type,subtotal_amount,total_amount,created_at) VALUES ('a','c','u','r','h','t','DINE IN',1,1,NOW())");
$primary->exec("INSERT INTO tbl_pos_qr_order_items (order_id,product_id,item_name,item_category,quantity,unit_cost,selling_price,vatable,is_discountable) VALUES ('a','p','meal','food',1,1,1,'yes','yes')");
posEnsureTables($primary, ['tbl_pos_qr_orders','tbl_pos_qr_order_items']);
schemaCheck((int)$primary->query('SELECT COUNT(*) FROM tbl_pos_qr_order_items')->fetchColumn() === 1, 'repeated preparation retains parent and child rows');

foreach (['primary'=>$primary, 'report'=>lightemConnect($config, 'fixture_report')] as $catalog=>$pdo) {
    $definitions = posAutoSchemaCatalog($catalog);
    posEnsureTables($pdo, array_keys($definitions), $catalog);
    schemaCheck(count(schemaTables($pdo)) === count($definitions), 'every ' . $catalog . ' definition executes on real MariaDB');
    $invalid = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_COLLATION<>'utf8mb4_general_ci'")->fetchColumn();
    schemaCheck((int)$invalid === 0, 'all new ' . $catalog . ' tables use utf8mb4_general_ci');
    $engines = $pdo->query('SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($definitions as $name=>$definition) {
        preg_match('/ENGINE=(\w+)/', $definition['sql'], $expected);
        if (strcasecmp($engines[$name], $expected[1]) !== 0) throw new RuntimeException('Engine mismatch: ' . $name);
    }
    schemaCheck(true, $catalog . ' table engines match reviewed definitions');
    $columns = $pdo->query("SELECT COLUMN_NAME, IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tbl_pos_qr_orders' AND COLUMN_NAME='continuation_order_id'")->fetch(PDO::FETCH_ASSOC);
    schemaCheck($columns['IS_NULLABLE'] === 'YES' && $columns['COLUMN_DEFAULT'] === 'NULL', $catalog . ' QR continuation remains nullable');
}
schemaCheck(!isset(posAutoSchemaCatalog('primary')['tbl_pos_report_backfill_jobs']) && isset(posAutoSchemaCatalog('report')['tbl_pos_report_backfill_jobs']), 'report-only backfill storage is excluded from primary catalog');

$existing = lightemConnect($config, 'fixture_existing');
$existing->exec('CREATE TABLE lkp_sales_type (sales_type_id VARCHAR(45) PRIMARY KEY, custom_field VARCHAR(255) NULL) ENGINE=MyISAM DEFAULT CHARSET=latin1');
$existing->exec("INSERT INTO lkp_sales_type VALUES ('legacy','retain this record')");
$before = $existing->query('SHOW CREATE TABLE lkp_sales_type')->fetch(PDO::FETCH_NUM)[1];
posEnsureTables($existing, ['lkp_sales_type']);
schemaCheck($existing->query('SHOW CREATE TABLE lkp_sales_type')->fetch(PDO::FETCH_NUM)[1] === $before
    && $existing->query('SELECT custom_field FROM lkp_sales_type')->fetchColumn() === 'retain this record', 'existing columns, engine, collation and rows are never altered');
$existing->exec('USE fixture_switched');
posEnsureTables($existing, ['lkp_sales_type']);
schemaCheck(schemaTables($existing) === ['lkp_sales_type'], 'request cache cannot leak across selected databases on same connection');

$view = lightemConnect($config, 'fixture_view');
$view->exec('CREATE VIEW tbl_pos_qr_hosts AS SELECT 1 AS value');
schemaRejects(fn()=>posEnsureTables($view, ['tbl_pos_qr_hosts']), 'database view', 'existing view is preserved and never mistaken for absent table');

$pdoTx = lightemConnect($config, 'fixture_denied');
$pdoTx->exec('CREATE TABLE sentinel (id INT PRIMARY KEY) ENGINE=InnoDB');
$pdoTx->beginTransaction(); $pdoTx->exec('INSERT INTO sentinel VALUES (1)');
schemaRejects(fn()=>posEnsureTables($pdoTx, ['tbl_pos_qr_hosts']), 'before starting', 'PDO transaction blocks schema creation');
schemaCheck($pdoTx->inTransaction(), 'PDO guard does not implicitly commit business transaction');
$pdoTx->rollBack();
schemaCheck((int)$pdoTx->query('SELECT COUNT(*) FROM sentinel')->fetchColumn() === 0 && schemaTables($pdoTx) === ['sentinel'], 'PDO rollback remains effective and no table was created');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$mysqli = new mysqli('127.0.0.1', 'root', $config['pass'], 'fixture_mysqli', $port);
posEnsureTables($mysqli, ['tbl_pos_qr_order_items']);
schemaCheck((int)$mysqli->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetch_row()[0] === 2, 'mysqli creates parent and child through same catalog');
$mysqli->query('CREATE TABLE sentinel (id INT PRIMARY KEY) ENGINE=InnoDB');
$mysqli->begin_transaction(); $mysqli->query('INSERT INTO sentinel VALUES (1)');
schemaRejects(fn()=>posEnsureTables($mysqli, ['tbl_pos_qr_hosts']), 'before starting', 'mysqli transaction blocks schema creation');
$mysqli->rollback();
schemaCheck((int)$mysqli->query('SELECT COUNT(*) FROM sentinel')->fetch_row()[0] === 0, 'mysqli business rollback remains effective');
$mysqli->close();

$restrictedPassword = bin2hex(random_bytes(24));
$admin->exec("CREATE USER 'schema_limited'@'127.0.0.1' IDENTIFIED BY " . $admin->quote($restrictedPassword));
$admin->exec("GRANT SELECT,INSERT,UPDATE,DELETE ON fixture_denied.* TO 'schema_limited'@'127.0.0.1'");
$limited = lightemConnect([...$config, 'user'=>'schema_limited','pass'=>$restrictedPassword], 'fixture_denied');
schemaRejects(fn()=>posEnsureTables($limited, ['tbl_pos_qr_hosts']), 'grant CREATE', 'restricted database account gets safe actionable error');
schemaCheck(schemaTables($pdoTx) === ['sentinel'], 'CREATE denial preserves existing schema and data');
$admin->exec("GRANT CREATE ON fixture_denied.* TO 'schema_limited'@'127.0.0.1'");
$limited = lightemConnect([...$config, 'user'=>'schema_limited','pass'=>$restrictedPassword], 'fixture_denied');
posEnsureTables($limited, ['tbl_pos_qr_hosts']);
schemaCheck(in_array('tbl_pos_qr_hosts', schemaTables($pdoTx), true), 'a new request succeeds after database privilege repair');

echo 'Passed ' . $checks . ' automatic-schema integration checks.' . PHP_EOL;
