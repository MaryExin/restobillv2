<?php
declare(strict_types=1);

// Real SQL checks, limited to the private socket/datadir made by the runner.
// Optional original-SQL oracle requires prior strict parser validation plus a
// newly created schema-only account. It never uses the root import connection.
// Failure output must never contain imported values.
require_once __DIR__ . '/../common/provision.php';
require_once __DIR__ . '/../common/initial-data.php';

$options = getopt('', ['fixture:', 'report:', 'runtime:']);
$fixture = realpath((string)($options['fixture'] ?? ''));
if ($fixture === false || !preg_match('~/lightem-initial-datatest-[A-Za-z0-9_-]+$~', $fixture)) {
    throw new RuntimeException('Use the disposable initial-data fixture runner.');
}
$socket = $fixture . '/mysql.sock';
$connect = static function (array $config, ?string $database = null) use ($socket): PDO {
    return new PDO('mysql:unix_socket=' . $socket . ($database === null ? '' : ';dbname=' . $database) . ';charset=utf8mb4',
        $config['user'], $config['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_STRINGIFY_FETCHES => true]);
};
$admin = $connect(['user' => 'root', 'pass' => '']);
if (rtrim((string)realpath((string)$admin->query('SELECT @@datadir')->fetchColumn()), '/') !== $fixture . '/data'
    || (int)$admin->query('SELECT @@skip_networking')->fetchColumn() !== 1
    || $admin->query('SELECT @@event_scheduler')->fetchColumn() !== 'OFF') {
    throw new RuntimeException('Refusing an installed or network-enabled database.');
}
$checks = 0;
function initialCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $checks++;
    echo 'PASS ' . $label . PHP_EOL;
}
function initialRejects(callable $callback, string $label): Throwable
{
    try { $callback(); } catch (LightemSetupException $error) {
        initialCheck(true, $label);
        return $error;
    }
    throw new RuntimeException('FAIL ' . $label . ': unexpectedly accepted');
}
function initialRowsHash(PDO $pdo, string $table, array $columns): array
{
    $rows = $pdo->query('SELECT ' . implode(',', array_map('lightemIdentifier', $columns))
        . ' FROM ' . lightemIdentifier($table))->fetchAll(PDO::FETCH_NUM);
    $encoded = array_map(static fn(array $row): string => json_encode($row, JSON_THROW_ON_ERROR), $rows);
    sort($encoded, SORT_STRING);
    return ['rows' => count($encoded), 'sha256' => hash('sha256', implode("\n", $encoded))];
}
function initialSnapshot(PDO $pdo): array
{
    $result = [];
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $columns = $pdo->query('SHOW COLUMNS FROM ' . lightemIdentifier($table))->fetchAll(PDO::FETCH_COLUMN);
        $result[$table] = initialRowsHash($pdo, $table, $columns);
        $result[$table]['schemaSha256'] = hash('sha256', (string)$pdo->query('SHOW CREATE TABLE ' . lightemIdentifier($table))->fetch(PDO::FETCH_NUM)[1]);
    }
    ksort($result);
    return $result;
}
function initialWritePayload(string $payload, array $data, array $manifest): array
{
    $contents = json_encode($data, JSON_THROW_ON_ERROR);
    file_put_contents($payload . '/database/initial-data.json', $contents);
    chmod($payload . '/database/initial-data.json', 0600);
    $manifest['initialData'] = ['sha256' => hash('sha256', $contents), 'sourceSha256' => $data['sourceSha256'],
        'tableCount' => $data['tableCount'], 'rowCount' => $data['rowCount']];
    file_put_contents($payload . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    return $manifest;
}

try {
    $root = $fixture . '/backend';
    $payload = $fixture . '/payload';
    $manifest = lightemJson($payload . '/manifest.json');
    $sourcePayloadHash = $manifest['initialData']['sha256'];
    $schemas = lightemSchemaRequirements($payload);
    $data = lightemLoadInitialData($payload, $manifest, $schemas);
    initialCheck(is_array($data) && $data['rowCount'] > 0, 'normalized source rows validate before database provisioning');
    $missingMetadata = $manifest;
    unset($missingMetadata['initialData']);
    initialRejects(fn() => lightemLoadInitialData($payload, $missingMetadata, $schemas), 'unmanifested source data is rejected');
    initialRejects(fn() => lightemLoadInitialData($payload, array_replace($manifest, ['runtimeKind' => 'legacy']), $schemas), 'source data cannot activate in a non-standalone installer');
    $corruptMetadata = $manifest;
    $corruptMetadata['initialData']['sha256'] = str_repeat('0', 64);
    initialRejects(fn() => lightemLoadInitialData($payload, $corruptMetadata, $schemas), 'initial-data file hash mismatch is rejected before writes');
    $corruptMetadata = $manifest;
    $corruptMetadata['initialData']['rowCount']++;
    initialRejects(fn() => lightemLoadInitialData($payload, $corruptMetadata, $schemas), 'initial-data row count mismatch is rejected before writes');
    $noActive = $data;
    foreach ($noActive['tables'] as &$table) {
        if ($table['name'] !== 'tbl_users_global_assignment') continue;
        $status = array_search('status', $table['columns'], true);
        foreach ($table['rows'] as &$row) $row[$status] = 'Inactive';
        unset($row);
    }
    unset($table);
    $inactiveManifest = initialWritePayload($payload, $noActive, $manifest);
    initialRejects(fn() => lightemLoadInitialData($payload, $inactiveManifest, $schemas), 'source without an active POS account is rejected before provisioning');
    $manifest = initialWritePayload($payload, $data, $manifest);
    $sourceByTable = array_column($data['tables'], null, 'name');
    $seams = ['connect' => $connect, 'writeRuntimeSecret' => static fn(string $path, string $contents) => lightemWriteFile($path, $contents, 0600, true)];
    $args = ['root' => $root, 'payload' => $payload, 'credentials' => $fixture . '/initial-access.txt',
        'database-name' => 'initial_fixture_store'];
    $result = lightemProvision($args, $seams);
    initialCheck($result['success'] && $result['mode'] === 'fresh', 'actual fresh provisioning accepts the validated initial-data payload');
    [, $config] = lightemSettings($root);
    $primary = $connect($config, $config['db']);
    $report = $connect($config, $config['report_db']);
    $primary->exec("SET SESSION time_zone='+00:00'");
    $report->exec("SET SESSION time_zone='+00:00'");

    // Independent reference uses only reviewed schema SQL and bound source
    // values. It does not call the runtime data importer under test. FK checks
    // are disabled only here so this oracle does not share its ordering logic.
    $admin->exec('CREATE DATABASE initial_fixture_reference CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
    $reference = $connect(['user' => 'root', 'pass' => ''], 'initial_fixture_reference');
    $reference->exec("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    $reference->exec("SET SESSION time_zone='+00:00'");
    $reference->exec('SET FOREIGN_KEY_CHECKS=0');
    lightemImportSql($reference, $payload . '/database/primary.sql', $schemas['primary']['sha256']);
    $sourceRowCount = 0;
    foreach ($data['tables'] as $table) {
        if (!$table['rows']) continue;
        $statement = $reference->prepare('INSERT INTO ' . lightemIdentifier($table['name']) . ' ('
            . implode(',', array_map('lightemIdentifier', $table['columns'])) . ') VALUES ('
            . implode(',', array_fill(0, count($table['columns']), '?')) . ')');
        foreach ($table['rows'] as $row) {
            foreach ($row as $index => $value) $statement->bindValue($index + 1, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
            $statement->execute();
            if ((int)$reference->query('SHOW COUNT(*) WARNINGS')->fetchColumn() !== 0) {
                throw new RuntimeException('Independent source binding produced a type/date/length warning in ' . $table['name'] . '.');
            }
            $sourceRowCount++;
        }
    }
    $reference->exec('SET FOREIGN_KEY_CHECKS=1');
    initialCheck($sourceRowCount === $data['rowCount'], 'every source row binds into the reviewed schema without SQL warnings');
    $comparison = [];
    foreach ($data['tables'] as $table) {
        if (!$table['rows']) continue;
        $expected = initialRowsHash($reference, $table['name'], $table['columns']);
        $actualPrimary = initialRowsHash($primary, $table['name'], $table['columns']);
        $actualReport = initialRowsHash($report, $table['name'], $table['columns']);
        if ($expected !== $actualPrimary || $expected !== $actualReport) throw new RuntimeException('Source row comparison failed in ' . $table['name'] . '.');
        $comparison[$table['name']] = $expected;
    }
    initialCheck(count($comparison) > 0, 'both databases match independent source row counts and all-column hashes for every populated table');
    $rawSqlVerified = false;
    if (is_file($fixture . '/source-audit.sql')) {
        if (!hash_equals($data['sourceSha256'], hash_file('sha256', $fixture . '/source-audit.sql'))) {
            throw new RuntimeException('Original SQL bytes changed after parser validation.');
        }
        $runtime = realpath((string)($options['runtime'] ?? ''));
        if ($runtime === false || !str_starts_with($runtime, (string)realpath(__DIR__ . '/../cache/standalone-runtime') . '/')) {
            throw new RuntimeException('The restricted original-SQL oracle requires the independent cached runtime.');
        }
        $rawName = 'initial_fixture_raw';
        $rawUser = 'initial_reference';
        $rawPassword = bin2hex(random_bytes(24));
        $admin->exec('CREATE DATABASE ' . lightemIdentifier($rawName) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
        $account = $admin->quote($rawUser) . "@'localhost'";
        $admin->exec('CREATE USER ' . $account . ' IDENTIFIED BY ' . $admin->quote($rawPassword));
        $admin->exec('GRANT SELECT,INSERT,CREATE,ALTER,INDEX,REFERENCES ON ' . lightemIdentifier($rawName) . '.* TO ' . $account);
        $client = $fixture . '/reference-client.cnf';
        lightemWriteFile($client, "[client]\nuser={$rawUser}\npassword={$rawPassword}\nsocket={$socket}\nprotocol=SOCKET\ndefault-character-set=utf8mb4\n", 0600, true);
        $process = proc_open([$runtime . '/bin/mysql', '--defaults-file=' . $client, '--database=' . $rawName, '--binary-mode=1'],
            [0 => ['file', $fixture . '/source-audit.sql', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot launch the restricted original-SQL oracle.');
        stream_get_contents($pipes[1]); stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        unlink($client);
        if ($exit !== 0) throw new RuntimeException('Restricted original-SQL comparison import failed; values withheld.');
        $rawDb = $connect(['user' => $rawUser, 'pass' => $rawPassword], $rawName);
        $rawDb->exec("SET SESSION time_zone='+00:00'");
        foreach ($data['tables'] as $table) {
            if (!$table['rows']) continue;
            if (initialRowsHash($rawDb, $table['name'], $table['columns']) !== $comparison[$table['name']]) {
                throw new RuntimeException('Original SQL literal decoding differs from parsed rows in ' . $table['name'] . '.');
            }
        }
        initialCheck(true, 'MariaDB original SQL decoding matches all source rows in both normalized destinations');
        try { $rawDb->query('SELECT User FROM mysql.user LIMIT 1'); throw new RuntimeException('Reference account can read system accounts.'); }
        catch (PDOException $expected) { initialCheck(true, 'original-SQL reference account has no system-account access'); }
        try { $rawDb->exec('DROP TABLE ' . lightemIdentifier(array_key_first($comparison))); throw new RuntimeException('Reference account has destructive table privileges.'); }
        catch (PDOException $expected) { initialCheck(true, 'original-SQL reference account cannot drop tables'); }
        $rawSqlVerified = true;
    }
    foreach (['primary' => $primary, 'report' => $report] as $kind => $pdo) {
        $counterQuery = $pdo->prepare('SELECT CAST(AUTO_INCREMENT AS CHAR) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        foreach ($data['tableAutoIncrement'] ?? [] as $table => $next) {
            $counterQuery->execute([$table]);
            if ((string)$counterQuery->fetchColumn() !== $next) throw new RuntimeException('Source next-ID mismatch in ' . $kind . ' ' . $table . '.');
        }
        initialCheck(true, $kind . ' preserves every supplied next-ID high watermark, including empty source tables');
    }
    foreach (['primary' => $primary, 'report' => $report] as $kind => $pdo) {
        $total = 0;
        foreach ($schemas[$kind]['tables'] as $table => $_columns) {
            $count = (int)$pdo->query('SELECT COUNT(*) FROM ' . lightemIdentifier($table))->fetchColumn();
            if ($count !== count($sourceByTable[$table]['rows'] ?? [])) throw new RuntimeException('Unexpected added or missing source rows in ' . $kind . ' ' . $table . '.');
            $total += $count;
        }
        initialCheck($total === $data['rowCount'], $kind . ' contains exactly the source rows and no generic store/default/account seeds');
    }
    foreach (['tbl_users_global_assignment', 'tbl_pos_developer_account', 'tbl_refresh_token', 'tbl_system_settings_backup_db'] as $table) {
        if (!isset($sourceByTable[$table]) || !$sourceByTable[$table]['rows']) continue;
        initialCheck(initialRowsHash($primary, $table, $sourceByTable[$table]['columns'])
            === initialRowsHash($reference, $table, $sourceByTable[$table]['columns']), $table . ' values are preserved without replacement');
    }
    $note = (string)file_get_contents($result['loginFile']);
    initialCheck(!preg_match('/^(?:Password|POS password|Developer password): /m', $note), 'existing-account login note does not invent replacement credentials');
    $before = ['primary' => initialSnapshot($primary), 'report' => initialSnapshot($report)];
    $configHashes = [hash_file('sha256', $root . '/.env'), hash_file('sha256', $root . '/api/config.php')];

    // Corrupting the optional seed is intentional: app-only must never load it.
    file_put_contents($payload . '/database/initial-data.json', '{not-valid-initial-data');
    $manifest['buildId'] = 'initial-data-fixture-2';
    file_put_contents($payload . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
    $updated = lightemProvision(['root' => $root, 'payload' => $payload], $seams);
    initialCheck($updated['mode'] === 'updated' && $updated['databasePreserved'], 'existing app-only update bypasses even a corrupted optional initial-data file');
    initialCheck($before === ['primary' => initialSnapshot($primary), 'report' => initialSnapshot($report)]
        && $configHashes === [hash_file('sha256', $root . '/.env'), hash_file('sha256', $root . '/api/config.php')],
        'app-only leaves both complete schemas, all row hashes, and credential files unchanged');
    $resetError = initialRejects(fn() => lightemProvision($args + ['update-mode' => 'reset'], $seams), 'reset dispatch bypasses optional source payload before requiring reset confirmation');
    initialCheck(str_contains(strtolower($resetError->getMessage()), 'confirm'), 'unconfirmed reset reports its own safeguard instead of parsing initial data');
    $manifest = initialWritePayload($payload, $data, $manifest);

    // Fixed reports_database is part of the production contract, so release
    // only our verified disposable fresh databases before the failed-fresh case.
    $primary = $report = null;
    $admin->exec('DROP DATABASE initial_fixture_store');
    $admin->exec('DROP DATABASE reports_database');
    foreach (['.env', 'api/config.php', LIGHTEM_MARKER] as $file) unlink($root . '/' . $file);
    $bad = $data;
    foreach ($bad['tables'] as &$table) {
        if ($table['rows']) { $table['rows'][] = $table['rows'][0]; $bad['rowCount']++; break; }
    }
    unset($table);
    initialWritePayload($payload, $bad, $manifest);
    $accountsBefore = $admin->query('SELECT User,Host FROM mysql.user ORDER BY User,Host')->fetchAll();
    $failure = initialRejects(fn() => lightemProvision(array_replace($args, ['credentials' => $fixture . '/failure-access.txt']), $seams), 'duplicate source primary key fails fresh provisioning without silent merge');
    initialCheck((int)$admin->query("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME IN ('initial_fixture_store','reports_database')")->fetchColumn() === 0,
        'failed fresh import removes only its newly created databases');
    initialCheck($accountsBefore === $admin->query('SELECT User,Host FROM mysql.user ORDER BY User,Host')->fetchAll()
        && !is_file($root . '/.env') && !is_file($root . '/api/config.php') && !is_file($root . '/' . LIGHTEM_MARKER),
        'failed fresh import removes its new account and leaves no published configuration or marker');

    $admin->exec('CREATE DATABASE initial_fixture_validation');
    $validation = $connect(['user' => 'root', 'pass' => ''], 'initial_fixture_validation');
    $required = ['fixture_parent' => ['id', 'label', 'stamp'], 'fixture_child' => ['id', 'parent_id']];
    $resetValidation = static function () use ($validation): void {
        $validation->exec('DROP TABLE IF EXISTS fixture_child');
        $validation->exec('DROP TABLE IF EXISTS fixture_parent');
        $validation->exec('CREATE TABLE fixture_parent (id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,label VARCHAR(5) NOT NULL,stamp DATE NULL) ENGINE=InnoDB');
        $validation->exec('CREATE TABLE fixture_child (id INT PRIMARY KEY,parent_id INT NOT NULL,FOREIGN KEY(parent_id) REFERENCES fixture_parent(id)) ENGINE=InnoDB');
    };
    $small = ['formatVersion' => 1, 'sourceSha256' => str_repeat('c', 64), 'tableCount' => 2, 'rowCount' => 3,
        'tables' => [
            ['name' => 'fixture_child', 'columns' => ['id', 'parent_id'], 'rows' => [['1', '0']]],
            ['name' => 'fixture_parent', 'columns' => ['id', 'label', 'stamp'], 'rows' => [['0', 'abc', null], ['1', 'zero', '0000-00-00']]],
        ]];
    $resetValidation();
    $session = $validation->query('SELECT @@sql_mode,@@time_zone,@@foreign_key_checks')->fetch(PDO::FETCH_NUM);
    lightemImportInitialData($validation, $small, $required);
    initialCheck($validation->query('SELECT id,label,stamp FROM fixture_parent ORDER BY id')->fetchAll(PDO::FETCH_NUM)
        === [['0', 'abc', null], ['1', 'zero', '0000-00-00']], 'bound imports preserve explicit zero IDs, SQL NULL, and permitted legacy zero dates');
    initialCheck((int)$validation->query('SELECT COUNT(*) FROM fixture_child WHERE parent_id=0')->fetchColumn() === 1,
        'foreign-key dependency ordering handles child-before-parent source tables');
    initialCheck($session === $validation->query('SELECT @@sql_mode,@@time_zone,@@foreign_key_checks')->fetch(PDO::FETCH_NUM), 'successful import restores connection modes and keeps foreign-key checks enabled');
    $existing = initialSnapshot($validation);
    initialRejects(fn() => lightemImportInitialData($validation, $small, $required), 'import rejects nonempty target tables');
    initialCheck($existing === initialSnapshot($validation), 'nonempty-target rejection preserves every existing row');
    foreach (['date' => ['1', 'safe', '2026-02-30'], 'length' => ['1', 'too-long', null],
        'number' => ['not-a-number', 'safe', null], 'null' => ['1', null, null]] as $kind => $row) {
        $resetValidation();
        $invalid = $small;
        $invalid['tables'][0]['rows'] = [];
        $invalid['tables'][1]['rows'] = [$row];
        $invalid['rowCount'] = 1;
        $error = initialRejects(fn() => lightemImportInitialData($validation, $invalid, $required), 'strict import rejects invalid ' . $kind . ' instead of silently coercing source values');
        foreach (['2026-02-30', 'too-long', 'not-a-number'] as $privateValue) {
            if (str_contains($error->getMessage(), $privateValue)) throw new RuntimeException('Import failure exposed a bound field value.');
        }
        initialCheck($session === $validation->query('SELECT @@sql_mode,@@time_zone,@@foreign_key_checks')->fetch(PDO::FETCH_NUM), 'failed ' . $kind . ' import restores connection modes');
        initialCheck((int)$validation->query('SELECT COUNT(*) FROM fixture_parent')->fetchColumn() === 0,
            'failed ' . $kind . ' import leaves no partial source rows');
    }
    $resetValidation();
    $orphan = $small;
    $orphan['tables'][0]['rows'] = [['1', '999']];
    initialRejects(fn() => lightemImportInitialData($validation, $orphan, $required), 'orphan foreign keys reject without disabling referential checks or repairing source data');
    initialCheck((int)$validation->query('SELECT @@foreign_key_checks')->fetchColumn() === 1, 'foreign-key rejection leaves enforcement enabled');
    initialCheck((int)$validation->query('SELECT COUNT(*) FROM fixture_parent')->fetchColumn() === 0, 'orphan rejection rolls back parents inserted earlier in the same import');
    $resetValidation();
    $wrongCounter = $small;
    $wrongCounter['tableAutoIncrement'] = ['fixture_child' => '15'];
    initialRejects(fn() => lightemImportInitialData($validation, $wrongCounter, $required), 'next-ID metadata for a non-auto-increment table is rejected before import');
    initialCheck((int)$validation->query('SELECT COUNT(*) FROM fixture_parent')->fetchColumn() === 0, 'invalid next-ID metadata leaves target tables empty');
    if (isset($options['report'])) {
        file_put_contents($options['report'], json_encode(['result' => 'passed', 'checks' => $checks,
            'sourceSha256' => $data['sourceSha256'], 'sourceRows' => $data['rowCount'], 'sourceTables' => $data['tableCount'],
            'initialDataSha256' => $sourcePayloadHash, 'autoIncrementTables' => count($data['tableAutoIncrement'] ?? []),
            'populatedTables' => count($comparison), 'bothDatabasesMatchSource' => true, 'tables' => $comparison,
            'originalSqlDecodingVerifiedWithRestrictedAccount' => $rawSqlVerified,
            'isolatedSocketOnly' => true, 'existingUpdatePreserved' => true, 'strictValidationPassed' => true], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
    }
    echo 'Initial-data integration: ' . $checks . ' checks passed.' . PHP_EOL;
} catch (Throwable $error) {
    // PDO exception text may contain a source value. Only our own sanitized
    // diagnostic labels and the runtime's deliberately safe errors may print.
    $message = $error instanceof PDOException ? 'Database check failed (SQLSTATE ' . $error->getCode() . '; values withheld).' : $error->getMessage();
    fwrite(STDERR, $message . PHP_EOL);
    exit(1);
}
