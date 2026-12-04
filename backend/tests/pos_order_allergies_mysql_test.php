<?php
declare(strict_types=1);
require_once __DIR__ . '/../api/pos_auto_schema.php';
require_once __DIR__ . '/../src/PosOrderAllergies.php';
require_once __DIR__ . '/../../installer/common/provision.php';
require_once __DIR__ . '/../../installer/common/database-admin.php';

$options = getopt('', ['fixture:', 'port:']);
$fixture = realpath((string)($options['fixture'] ?? ''));
if (!$fixture || !preg_match('~/restobill-schema-helper-[A-Za-z0-9_-]+$~', $fixture)) throw new RuntimeException('Disposable fixture required.');
$port = lightemDatabasePort($options['port'] ?? 0);
$config = ['host'=>'127.0.0.1', 'port'=>$port, 'user'=>'root', 'pass'=>lightemReadRootPassword($fixture . '/root.txt')];
$admin = lightemConnect($config);
lightemVerifyPrivateDatabase($admin, $fixture . '/data', $port);
$admin->exec('CREATE DATABASE fixture_allergies CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
$db = lightemConnect($config, 'fixture_allergies');
date_default_timezone_set('Asia/Manila');
$checks = 0;
function allergyCheck(bool $value, string $message): void {
    global $checks;
    if (!$value) throw new RuntimeException($message);
    ++$checks;
}
$category = 'C'; $unit = 'U'; $transaction = '1000000001';
$current = fn() => PosOrderAllergies::current($db, $category, $unit, $transaction);
$count = fn() => (int)$db->query('SELECT COUNT(*) FROM tbl_pos_order_allergy_logs')->fetchColumn();
posEnsureTables($db, [PosOrderAllergies::TABLE]);
allergyCheck($current() === '', 'Automatic create starts with no allergy declaration.');
$db->beginTransaction();
PosOrderAllergies::savePos($db, $category, $unit, $transaction, ['allergy_notes' => 'Peanuts'], 'staff');
$db->commit();
allergyCheck($current() === 'Peanuts' && $count() === 1, 'POS creation saves one scoped allergy event.');
allergyCheck(PosOrderAllergies::current($db, 'OTHER', $unit, $transaction) === '', 'Transaction number alone never exposes another branch allergy.');
posEnsureTables($db, [PosOrderAllergies::TABLE]);
allergyCheck($count() === 1, 'Repeated automatic preparation preserves allergy history.');
PosOrderAllergies::savePos($db, $category, $unit, $transaction, [], 'staff');
PosOrderAllergies::savePos($db, $category, $unit, $transaction, ['allergy_notes' => 'Peanuts'], 'staff');
allergyCheck($count() === 1, 'Legacy omission and unchanged values do not duplicate or erase notes.');
$order = '61a23729-38ca-4779-9c1f-bcab36be6b51';
$db->beginTransaction();
PosOrderAllergies::submitQr($db, $category, $unit, $order, "Shellfish\nSevere", 'Guest');
$db->commit();
allergyCheck($current() === 'Peanuts' && PosOrderAllergies::qr($db, $category, $unit, $order) === "Shellfish\nSevere", 'Pending QR declaration stays separate from current POS allergies.');
$db->beginTransaction();
PosOrderAllergies::acceptQr($db, $category, $unit, $order, $transaction, 'staff');
$db->commit();
allergyCheck($current() === "Peanuts\n\nShellfish\nSevere" && $count() === 3, 'Acceptance accumulates QR allergies without losing existing notes.');
allergyCheck((string)$db->query("SELECT transaction_id FROM tbl_pos_order_allergy_logs WHERE event_type='submission'")->fetchColumn() === $transaction, 'QR submission is linked to accepted transaction.');
PosOrderAllergies::acceptQr($db, $category, $unit, $order, $transaction, 'staff');
allergyCheck($count() === 3, 'Repeated acceptance does not duplicate the current event.');
$before = $current();
$db->beginTransaction();
try {
    PosOrderAllergies::savePos($db, $category, $unit, $transaction, ['allergy_notes' => 'Milk', 'original_allergy_notes' => 'Peanuts'], 'staff');
    throw new RuntimeException('Stale POS edits must be rejected.');
} catch (RuntimeException $error) {
    allergyCheck($error->getCode() === 409, 'Concurrent QR allergies cannot be overwritten by an old POS edit.');
    $db->rollBack();
}
allergyCheck($current() === $before && $count() === 3, 'Rejected stale edit preserves all allergy history.');
$db->beginTransaction();
PosOrderAllergies::savePos($db, $category, $unit, $transaction, ['allergy_notes' => 'Milk'], 'staff');
$db->rollBack();
allergyCheck($current() === $before && $count() === 3, 'Order transaction rollback removes the allergy write too.');
$mysqli = new mysqli('127.0.0.1', 'root', $config['pass'], 'fixture_allergies', $port);
$mysqli->set_charset('utf8mb4');
posEnsureTables($mysqli, [PosOrderAllergies::TABLE]);
$mysqli->begin_transaction();
PosOrderAllergies::savePos($mysqli, $category, $unit, $transaction, ['allergy_notes' => null, 'original_allergy_notes' => $before], 'staff');
$mysqli->commit();
allergyCheck($current() === '' && $count() === 4, 'mysqli POS clear appends history and clears only the active snapshot.');
allergyCheck((int)$db->query("SELECT COUNT(*) FROM tbl_pos_order_allergy_logs WHERE allergy_notes IS NULL")->fetchColumn() === 1, 'Clears are stored as nullable notes.');
$mysqli->begin_transaction();
PosOrderAllergies::savePos($mysqli, $category, $unit, $transaction, ['allergy_notes' => 'Lait 🥛'], 'staff');
$mysqli->rollback();
allergyCheck($current() === '' && $count() === 4, 'mysqli order rollback also removes allergy event.');
PosOrderAllergies::submitQr($db, $category, $unit, '61a23729-38ca-4779-9c1f-bcab36be6b52', str_repeat('a', 1000), 'Guest');
PosOrderAllergies::acceptQr($db, $category, $unit, '61a23729-38ca-4779-9c1f-bcab36be6b52', $transaction, 'staff');
PosOrderAllergies::submitQr($db, $category, $unit, '61a23729-38ca-4779-9c1f-bcab36be6b53', str_repeat('b', 1000), 'Guest');
PosOrderAllergies::acceptQr($db, $category, $unit, '61a23729-38ca-4779-9c1f-bcab36be6b53', $transaction, 'staff');
allergyCheck(strlen($current()) === 2002, 'Accumulated declarations are never truncated to the per-input limit.');
allergyCheck(strlen(PosOrderAllergies::savePos($mysqli, $category, $unit, $transaction, [], 'staff')) === 2002, 'Unchanged large aggregate survives legacy POS updates.');
$mysqli->close();
echo "Passed {$checks} isolated allergy log checks.\n";

// Reuse the complete QR gateway/acceptance suite against this same private server.
$qrProcess = proc_open([PHP_BINARY, '-n', __DIR__ . '/qr_order_mysql_integration_test.php'],
    [0 => ['file', '/dev/null', 'r'], 1 => STDOUT, 2 => STDERR], $pipes, null,
    array_merge(getenv(), ['QR_TEST_SOURCE_DB' => 'fixture_primary', 'QR_TEST_PORT' => (string)$port,
        'QR_TEST_USER' => 'root', 'QR_TEST_PASSWORD' => $config['pass']]));
if (!is_resource($qrProcess) || proc_close($qrProcess) !== 0) throw new RuntimeException('Isolated QR acceptance regression failed.');
