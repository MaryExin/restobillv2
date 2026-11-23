<?php
declare(strict_types=1);

// This integration suite refuses installed services and real store data.
// Run through installer/runtime/smoke-reset.py, which denies XAMPP access.
require_once __DIR__ . '/../common/reset.php';

$options = getopt('', ['fixture:', 'port:', 'runtime:']);
$fixture = realpath((string)($options['fixture'] ?? ''));
$runtime = realpath((string)($options['runtime'] ?? ''));
if ($fixture === false || !preg_match('~/lightem-standalone-resettest-[A-Za-z0-9_-]+$~', $fixture)
    || $runtime === false || str_contains($runtime, '/Applications/XAMPP')) {
    throw new RuntimeException('A disposable reset fixture and independent runtime are required.');
}
$port = lightemDatabasePort($options['port'] ?? 0);
$adminConfig = ['host' => '127.0.0.1', 'port' => $port, 'user' => 'root', 'pass' => lightemReadRootPassword($fixture . '/root.txt')];
$admin = lightemConnect($adminConfig);
lightemVerifyPrivateDatabase($admin, $fixture . '/data', $port);
if ((int)$admin->query("SELECT @@event_scheduler <> 'OFF'")->fetchColumn() !== 0) throw new RuntimeException('Fixture event scheduler must be disabled.');

$checks = 0;
function resetCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $checks++;
    echo 'PASS ' . $label . PHP_EOL;
}
function resetRejects(callable $callback, string $fragment, string $label): Throwable {
    try { $callback(); } catch (Throwable $error) {
        resetCheck(str_contains($error->getMessage(), $fragment), $label . ' [' . $error->getMessage() . ']');
        return $error;
    }
    throw new RuntimeException('FAIL ' . $label . ': request unexpectedly succeeded');
}
function resetCopyTree(string $source, string $target): void {
    if (!is_dir($target)) mkdir($target, 0700, true);
    foreach (new DirectoryIterator($source) as $entry) {
        if ($entry->isDot()) continue;
        $destination = $target . '/' . $entry->getFilename();
        if ($entry->isDir()) resetCopyTree($entry->getPathname(), $destination);
        else copy($entry->getPathname(), $destination);
    }
}
function resetPrivateCredential(string $path, string $label): string {
    preg_match('/^' . preg_quote($label, '/') . ': (.+)$/m', (string)file_get_contents($path), $match);
    return $match[1] ?? '';
}
function resetDeveloperRecord(array $config): array {
    $row = lightemConnect($config, $config['db'])->query('SELECT * FROM tbl_pos_developer_account WHERE singleton_id=1')->fetch(PDO::FETCH_ASSOC);
    return is_array($row) ? $row : [];
}
function resetActualDeveloperAuth(string $root, string $credentials, string $label): void {
    $process = proc_open([PHP_BINARY, '-n', __DIR__ . '/developer-auth.fixture.php', '--root', $root, '--credentials', $credentials],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot launch isolated developer authentication fixture.');
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]); // Do not expose credential-file contents through diagnostic output.
    fclose($pipes[1]); fclose($pipes[2]);
    $exit = proc_close($process);
    $checks = json_decode($output, true);
    resetCheck($exit === 0 && is_array($checks) && count($checks) >= 12
        && array_filter($checks, static fn($value): bool => $value !== true) === [],
        $label . ' passes real backend developer authentication and role isolation checks');
}

