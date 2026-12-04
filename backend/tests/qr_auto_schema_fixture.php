<?php
declare(strict_types=1);

set_exception_handler(static function (Throwable $error): void {
    global $password, $secret, $adminConfig;
    $message = $error->getMessage();
    foreach ([$password ?? '', $secret ?? '', $adminConfig['pass'] ?? ''] as $privateValue) {
        if ($privateValue !== '') $message = str_replace($privateValue, '[redacted]', $message);
    }
    fwrite(STDERR, 'QR fixture: ' . $message . PHP_EOL);
    exit(1);
});

// Used only by run_qr_auto_schema_test.py against its private disposable server.
require_once __DIR__ . '/../../installer/common/provision.php';
require_once __DIR__ . '/../../installer/common/database-admin.php';
$options = getopt('', ['fixture:', 'port:', 'mode:']);
$fixture = realpath((string)($options['fixture'] ?? ''));
if (!$fixture || !preg_match('~/restobill-qr-schema-[A-Za-z0-9_-]+$~', $fixture)) {
    throw new RuntimeException('A disposable QR schema fixture is required.');
}
$port = lightemDatabasePort($options['port'] ?? 0);
$adminConfig = ['host' => '127.0.0.1', 'port' => $port, 'user' => 'root', 'pass' => lightemReadRootPassword($fixture . '/root.txt')];
$admin = lightemConnect($adminConfig);
lightemVerifyPrivateDatabase($admin, $fixture . '/data', $port);
$database = 'fixture_qr_schema';
$mode = (string)($options['mode'] ?? '');
if ($mode === 'init') {
    $admin->exec('CREATE DATABASE `' . $database . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
}
$pdo = lightemConnect($adminConfig, $database);

function qrSchemaSnapshot(PDO $pdo): array
{
    $snapshot = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        if (str_starts_with($table, 'tbl_pos_qr_') || $table === 'tbl_pos_order_allergy_logs') continue;
        $rows = array_map('serialize', $pdo->query('SELECT * FROM ' . lightemIdentifier($table))->fetchAll(PDO::FETCH_ASSOC));
        sort($rows, SORT_STRING);
        $snapshot[$table] = $rows;
    }
    ksort($snapshot, SORT_STRING);
    return $snapshot;
}