$backend = $fixture . '/backend';
$payload = $fixture . '/payload';
$runtimeGroup = posix_getgrgid(posix_getegid())['name'];
$writeSecret = static fn(string $path, string $contents) => lightemWriteFile($path, $contents, 0600);
$seams = ['writeRuntimeSecret' => $writeSecret, 'resetPort' => $port];
mkdir($fixture . '/initial-backups', 0700);
$initial = lightemProvision([
    'root' => $backend, 'payload' => $payload, 'credentials' => $fixture . '/initial-access.txt',
    'bootstrap-password-file' => $fixture . '/root.txt', 'database-port' => $port,
    'database-name' => 'fixture_custom_store', 'mysqldump-path' => $runtime . '/bin/mysqldump',
    'backup-dir' => $fixture . '/initial-backups',
    'runtime-group' => $runtimeGroup,
], $seams);
[$originalEnv, $originalConfig] = lightemSettings($backend);
$primary = lightemConnect($originalConfig, $originalConfig['db']);
$report = lightemConnect($originalConfig, $originalConfig['report_db']);
$primary->exec('CREATE TABLE reset_fixture_primary (id INT PRIMARY KEY, label TEXT, raw_value VARBINARY(255) NULL, amount DECIMAL(12,2) NULL)');
$primary->prepare('INSERT INTO reset_fixture_primary VALUES (?, ?, ?, ?)')->execute([1, "Synthetic only; quote' and newline\n", "\0fixture\xff", '12.34']);
$primary->exec('INSERT INTO reset_fixture_primary VALUES (2,NULL,NULL,NULL)');
$primary->exec("INSERT INTO tbl_pos_product_groups (build_code,scope_key,enabled,group_name,size_name,variant_name) VALUES ('fixture_group','fixture',1,'Fixture product','Large','Original')");
$report->exec('CREATE TABLE reset_fixture_report (label VARCHAR(100), amount DECIMAL(12,2) NULL) ENGINE=MyISAM');
$report->exec("INSERT INTO reset_fixture_report VALUES ('synthetic report history',12.34),('duplicate',NULL),('duplicate',NULL)");
$primary->exec('CREATE VIEW reset_fixture_view AS SELECT id,label FROM reset_fixture_primary');
$primary->exec("CREATE TRIGGER reset_fixture_trigger BEFORE INSERT ON reset_fixture_primary FOR EACH ROW SET NEW.amount=COALESCE(NEW.amount,0)");
$primary->exec('CREATE PROCEDURE reset_fixture_procedure() SELECT COUNT(*) FROM reset_fixture_primary');
$report->exec("CREATE EVENT reset_fixture_event ON SCHEDULE EVERY 1 DAY DISABLE DO INSERT INTO reset_fixture_report VALUES ('event',1)");
$allowedDefiners = ['root@localhost', 'root@127.0.0.1', $originalConfig['user'] . '@localhost', $originalConfig['user'] . '@127.0.0.1'];
$snapshot = static function () use ($originalConfig, $allowedDefiners): array {
    $result = [];
    foreach (['primary' => $originalConfig['db'], 'report' => $originalConfig['report_db']] as $kind => $name) {
        $result[$kind] = lightemResetInventory(lightemConnect($originalConfig, $name), $name, $allowedDefiners);
    }
    return $result;
};
$originalInventory = $snapshot();
$originalAdminHash = $primary->query("SELECT password FROM tbl_users_global_assignment WHERE email='admin'")->fetchColumn();
$originalDeveloper = resetDeveloperRecord($originalConfig);
$originalDeveloperPassword = resetPrivateCredential($initial['credentialsFile'], 'Developer password');
resetCheck(count($originalDeveloper) > 0 && (int)$originalDeveloper['is_enabled'] === 1
    && (int)$originalDeveloper['credential_version'] === 1 && $originalDeveloper['username'] === 'developer'
    && $originalDeveloperPassword !== '' && password_verify($originalDeveloperPassword, $originalDeveloper['password_hash']),
    'fresh fixture has a separately enabled developer identity matching its protected credential');
resetCheck((int)$report->query('SELECT COUNT(*) FROM tbl_pos_developer_account')->fetchColumn() === 0,
    'fresh report database has no developer login');
$primary = $report = null; // Production reset requires all POS/backend sessions closed.

$case = static function (string $name) use ($fixture, $backend, $payload, $runtime, $port, $runtimeGroup, $originalConfig): array {
    $root = $fixture . '/case-' . $name;
    mkdir($root, 0700);
    foreach (['api', 'src'] as $part) resetCopyTree($backend . '/' . $part, $root . '/' . $part);
    mkdir($root . '/vendor', 0700);
    file_put_contents($root . '/vendor/autoload.php', '<?php require_once ' . var_export($backend . '/vendor/autoload.php', true) . ';');
    foreach (['.env', LIGHTEM_MARKER] as $file) copy($backend . '/' . $file, $root . '/' . $file);
    chmod($root . '/.env', 0640);
    chmod($root . '/api/config.php', 0640);
    $backups = $fixture . '/backups-' . $name;
    mkdir($backups, 0700);
    return [
        'root' => $root, 'payload' => $payload, 'credentials' => $fixture . '/' . $name . '-access.txt',
        'bootstrap-password-file' => $fixture . '/root.txt', 'database-port' => $port,
        'data-dir' => $fixture . '/data', 'mysqldump-path' => $runtime . '/bin/mysqldump',
        'mysql-path' => $runtime . '/bin/mysql', 'backup-dir' => $backups,
        'runtime-group' => $runtimeGroup,
        'database-name' => $originalConfig['db'],
        'update-mode' => 'reset', 'confirm-reset' => true,
    ];
};
$receipt = static fn(array $args): array => json_decode((string)file_get_contents($args['root'] . '/.lightem-reset.json'), true, 512, JSON_THROW_ON_ERROR);

// Explicit confirmation is required before even exporting or staging a reset.
$unconfirmed = $case('unconfirmed');
unset($unconfirmed['confirm-reset']);
resetRejects(fn() => lightemProvision($unconfirmed, $seams), 'confirm', 'reset without explicit confirmation is rejected');
resetCheck($snapshot() === $originalInventory, 'unconfirmed reset preserves both database inventories');

// Existing-install default must remain strictly free of DDL/DML/account grants.
class ResetReadOnlyConnection extends PDO {
    public static int $reads = 0;
    private function checkRead(string $sql): void {
        if (!preg_match('/\A\s*(?:SELECT|SHOW)\s/i', $sql)) throw new RuntimeException('App-only attempted a database mutation.');
        self::$reads++;
    }
    public function prepare(string $query, array $options = []): PDOStatement|false { $this->checkRead($query); return parent::prepare($query, $options); }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false {
        $this->checkRead($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$args);
    }
    public function exec(string $statement): int|false { throw new RuntimeException('App-only attempted exec SQL.'); }
}
$readonly = static function (array $config, ?string $database = null): PDO {
    return new ResetReadOnlyConnection('mysql:host=' . $config['host'] . ';port=' . $config['port']
        . ($database === null ? '' : ';dbname=' . $database) . ';charset=utf8mb4', $config['user'], $config['pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
};
$appOnly = $case('app-only');
unset($appOnly['update-mode'], $appOnly['confirm-reset']);
$appOnlyEnvHash = hash_file('sha256', $appOnly['root'] . '/.env');
$appOnlyConfigHash = hash_file('sha256', $appOnly['root'] . '/api/config.php');
$updated = lightemProvision($appOnly, array_replace($seams, ['connect' => $readonly]));
resetCheck($updated['databasePreserved'] && $updated['updateMode'] === 'app-only' && ResetReadOnlyConnection::$reads > 0, 'default app/backend-only update issues only read queries');
resetCheck(hash_file('sha256', $appOnly['root'] . '/.env') === $appOnlyEnvHash
    && hash_file('sha256', $appOnly['root'] . '/api/config.php') === $appOnlyConfigHash
    && $snapshot() === $originalInventory, 'app-only preserves settings, credentials and complete database inventories');
resetCheck(resetDeveloperRecord($originalConfig) === $originalDeveloper,
    'app-only preserves the existing developer identity and password hash exactly');

$accountGrants = static function () use ($admin, $originalConfig): array {
    $statement = $admin->prepare('SELECT * FROM mysql.db WHERE User=? ORDER BY Host,Db');
    $statement->execute([$originalConfig['user']]);
    return $statement->fetchAll(PDO::FETCH_ASSOC);
};
$originalGrants = $accountGrants();
$targetCollision = $case('target-collision');
$targetCollision['database-name'] = 'reset_existing_target';
$admin->exec('CREATE DATABASE reset_existing_target');
$admin->exec('CREATE TABLE reset_existing_target.sentinel (id INT PRIMARY KEY)');
$admin->exec('INSERT INTO reset_existing_target.sentinel VALUES (123)');
resetRejects(fn() => lightemProvision($targetCollision, $seams), '', 'reset refuses an already existing different primary database');
resetCheck((int)$admin->query('SELECT id FROM reset_existing_target.sentinel')->fetchColumn() === 123
    && $snapshot() === $originalInventory && $accountGrants() === $originalGrants
    && !is_file($targetCollision['root'] . '/.lightem-reset.json'),
    'target collision preserves unrelated target data, original databases and app grants before reset');
$admin->exec('DROP DATABASE reset_existing_target');

$grantCollision = $case('target-grant-collision');
$grantCollision['database-name'] = 'resetgrantedtarget';
$grantedAccount = $admin->quote($originalConfig['user']) . "@'localhost'";
$admin->exec('GRANT SELECT ON `resetgrantedtarget`.* TO ' . $grantedAccount);
$withExistingTargetGrant = $accountGrants();
resetRejects(fn() => lightemProvision($grantCollision, $seams), '', 'reset refuses a different target with preexisting app-account grants');
resetCheck($accountGrants() === $withExistingTargetGrant && $snapshot() === $originalInventory
    && $admin->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='resetgrantedtarget'")->fetchColumn() === false,
    'grant collision does not create a target or change existing data and grants');
$admin->exec('REVOKE SELECT ON `resetgrantedtarget`.* FROM ' . $grantedAccount);
resetCheck($accountGrants() === $originalGrants, 'grant collision fixture leaves no residual app privileges');

$grantRace = $case('target-grant-race');
$grantRace['database-name'] = 'resetracedtarget';
$grantRaceEnvHash = hash_file('sha256', $grantRace['root'] . '/.env');
$grantRaceConfigHash = hash_file('sha256', $grantRace['root'] . '/api/config.php');
$racedGrants = null;
$grantRaceServices = array_replace($seams, [
    'resetCheckpoint' => static function (string $phase) use ($admin, $grantedAccount, $accountGrants, &$racedGrants): void {
        if ($phase === 'afterStaging') {
            $admin->exec('GRANT SELECT ON `resetracedtarget`.* TO ' . $grantedAccount);
            $racedGrants = $accountGrants();
        }
    },
]);
resetRejects(fn() => lightemProvision($grantRace, $grantRaceServices), 'already has database privileges',
    'reset refuses an unrelated target grant introduced after staging');
resetCheck(is_array($racedGrants) && $racedGrants !== $originalGrants && $accountGrants() === $racedGrants,
    'rejected reset preserves the target grant that was created by another actor');
resetCheck($snapshot() === $originalInventory
    && hash_file('sha256', $grantRace['root'] . '/.env') === $grantRaceEnvHash
    && hash_file('sha256', $grantRace['root'] . '/api/config.php') === $grantRaceConfigHash
    && $admin->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='resetracedtarget'")->fetchColumn() === false
    && ($receipt($grantRace)['targetCreated'] ?? null) === false,
    'post-staging grant rejection preserves both databases and runtime config without claiming the target');
$admin->exec('REVOKE SELECT ON `resetracedtarget`.* FROM ' . $grantedAccount);
resetCheck($accountGrants() === $originalGrants, 'grant race fixture leaves no residual app privileges');

$renamedFailure = $case('renamed-finalize-failure');
$renamedFailure['database-name'] = 'reset_renamed_rollback';
$renamedEnvHash = hash_file('sha256', $renamedFailure['root'] . '/.env');
$renamedConfigHash = hash_file('sha256', $renamedFailure['root'] . '/api/config.php');
resetRejects(fn() => lightemProvision($renamedFailure, array_replace($seams, [
    'resetCheckpoint' => static function (string $phase): void {
        if ($phase === 'beforeFinalize') throw new LightemSetupException('Fixture renamed finalization failure');
    },
])), 'Fixture renamed finalization failure', 'renamed-primary finalization failure is reported');
resetCheck($snapshot() === $originalInventory && $accountGrants() === $originalGrants
    && hash_file('sha256', $renamedFailure['root'] . '/.env') === $renamedEnvHash
    && hash_file('sha256', $renamedFailure['root'] . '/api/config.php') === $renamedConfigHash,
    'renamed-primary rollback restores original database inventories, config, credentials and exact grants');
resetCheck($admin->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='reset_renamed_rollback'")->fetchColumn() === false
    && $receipt($renamedFailure)['phase'] === 'rolled-back',
    'renamed-primary rollback removes only its new owned target and records recovery');

$backupFailure = $case('backup-failure');
resetRejects(fn() => lightemProvision($backupFailure, array_replace($seams, [
    'process' => static function (): void { throw new LightemSetupException('Fixture backup failure'); },
])), 'Fixture backup failure', 'failed backup stops reset');
resetCheck($snapshot() === $originalInventory, 'backup failure makes no changes to either database');

$stagingFailure = $case('staging-failure');
resetRejects(fn() => lightemProvision($stagingFailure, array_replace($seams, [
    'resetCheckpoint' => static function (string $phase): void {
        if ($phase === 'afterStaging') throw new LightemSetupException('Fixture staging failure');
    },
])), 'Fixture staging failure', 'failure after staging is reported');
resetCheck($snapshot() === $originalInventory, 'staging failure leaves both original databases untouched');

$replaceFailure = $case('replace-failure');
$phaseOrder = [];
$replaceServices = array_replace($seams, [
    'resetCheckpoint' => static function (string $phase, array $context = []) use (&$phaseOrder, $replaceFailure, $receipt, $snapshot, $originalInventory): void {
        $phaseOrder[] = $phase;
        if ($phase === 'afterBackup') {
            $record = $receipt($replaceFailure);
            $backup = $context['backupFile'] ?? $record['backupFile'] ?? '';
            resetCheck(is_file($backup) && filesize($backup) > 0 && (fileperms($backup) & 0777) === 0600, 'full reset backup is present and private before replacement');
            $sql = file_get_contents($backup);
            resetCheck(str_contains($sql, 'reset_fixture_primary') && str_contains($sql, 'synthetic report history')
                && str_contains($sql, 'reset_fixture_trigger') && str_contains($sql, 'reset_fixture_procedure')
                && str_contains($sql, 'reset_fixture_event'), 'backup includes both databases, data and stored objects');
            resetCheck($snapshot() === $originalInventory, 'backup checkpoint occurs before any original database mutation');
        }
        if ($phase === 'afterPrimaryReplace') throw new LightemSetupException('Fixture first replacement failure');
    },
]);
resetRejects(fn() => lightemProvision($replaceFailure, $replaceServices), 'Fixture first replacement failure', 'failure after primary replacement is reported');
resetCheck(array_search('afterBackup', $phaseOrder, true) < array_search('afterPrimaryReplace', $phaseOrder, true), 'full backup precedes the first destructive replacement');
resetCheck($snapshot() === $originalInventory, 'replacement failure restores exact primary/report rows, indexes and stored objects');
resetCheck($receipt($replaceFailure)['phase'] === 'rolled-back', 'successful rollback is recorded distinctly from completed reset');
clearstatcache();
resetCheck((fileperms($replaceFailure['root'] . '/.env') & 0777) === 0640 && (fileperms($replaceFailure['root'] . '/api/config.php') & 0777) === 0640, 'rollback retains Apache group read access to runtime settings');

$finalizeFailure = $case('finalize-failure');
$finalizeEnvHash = hash_file('sha256', $finalizeFailure['root'] . '/.env');
$finalizeConfigHash = hash_file('sha256', $finalizeFailure['root'] . '/api/config.php');
resetRejects(fn() => lightemProvision($finalizeFailure, array_replace($seams, [
    'resetCheckpoint' => static function (string $phase): void {
        if ($phase === 'beforeFinalize') throw new LightemSetupException('Fixture finalization failure');
    },
])), 'Fixture finalization failure', 'failure immediately before finalization is reported');
resetCheck($snapshot() === $originalInventory && hash_file('sha256', $finalizeFailure['root'] . '/.env') === $finalizeEnvHash
    && hash_file('sha256', $finalizeFailure['root'] . '/api/config.php') === $finalizeConfigHash, 'finalization failure restores database inventory and original config/JWT');

$restoreFailure = $case('restore-failure');
$failRecovery = false;
$restoreServices = array_replace($seams, [
    'resetCheckpoint' => static function (string $phase) use (&$failRecovery): void {
        if ($phase === 'afterPrimaryReplace') {
            $failRecovery = true;
            throw new LightemSetupException('Fixture replacement before failed restore');
        }
    },
    'process' => static function (array $command, string $diagnostics, ?string $input = null) use (&$failRecovery): void {
        if ($failRecovery && $input !== null) throw new LightemSetupException('Fixture restore process failure');
        lightemMigrationProcess($command, $diagnostics, $input);
    },
]);
resetRejects(fn() => lightemProvision($restoreFailure, $restoreServices), '', 'failed rollback reports an error instead of marking reset successful');
$pendingReceipt = $receipt($restoreFailure);
resetCheck($pendingReceipt['phase'] === 'recovery-required' && is_file($pendingReceipt['backupFile']), 'failed restore retains the original backup and recovery-required journal');
$blockedAppOnly = $restoreFailure;
unset($blockedAppOnly['update-mode'], $blockedAppOnly['confirm-reset']);
resetRejects(fn() => lightemProvision($blockedAppOnly, $seams), '', 'app-only update cannot activate an incomplete reset');
$differentData = $fixture . '/unrelated-data';
mkdir($differentData, 0700);
$pendingHash = hash_file('sha256', $restoreFailure['root'] . '/.lightem-reset.json');
resetRejects(fn() => lightemProvision(array_replace($restoreFailure, ['data-dir' => $differentData]), $seams),
    'another private database', 'pending recovery refuses another data directory');
resetCheck(hash_file('sha256', $restoreFailure['root'] . '/.lightem-reset.json') === $pendingHash,
    'wrong-directory recovery leaves the original receipt unchanged');
$backupBytes = file_get_contents($pendingReceipt['backupFile']);
$partialInventory = $snapshot();
file_put_contents($pendingReceipt['backupFile'], $backupBytes . "\n-- changed fixture backup\n");
resetRejects(fn() => lightemProvision($restoreFailure, $seams), 'backup integrity failed', 'recovery refuses a backup whose checksum changed');
resetCheck($snapshot() === $partialInventory, 'unverified backup is rejected before further database replacement');
file_put_contents($pendingReceipt['backupFile'], $backupBytes);
$retryPhases = [];
$retryServices = array_replace($seams, [
    'resetCheckpoint' => static function (string $phase) use (&$retryPhases): void { $retryPhases[] = $phase; },
]);
resetRejects(fn() => lightemProvision($restoreFailure, $retryServices), '', 'retry after failed restore recovers the original installation and asks for a new reset attempt');
resetCheck($snapshot() === $originalInventory && $receipt($restoreFailure)['phase'] === 'rolled-back', 'recovery retry restores both original databases exactly');
resetCheck(!in_array('afterPrimaryReplace', $retryPhases, true), 'recovery retry never starts a new destructive reset');

$success = $case('success');
$configHash = hash_file('sha256', $success['root'] . '/api/config.php');
$successPhases = [];
$result = lightemProvision($success, array_replace($seams, [
    'resetCheckpoint' => static function (string $phase) use (&$successPhases): void { $successPhases[] = $phase; },
]));
resetCheck($result['mode'] === 'reset' && $result['databaseReset'] === true && $receipt($success)['phase'] === 'committed', 'successful reset commits only after both fresh databases are verified');
[$newEnv, $newConfig] = lightemSettings($success['root']);
clearstatcache();
resetCheck((fileperms($success['root'] . '/.env') & 0777) === 0640 && (fileperms($success['root'] . '/api/config.php') & 0777) === 0640, 'successful reset retains Apache group read access to runtime settings');
resetCheck($newConfig['db'] === $originalConfig['db'] && $newConfig['report_db'] === $originalConfig['report_db']
    && hash_file('sha256', $success['root'] . '/api/config.php') === $configHash, 'reset retains both existing database names and exact database configuration');
$withoutSigningKey = static function (array $env): array { unset($env['SECRET_KEY']); return $env; };
resetCheck($newEnv['SECRET_KEY'] !== $originalEnv['SECRET_KEY'] && strlen($newEnv['SECRET_KEY']) >= 64
    && $withoutSigningKey($newEnv) === $withoutSigningKey($originalEnv), 'reset rotates the signing key while preserving unrelated environment settings');
$freshPrimary = lightemConnect($newConfig, $newConfig['db']);
$freshReport = lightemConnect($newConfig, $newConfig['report_db']);
foreach ([$freshPrimary, $freshReport] as $index => $connection) {
    resetCheck((int)$connection->query('SELECT COUNT(*) FROM tbl_pos_tables')->fetchColumn() === 5
        && (int)$connection->query('SELECT COUNT(*) FROM tbl_pos_transactions')->fetchColumn() === 0
        && (int)$connection->query('SELECT COUNT(*) FROM tbl_pos_product_groups')->fetchColumn() === 0,
        ($index === 0 ? 'primary' : 'report') . ' resets to empty transactions/products and five generic tables');
}
$login = (string)file_get_contents($result['loginFile']);
preg_match('/^Password: (.+)$/m', $login, $passwordMatch);
$newPassword = $passwordMatch[1] ?? '';
$newAdminHash = $freshPrimary->query("SELECT password FROM tbl_users_global_assignment WHERE email='admin'")->fetchColumn();
resetCheck($newPassword !== '' && is_string($newAdminHash) && $newAdminHash !== $originalAdminHash
    && password_verify($newPassword, $newAdminHash), 'new administrator login matches the fresh primary database');
resetCheck((int)$freshReport->query('SELECT COUNT(*) FROM tbl_users_global_assignment')->fetchColumn() === 0,
    'report database receives no copied or generated administrator account');
$newDeveloper = resetDeveloperRecord($newConfig);
$newDeveloperPassword = resetPrivateCredential($result['credentialsFile'], 'Developer password');
resetCheck($newDeveloperPassword !== '' && $newDeveloperPassword !== $originalDeveloperPassword
    && $newDeveloperPassword !== $newPassword && $newDeveloper['password_hash'] !== $originalDeveloper['password_hash']
    && password_verify($newDeveloperPassword, $newDeveloper['password_hash'])
    && !password_verify($newPassword, $newDeveloper['password_hash']),
    'reset generates an independent new developer password without reusing either previous or admin credentials');
resetCheck($newDeveloper['username'] === 'developer' && (int)$newDeveloper['singleton_id'] === 1
    && (int)$newDeveloper['is_enabled'] === 1 && (int)$newDeveloper['credential_version'] === 1
    && (int)$newDeveloper['subject_id'] >= 1 && (int)$newDeveloper['subject_id'] <= 2147483647
    && (int)$freshPrimary->query('SELECT COUNT(*) FROM tbl_pos_developer_account')->fetchColumn() === 1
    && (int)$freshReport->query('SELECT COUNT(*) FROM tbl_pos_developer_account')->fetchColumn() === 0,
    'reset creates exactly one enabled developer singleton only in primary with a valid integer subject');
$normalDeveloper = $freshPrimary->prepare('SELECT COUNT(*) FROM tbl_users_global_assignment WHERE uuid=? OR LOWER(TRIM(email))=?');
$normalDeveloper->execute([(string)$newDeveloper['subject_id'], 'developer']);
resetCheck((int)$normalDeveloper->fetchColumn() === 0,
    'developer identity has no ordinary User Accounts row or subject collision');
$normalDeveloper = null;
resetCheck(is_file($result['backupFile']) && (fileperms($result['backupFile']) & 0777) === 0600
    && (fileperms($result['credentialsFile']) & 0777) === 0600 && (fileperms($result['loginFile']) & 0777) === 0600,
    'completed reset retains private backups and private new login/recovery files');
resetCheck(!str_contains(json_encode($result), $newPassword) && !str_contains(json_encode($result), $newEnv['SECRET_KEY'])
    && !str_contains($login, $newConfig['pass']), 'reset output and desktop login note do not expose database or signing secrets');
resetCheck(str_contains($login, $result['credentialsFile']) && !str_contains($login, $newDeveloperPassword)
    && !str_contains(json_encode($result), $newDeveloperPassword)
    && !str_contains((string)file_get_contents($success['root'] . '/.lightem-reset.json'), $newDeveloperPassword),
    'desktop note points to protected developer credentials without leaking them into public output or the reset journal');
resetActualDeveloperAuth($success['root'], $result['credentialsFile'], 'Same-name reset');

// A retry after commit must not reset newly entered sales or generate another
// login, even if a platform installer failed after PHP completed successfully.
$freshPrimary->exec("CREATE TABLE reset_after_commit (id INT PRIMARY KEY, label VARCHAR(80))");
$freshPrimary->exec("INSERT INTO reset_after_commit VALUES (1,'new synthetic order after successful reset')");
$loginHash = hash_file('sha256', $result['loginFile']);
$credentialsHash = hash_file('sha256', $result['credentialsFile']);
$envHash = hash_file('sha256', $success['root'] . '/.env');
$receiptHash = hash_file('sha256', $success['root'] . '/.lightem-reset.json');
$retry = lightemProvision($success + ['resume-reset' => true], array_replace($seams, [
    'process' => static function (): void { throw new RuntimeException('Committed retry must not export/import again.'); },
    'resetCheckpoint' => static function (): void { throw new RuntimeException('Committed retry must not reset again.'); },
]));
resetCheck($retry['credentialsFile'] === $result['credentialsFile'] && $retry['loginFile'] === $result['loginFile']
    && $retry['backupFile'] === $result['backupFile'] && hash_file('sha256', $result['loginFile']) === $loginHash
    && hash_file('sha256', $success['root'] . '/.env') === $envHash
    && hash_file('sha256', $success['root'] . '/.lightem-reset.json') === $receiptHash,
    'committed retry reuses the same credentials, backup and receipt without rotating secrets');
resetCheck($freshPrimary->query('SELECT label FROM reset_after_commit WHERE id=1')->fetchColumn() === 'new synthetic order after successful reset',
    'committed retry preserves data added after reset');
resetCheck(resetDeveloperRecord($newConfig) === $newDeveloper && hash_file('sha256', $result['credentialsFile']) === $credentialsHash,
    'committed retry preserves the same developer account and protected developer password');

lightemFinishReset($success['root'], 'reset-fixture-1');
resetCheck($receipt($success)['phase'] === 'completed', 'platform acknowledgment records completion after its remaining installation steps');
resetRejects(fn() => lightemProvision($success + ['resume-reset' => true], $seams), 'already finished or changed',
    'stale Resume action cannot start a second reset after platform acknowledgment');
$afterAcknowledgment = $success;
unset($afterAcknowledgment['update-mode'], $afterAcknowledgment['confirm-reset']);
lightemProvision($afterAcknowledgment, array_replace($seams, ['connect' => $readonly]));
resetCheck($freshPrimary->query('SELECT label FROM reset_after_commit WHERE id=1')->fetchColumn() === 'new synthetic order after successful reset',
    'default app-only update after acknowledgment still preserves subsequent data');

$freshPrimary = $freshReport = $connection = null;
$explicitAgain = array_replace($success, ['credentials' => $fixture . '/explicit-second-reset-access.txt', 'database-name' => 'fixture_selected_after_reset']);
$secondResult = lightemProvision($explicitAgain, $seams);
resetCheck($secondResult['mode'] === 'reset' && $secondResult['backupFile'] !== $result['backupFile']
    && $secondResult['loginFile'] !== $result['loginFile'], 'a newly confirmed Start fresh action creates a distinct reset after acknowledgment');
resetCheck(str_contains((string)file_get_contents($secondResult['backupFile']), 'new synthetic order after successful reset'),
    'second explicitly confirmed reset backs up data added since the first reset');
[$renamedEnv, $renamedConfig] = lightemSettings($success['root']);
resetCheck($renamedConfig['db'] === 'fixture_selected_after_reset' && $renamedConfig['report_db'] === 'reports_database'
    && $secondResult['databaseName'] === 'fixture_selected_after_reset'
    && $renamedConfig['user'] === $newConfig['user'] && $renamedConfig['pass'] === $newConfig['pass']
    && $receipt($success)['targetNames']['primary'] === 'fixture_selected_after_reset',
    'Start fresh activates the selected primary name while retaining fixed report name and app database credentials');
resetCheck($admin->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='fixture_custom_store'")->fetchColumn() === false,
    'renamed reset retires the original primary only after its verified backup');
$renamedDeveloper = resetDeveloperRecord($renamedConfig);
$renamedDeveloperPassword = resetPrivateCredential($secondResult['credentialsFile'], 'Developer password');
resetCheck($renamedDeveloperPassword !== '' && $renamedDeveloperPassword !== $newDeveloperPassword
    && password_verify($renamedDeveloperPassword, $renamedDeveloper['password_hash']),
    'a distinct confirmed renamed reset rotates developer credentials for the newly selected database');
resetActualDeveloperAuth($success['root'], $secondResult['credentialsFile'], 'Renamed reset');
$renamedPrimary = lightemConnect($renamedConfig, $renamedConfig['db']);
$renamedPrimary->exec('CREATE TABLE reset_after_rename (id INT PRIMARY KEY)');
$renamedPrimary->exec('INSERT INTO reset_after_rename VALUES (123)');
$renamedCredentialHash = hash_file('sha256', $secondResult['credentialsFile']);
$renamedResume = $explicitAgain + ['resume-reset' => true];
unset($renamedResume['database-name']);
$resumedRenamed = lightemProvision($renamedResume, array_replace($seams, [
    'process' => static function (): void { throw new RuntimeException('Renamed committed retry must not export/import again.'); },
    'resetCheckpoint' => static function (): void { throw new RuntimeException('Renamed committed retry must not reset again.'); },
]));
resetCheck($resumedRenamed['databaseName'] === $secondResult['databaseName']
    && hash_file('sha256', $secondResult['credentialsFile']) === $renamedCredentialHash
    && resetDeveloperRecord($renamedConfig) === $renamedDeveloper
    && (int)$renamedPrimary->query('SELECT id FROM reset_after_rename')->fetchColumn() === 123,
    'renamed committed retry uses the pinned name and preserves new data and developer credentials');
resetRejects(fn() => lightemProvision(array_replace($renamedResume, ['database-name' => 'different_resume_target']), $seams), '',
    'committed reset retry cannot change the pinned primary database name');
resetCheck((int)$renamedPrimary->query('SELECT id FROM reset_after_rename')->fetchColumn() === 123
    && $admin->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='different_resume_target'")->fetchColumn() === false,
    'rejected renamed retry leaves the selected database and unrelated names untouched');

echo "Completed {$checks} isolated reset checks.\n";