if ($mode === 'init') {
    require_once $fixture . '/http-backend/vendor/autoload.php';
    foreach (['primary.sql', 'bootstrap-permissions.sql'] as $file) {
        $path = __DIR__ . '/../../installer/schema/' . $file;
        lightemImportSql($pdo, $path, hash_file('sha256', $path), $file !== 'primary.sql');
    }
    lightemSeedStore($pdo);
    lightemSeedAdmin($pdo, 'Disposable-only-admin-password');
    $product = ['product_id' => 'QR-FIXTURE-MEAL', 'category_code' => 'GEN', 'unit_code' => '1001',
        'item_name' => 'Disposable fixture meal', 'item_category' => 'Meals', 'status' => 'Active',
        'vatable' => 'Yes', 'isDiscountable' => 'Yes'];
    foreach ($pdo->query('SHOW COLUMNS FROM tbl_inventory_products_masterlist')->fetchAll(PDO::FETCH_ASSOC) as $column) {
        if (array_key_exists($column['Field'], $product) || str_contains($column['Extra'], 'auto_increment')
            || $column['Default'] !== null || $column['Null'] === 'YES') continue;
        $product[$column['Field']] = preg_match('/int|double|float|decimal/', $column['Type']) ? 0 : '';
    }
    lightemInsert($pdo, 'tbl_inventory_products_masterlist', $product);
    lightemInsert($pdo, 'tbl_pricing_details', ['pricing_code' => 'PRICE-LOCAL', 'inv_code' => 'QR-FIXTURE-MEAL',
        'cost_per_uom' => 40, 'srp' => 112, 'deletestatus' => 'Active', 'usertracker' => 'FIXTURE', 'createdtime' => date('Y-m-d H:i:s')]);
    foreach (['tbl_pos_qr_order_items', 'tbl_pos_qr_orders', 'tbl_pos_qr_hosts'] as $table) $pdo->exec('DROP TABLE `' . $table . '`');
    $password = bin2hex(random_bytes(24));
    $admin->exec("CREATE USER 'qr_fixture_app'@'127.0.0.1' IDENTIFIED BY " . $admin->quote($password));
    $admin->exec("GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, REFERENCES ON `fixture\\_qr\\_schema`.* TO 'qr_fixture_app'@'127.0.0.1'");
    $config = array_replace($adminConfig, ['user' => 'qr_fixture_app', 'pass' => $password, 'db' => $database, 'report_db' => $database, 'charset' => 'utf8mb4']);
    $secret = bin2hex(random_bytes(32));
    lightemWriteFile($fixture . '/http-backend/api/config.php', "<?php\nreturn " . var_export($config, true) . ";\n", 0600);
    lightemWriteFile($fixture . '/http-backend/.env', lightemSerializeEnvironment([
        'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string)$port, 'DB_NAME' => $database,
        'DB_USER' => $config['user'], 'DB_PASS' => $password, 'SECRET_KEY' => $secret,
    ]), 0600);
    require_once __DIR__ . '/../src/JWTCodec.php';
    $codec = new JWTCodec($secret);
    lightemWriteFile($fixture . '/http-fixture.json', json_encode([
        'authorized' => $codec->encode(['sub' => '1', 'token_type' => 'access', 'exp' => time() + 600]),
        'inactive' => $codec->encode(['sub' => '999', 'token_type' => 'access', 'exp' => time() + 600]),
    ], JSON_THROW_ON_ERROR), 0600);
    lightemWriteFile($fixture . '/baseline.json', json_encode(qrSchemaSnapshot($pdo), JSON_THROW_ON_ERROR), 0600);
} elseif ($mode === 'drop-orders' || $mode === 'deny-create') {
    $pdo->exec('DROP TABLE IF EXISTS tbl_pos_qr_order_items');
    $pdo->exec('DROP TABLE IF EXISTS tbl_pos_qr_orders');
    if ($mode === 'deny-create') $admin->exec("REVOKE CREATE ON `fixture\\_qr\\_schema`.* FROM 'qr_fixture_app'@'127.0.0.1'");
} elseif ($mode === 'restore-create') {
    $admin->exec("GRANT CREATE ON `fixture\\_qr\\_schema`.* TO 'qr_fixture_app'@'127.0.0.1'");
} elseif ($mode === 'old-column') {
    $pdo->exec('ALTER TABLE tbl_pos_qr_orders DROP COLUMN continuation_order_id');
} elseif ($mode === 'drop-payment-storage') {
    foreach (['tbl_pos_transactions_payments', 'tbl_pos_transactions_other_charges', 'tbl_pos_transactions_customers',
        'tbl_pos_transactions_discounts', 'lkp_loyalty_cs_name', 'tbl_pos_loyalty_discounts'] as $table) {
        if ((int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) throw new RuntimeException('Only empty synthetic payment storage may be removed.');
        $pdo->exec('DROP TABLE `' . $table . '`');
    }
} elseif ($mode === 'drop-qr-transactions') {
    foreach (['tbl_pos_transactions', 'tbl_pos_transactions_payments'] as $table) {
        if ((int)$pdo->query('SELECT COUNT(*) FROM `' . $table . '`')->fetchColumn() !== 0) throw new RuntimeException('Only empty synthetic POS storage may be removed.');
        $pdo->exec('DROP TABLE `' . $table . '`');
    }
} elseif ($mode !== 'inspect') {
    throw new RuntimeException('Unsupported QR fixture operation.');
}
$tables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'tbl_pos_qr_%' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_COLUMN);
$columns = $pdo->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tbl_pos_qr_orders' ORDER BY ORDINAL_POSITION")->fetchAll(PDO::FETCH_COLUMN);
$collations = $pdo->query("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME LIKE 'tbl_pos_qr_%'")->fetchAll(PDO::FETCH_COLUMN);
$baseline = json_decode((string)file_get_contents($fixture . '/baseline.json'), true, 512, JSON_THROW_ON_ERROR);
$hasAllergies = (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='tbl_pos_order_allergy_logs'")->fetchColumn();
echo json_encode(['allergy_logs' => $hasAllergies ? (int)$pdo->query('SELECT COUNT(*) FROM tbl_pos_order_allergy_logs')->fetchColumn() : null, 'tables' => $tables, 'columns' => $columns, 'collations' => $collations,
    'ordinary_rows_unchanged' => qrSchemaSnapshot($pdo) === $baseline,
    'payment_storage_ready' => (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('tbl_pos_transactions_payments','tbl_pos_transactions_other_charges','tbl_pos_transactions_customers','tbl_pos_transactions_discounts','lkp_loyalty_cs_name','tbl_pos_loyalty_discounts')")->fetchColumn() === 6,
    'orders' => in_array('tbl_pos_qr_orders', $tables, true) ? (int)$pdo->query('SELECT COUNT(*) FROM tbl_pos_qr_orders')->fetchColumn() : null,
], JSON_THROW_ON_ERROR) . PHP_EOL;
