<?php
declare(strict_types=1);
require_once __DIR__ . '/migrate.php';
require_once __DIR__ . '/reset-receipt.php';

function lightemResetEligibility(string $root, array $options = [], int $expectedPort = 3307): array
{
    $marker = lightemMarker($root);
    if (($marker['runtimeKind'] ?? '') !== 'standalone') {
        throw new LightemSetupException('Reset is available only for an existing managed standalone installation.');
    }
    $pending = lightemReadResetReceipt($root);
    if ($pending && !in_array($pending['phase'], ['completed', 'rolled-back'], true)) {
        // A crash can leave the two runtime files at different steps of their
        // atomic replacements. Bind recovery to saved originals, accepting only
        // those exact originals or the already journaled target file hashes.
        lightemRuntime($root);
        foreach (['.env' => ['envSha256', 'targetEnvSha256'], 'api/config.php' => ['configSha256', 'targetConfigSha256']] as $file => $hashes) {
            $actual = is_file($root . '/' . $file) ? hash_file('sha256', $root . '/' . $file) : '';
            if (!in_array($actual, array_filter(array_map(static fn($key) => $pending[$key] ?? '', $hashes)), true)) {
                throw new LightemSetupException('The reset runtime configuration changed outside this operation. Keep services stopped.');
            }
        }
        foreach (['envFile' => 'envSha256', 'configFile' => 'configSha256'] as $file => $hash) {
            $path = lightemPrivateOutput($pending[$file]);
            if (!is_file($path) || !hash_equals($pending[$hash], hash_file('sha256', $path))) throw new LightemSetupException('Reset original configuration integrity failed.');
        }
        $env = Dotenv\Dotenv::parse((string)file_get_contents($pending['envFile']));
        $config = require $pending['configFile'];
    } else {
        [$env, $config] = lightemSettings($root);
    }
    if (array_key_exists('database-name', $options)) lightemPrimaryDatabaseName($options['database-name']);
    if (!in_array((string)$config['host'], ['127.0.0.1', 'localhost'], true)
        || lightemDatabasePort($config['port'] ?? 3306) !== $expectedPort
        || $config['report_db'] !== 'reports_database'
        || in_array(strtolower((string)$config['db']), ['mysql', 'sys', 'information_schema', 'performance_schema', 'reports_database'], true)) {
        throw new LightemSetupException('Reset requires this standalone installation\'s private local database and fixed reports_database.');
    }
    return [$env, $config, $marker];
}

function lightemResetGrantPattern(string $database): string
{
    lightemPrimaryDatabaseName($database);
    // GRANT database identifiers are patterns even inside backticks.
    return str_replace('_', '\\_', $database);
}

function lightemResetGrantAccounts(PDO $admin, array $config, string $target): array
{
    $exists = $admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE LOWER(SCHEMA_NAME)=LOWER(?)');
    $exists->execute([$target]);
    if ((int)$exists->fetchColumn() !== 0) throw new LightemSetupException('The selected reset target database already exists and was preserved.');
    $grants = $admin->prepare('SELECT COUNT(*) FROM mysql.db WHERE User=? AND LOWER(?) LIKE LOWER(Db)');
    $grants->execute([(string)$config['user'], $target]);
    if ((int)$grants->fetchColumn() !== 0) throw new LightemSetupException('The selected reset target already has database privileges; choose an unused name.');
    $accounts = $admin->prepare("SELECT User AS user, Host AS host FROM mysql.user WHERE User=? AND Host IN ('localhost','127.0.0.1') ORDER BY Host");
    $accounts->execute([(string)$config['user']]);
    $result = $accounts->fetchAll(PDO::FETCH_ASSOC);
    if (!$result || $config['user'] === 'root') throw new LightemSetupException('The managed local POS database account could not be verified.');
    return $result;
}

function lightemResetRevokeTargetGrants(PDO $admin, array $receipt): void
{
    $target = ($receipt['targetNames'] ?? $receipt['names'])['primary'];
    // A target recheck can fail because another actor added privileges during
    // staging. Our GRANTs only run after successful CREATE and durable ownership.
    if ($target === $receipt['names']['primary'] || ($receipt['targetCreated'] ?? false) !== true) return;
    $pattern = lightemResetGrantPattern($target);
    foreach ($receipt['grantAccounts'] ?? [] as $account) {
        $check = $admin->prepare('SELECT COUNT(*) FROM mysql.db WHERE User=? AND Host=? AND Db=?');
        $check->execute([$account['user'], $account['host'], $pattern]);
        if ((int)$check->fetchColumn() !== 0) {
            $admin->exec('REVOKE ALL PRIVILEGES ON `' . $pattern . '`.* FROM ' . $admin->quote($account['user']) . '@' . $admin->quote($account['host']));
        }
    }
}

function lightemResetCreateDatabase(PDO $admin, string $database, array $collation): void
{
    foreach (['charset', 'collation'] as $key) {
        if (!preg_match('/\A[a-zA-Z0-9_]+\z/D', (string)($collation[$key] ?? ''))) throw new LightemSetupException('Invalid database character set in reset recovery.');
    }
    $admin->exec('CREATE DATABASE ' . lightemIdentifier($database) . ' CHARACTER SET ' . $collation['charset'] . ' COLLATE ' . $collation['collation']);
}

/** MariaDB may add redundant database qualifiers when restoring a view.
 * Compare its actual query via information_schema (already part of inventory),
 * retaining the SHOW CREATE algorithm/definer/security header separately.
 */
function lightemResetInventory(PDO $pdo, string $database, array $allowedDefiners): array
{
    $inventory = lightemMigrationInventory($pdo, $database, $allowedDefiners);
    foreach ($inventory['tables'] as &$table) {
        if ($table['type'] !== 'VIEW') continue;
        $input = fopen('php://temp', 'r+');
        fwrite($input, $table['definition']); rewind($input); $header = ''; $found = false;
        try {
            foreach (lightemMigrationSqlTokens($input) as $token) {
                if ($token['type'] === 'identifier' && strcasecmp($token['raw'], 'AS') === 0) { $found = true; break; }
                $header .= $token['raw'];
            }
        } finally { fclose($input); }
        if (!$found) throw new LightemSetupException('Cannot verify a view definition for database reset.');
        $table['definition'] = rtrim($header) . ' AS /* query compared in information_schema.VIEWS */';
    }
    unset($table);
    return $inventory;
}

function lightemResetRewriteDump(string $source, string $destination, array $map): void
{
    $input = fopen($source, 'rb'); $output = fopen($destination, 'xb');
    if (!$input || !$output) throw new LightemSetupException('Cannot prepare a protected reset verification dump.');
    chmod($destination, 0600);
    try { lightemMigrationRewriteStream($input, $output, $map); }
    finally { fclose($input); fclose($output); }
}

function lightemResetReplaceFile(string $path, string $contents, array $metadata): void
{
    $temporary = $path . '.reset-' . bin2hex(random_bytes(6)) . '.tmp';
    lightemWriteFile($temporary, $contents, 0600, true);
    try {
        lightemResetSyncFile($temporary);
        if (PHP_OS_FAMILY !== 'Windows') {
            if (!chown($temporary, (int)$metadata['uid']) || !chgrp($temporary, (int)$metadata['gid'])
                || !chmod($temporary, (int)$metadata['mode'])) throw new LightemSetupException('Cannot preserve runtime file access during reset.');
        }
        if (!rename($temporary, $path)) throw new LightemSetupException('Cannot atomically replace the reset runtime file.');
        lightemResetSyncDirectory(dirname($path));
    } finally { if (is_file($temporary)) unlink($temporary); }
}

function lightemResetSyncFile(string $path): void
{
    $handle = @fopen($path, 'r+b');
    try {
        if (!$handle || !fsync($handle)) throw new LightemSetupException('Cannot flush reset recovery data to storage.');
    } finally { if (is_resource($handle)) fclose($handle); }
}

function lightemResetCleanupStages(PDO $admin, array $receipt): void
{
    $stages = $receipt['stageDatabases'] ?? [];
    foreach ($stages as $stage) {
        if (!preg_match('/\Alt_reset_' . preg_quote($receipt['resetId'], '/') . '_[vn][pr]\z/D', (string)$stage)
            || in_array($stage, $receipt['names'], true)) throw new LightemSetupException('Reset staging ownership is invalid; automatic cleanup stopped.');
    }
    $admin->exec('SET FOREIGN_KEY_CHECKS=0');
    try { foreach (array_reverse($stages) as $stage) $admin->exec('DROP DATABASE IF EXISTS ' . lightemIdentifier($stage)); }
    finally { $admin->exec('SET FOREIGN_KEY_CHECKS=1'); }
}

function lightemResetRestore(string $root, array &$receipt, PDO $admin, array $adminConfig, callable $connect, callable $run, string $clientFile, string $mysql): void
{
    $receipt['phase'] = 'recovery-required';
    lightemWriteResetReceipt($root, $receipt);
    foreach (['backupFile' => 'backupSha256', 'inventoryFile' => 'inventorySha256', 'envFile' => 'envSha256', 'configFile' => 'configSha256', 'markerFile' => 'markerSha256'] as $file => $hash) {
        $path = lightemPrivateOutput((string)($receipt[$file] ?? ''));
        if (!is_file($path) || !hash_equals((string)($receipt[$hash] ?? ''), hash_file('sha256', $path))) {
            throw new LightemSetupException('Reset recovery backup integrity failed. Keep services stopped; no unverified backup will be restored.');
        }
    }
    $inventory = lightemJson($receipt['inventoryFile']);
    $target = ($receipt['targetNames'] ?? $receipt['names'])['primary'];
    if ($target !== $receipt['names']['primary']) {
        $exists = $admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE LOWER(SCHEMA_NAME)=LOWER(?)');
        $exists->execute([$target]);
        if ((int)$exists->fetchColumn() !== 0 && ($receipt['targetCreated'] ?? false) !== true) {
            throw new LightemSetupException('Reset target ownership could not be verified. Keep services stopped and retain the original backup.');
        }
        if (($receipt['targetCreated'] ?? false) === true) $admin->exec('DROP DATABASE IF EXISTS ' . lightemIdentifier($target));
        lightemResetRevokeTargetGrants($admin, $receipt);
    }
    $admin->exec('SET FOREIGN_KEY_CHECKS=0');
    try {
        foreach ($receipt['names'] as $database) $admin->exec('DROP DATABASE IF EXISTS ' . lightemIdentifier($database));
        foreach ($receipt['names'] as $database) lightemResetCreateDatabase($admin, $database, $receipt['collations'][$database]);
    } finally { $admin->exec('SET FOREIGN_KEY_CHECKS=1'); }
    $run([$mysql, '--defaults-file=' . $clientFile, '--binary-mode'], $receipt['diagnosticsFile'], $receipt['backupFile']);
    foreach ($receipt['names'] as $database) {
        if (lightemResetInventory($connect($adminConfig, $database), $database, $receipt['allowedDefiners']) !== $inventory[$database]) {
            throw new LightemSetupException('Restored reset backup did not match its verified original inventory. Keep services stopped.');
        }
    }
    foreach (['.env' => 'envFile', 'api/config.php' => 'configFile', LIGHTEM_MARKER => 'markerFile'] as $destination => $source) {
        lightemResetReplaceFile($root . '/' . $destination, (string)file_get_contents($receipt[$source]), $receipt['runtimeFiles'][$destination]);
    }
    $receipt['phase'] = 'rolled-back';
    lightemWriteResetReceipt($root, $receipt);
}

/** In-process service seams are for isolated tests; CLI cannot override them. */
function lightemResetInstallation(array $options, array $services = []): array
{
    if (!isset($options['confirm-reset'])) throw new LightemSetupException('Reset requires explicit --confirm-reset authorization for BOTH existing databases.');
    $root = lightemRoot((string)($options['root'] ?? ''));
    return lightemWithResetLock($root, static fn() => lightemResetInstallationLocked($options, $services));
}

function lightemResetInstallationLocked(array $options, array $services = []): array
{
    $root = lightemRoot((string)($options['root'] ?? ''));
    $payload = lightemRoot((string)($options['payload'] ?? ''));
    $manifest = lightemJson($payload . '/manifest.json');
    $schemas = lightemSchemaRequirements($payload);
    $expectedPort = (int)($services['resetPort'] ?? 3307);
    [$env, $config] = lightemResetEligibility($root, $options, $expectedPort);
    $connect = $services['connect'] ?? 'lightemConnect';
    $run = $services['process'] ?? 'lightemMigrationProcess';
    $checkpoint = $services['resetCheckpoint'] ?? static function (string $phase, array $context): void {};
    $names = ['primary' => (string)$config['db'], 'report' => (string)$config['report_db']];
    $previous = lightemReadResetReceipt($root);
    $pending = $previous && !in_array($previous['phase'], ['completed', 'rolled-back'], true);
    if (isset($options['resume-reset']) && !$pending) throw new LightemSetupException('The pending reset already finished or changed. No new reset was started; select the installation action again.');
    $targetNames = $pending ? ($previous['targetNames'] ?? $previous['names']) : ['primary' => lightemSelectedDatabaseName($options), 'report' => 'reports_database'];
    if ($pending && array_key_exists('database-name', $options) && lightemPrimaryDatabaseName($options['database-name']) !== $targetNames['primary']) {
        throw new LightemSetupException('The selected database name does not match the pending reset target.');
    }
    if ($targetNames['primary'] !== $names['primary'] && strcasecmp($targetNames['primary'], $names['primary']) === 0) throw new LightemSetupException('Changing only the database name letter case is not supported.');
    $dataDir = lightemRoot((string)($options['data-dir'] ?? ''));
    $dataStat = stat($dataDir);
    $dataIdentity = ['device' => (string)$dataStat['dev'], 'inode' => (string)$dataStat['ino']];
    if (isset($options['resume-reset']) && (!$previous || in_array($previous['phase'], ['completed', 'rolled-back'], true))) {
        throw new LightemSetupException('The pending reset already finished or changed. No new reset was started; select the installation action again.');
    }
    if ($previous && !in_array($previous['phase'], ['completed', 'rolled-back'], true)) {
        if ($previous['buildId'] !== (string)$manifest['buildId'] || ($previous['names'] ?? null) !== $names) {
            throw new LightemSetupException('An unfinished reset belongs to another release or database mapping. Keep services stopped and use its original recovery release.');
        }
        if (($previous['dataDir'] ?? '') !== $dataDir || ($previous['dataIdentity'] ?? null) !== $dataIdentity
            ) {
            throw new LightemSetupException('The reset receipt belongs to another private database directory or configuration. No reset or recovery was attempted.');
        }
        if ($previous['phase'] === 'committed') {
            foreach (['api/config.php' => 'targetConfigSha256', '.env' => 'targetEnvSha256'] as $file => $hash) {
                if (isset($previous[$hash]) && !hash_equals($previous[$hash], hash_file('sha256', $root . '/' . $file))) throw new LightemSetupException('Committed reset configuration is incomplete. Keep services stopped.');
            }
            return $previous['result'];
        }
    }
    $port = lightemDatabasePort($options['database-port'] ?? 3307);
    if ($port !== $expectedPort) throw new LightemSetupException('The reset port does not match the owned standalone database.');
    $adminConfig = ['host' => '127.0.0.1', 'port' => $port, 'user' => 'root',
        'pass' => lightemReadRootPassword((string)($options['bootstrap-password-file'] ?? ''))];
    $admin = $connect($adminConfig);
    lightemVerifyPrivateDatabase($admin, $dataDir, $port);
    $grantAccounts = [];
    if ((!$pending || in_array($previous['phase'], ['prepared', 'staged'], true)) && $targetNames['primary'] !== $names['primary']) $grantAccounts = lightemResetGrantAccounts($admin, $config, $targetNames['primary']);
    if ((string)$admin->query('SELECT @@event_scheduler')->fetchColumn() !== 'OFF') throw new LightemSetupException('Stop scheduled database writes before reset.');
    $active = $admin->prepare('SELECT COUNT(*) FROM information_schema.PROCESSLIST WHERE USER=? AND ID<>CONNECTION_ID()');
    $active->execute([(string)$config['user']]);
    if ((int)$active->fetchColumn() !== 0 || (int)$admin->query('SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id<>CONNECTION_ID()')->fetchColumn() !== 0) {
        throw new LightemSetupException('Close POS and stop its backend connections before resetting the private database.');
    }
    foreach (['mysqldump-path', 'mysql-path'] as $key) if (!is_file((string)($options[$key] ?? ''))) throw new LightemSetupException('The bundled database backup/import programs are required for reset.');
    $directory = lightemBackupDirectory($root, (string)($options['backup-dir'] ?? ''));
    // API backup directories can be HTTP-service owned. Reset recovery and
    // administrator client options must instead be installer-owned/private.
    lightemPrivateOutput($directory . '/reset-parent-validation');
    $clientFile = $directory . '/reset-client-' . bin2hex(random_bytes(8)) . '.cnf';
    lightemWriteFile($clientFile, lightemMigrationClientOptions($adminConfig), 0600, true);
    $createdStage = [];
    $receipt = null;
    $destructive = false;
    try {
        if ($previous && in_array($previous['phase'], ['resetting', 'recovery-required'], true)) {
            lightemResetRestore($root, $previous, $admin, $adminConfig, $connect, $run, $clientFile, (string)$options['mysql-path']);
            lightemResetCleanupStages($admin, $previous);
            throw new LightemSetupException('The interrupted reset was rolled back and both original databases were verified. Run setup again to choose the next action.');
        }
        if ($previous) lightemResetCleanupStages($admin, $previous);
        $resetId = bin2hex(random_bytes(12));
        $operationDir = $directory . '/reset-' . $resetId;
        if (!mkdir($operationDir, 0700)) throw new LightemSetupException('Cannot create the private reset backup directory.');
        $credentials = lightemPrivateOutput(lightemCredentialsPath($root, (string)($options['credentials'] ?? '')));
        $login = preg_replace('/\.[^\.\\\\\/]+$/', '', $credentials) . '.login.txt';
        if (file_exists($credentials) || file_exists($login)) throw new LightemSetupException('Reset access notes already exist; select a new protected output path.');
        $receipt = ['formatVersion' => 1, 'installerId' => LIGHTEM_INSTALLER_ID, 'resetId' => $resetId,
            'buildId' => (string)$manifest['buildId'], 'phase' => 'prepared', 'names' => $names, 'targetNames' => $targetNames,
            'grantAccounts' => $grantAccounts, 'targetCreated' => false, 'dataDir' => $dataDir, 'dataIdentity' => $dataIdentity,
            'backupFile' => $operationDir . '/both-databases.sql', 'inventoryFile' => $operationDir . '/inventory.json',
            'envFile' => $operationDir . '/original.env', 'configFile' => $operationDir . '/original-config.php',
            'markerFile' => $operationDir . '/original-marker.json', 'diagnosticsFile' => $operationDir . '/diagnostics.log',
            'allowedDefiners' => ['root@localhost', 'root@127.0.0.1', $config['user'] . '@localhost', $config['user'] . '@127.0.0.1']];
        $before = []; $collations = [];
        foreach ($names as $database) {
            $pdo = $connect($adminConfig, $database);
            $before[$database] = lightemResetInventory($pdo, $database, $receipt['allowedDefiners']);
            $stmt = $admin->prepare('SELECT DEFAULT_CHARACTER_SET_NAME AS charset, DEFAULT_COLLATION_NAME AS collation FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
            $stmt->execute([$database]); $collations[$database] = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$collations[$database]) throw new LightemSetupException('Both existing standalone databases must be present before reset.');
        }
        $receipt['collations'] = $collations;
        foreach (['.env' => 'envFile', 'api/config.php' => 'configFile', LIGHTEM_MARKER => 'markerFile'] as $source => $target) {
            $path = $root . '/' . $source;
            $receipt['runtimeFiles'][$source] = ['mode' => fileperms($path) & 0777, 'uid' => fileowner($path), 'gid' => filegroup($path)];
            lightemWriteFile($receipt[$target], (string)file_get_contents($path), 0600, true);
        }
        lightemWriteFile($receipt['inventoryFile'], json_encode($before, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR), 0600, true);
        lightemWriteFile($receipt['diagnosticsFile'], '', 0600, true);
        $run([(string)$options['mysqldump-path'], '--defaults-file=' . $clientFile, '--single-transaction', '--skip-lock-tables', '--routines', '--events', '--triggers', '--hex-blob', '--no-create-db', '--result-file=' . $receipt['backupFile'], '--databases', ...array_values($names)], $receipt['diagnosticsFile']);
        if (!is_file($receipt['backupFile']) || filesize($receipt['backupFile']) === 0) throw new LightemSetupException('The backup of both databases is empty. No database was reset.');
        chmod($receipt['backupFile'], 0600);
        foreach (['backupFile' => 'backupSha256', 'inventoryFile' => 'inventorySha256', 'envFile' => 'envSha256', 'configFile' => 'configSha256', 'markerFile' => 'markerSha256'] as $file => $hash) $receipt[$hash] = hash_file('sha256', $receipt[$file]);
        foreach (['backupFile', 'inventoryFile', 'envFile', 'configFile', 'markerFile'] as $file) lightemResetSyncFile($receipt[$file]);
        lightemResetSyncDirectory($operationDir);
        lightemResetSyncDirectory($directory);
        lightemWriteResetReceipt($root, $receipt);
        $checkpoint('afterBackup', $receipt);
        // Restore the real backup into private temporary schemas and compare
        // every definition/row digest before touching either existing database.
        $verifyMap = []; $freshMap = [];
        $stagePlan = [];
        foreach ($names as $kind => $database) {
            $verify = 'lt_reset_' . $resetId . '_v' . substr($kind, 0, 1);
            $fresh = 'lt_reset_' . $resetId . '_n' . substr($kind, 0, 1);
            foreach ([$verify, $fresh] as $stage) {
                $exists = $admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?'); $exists->execute([$stage]);
                if ((int)$exists->fetchColumn() !== 0) throw new LightemSetupException('Reset staging database already exists; it was preserved.');
                $stagePlan[$stage] = $collations[$database];
            }
            $verifyMap[$database] = $verify; $freshMap[$fresh] = $targetNames[$kind];
        }
        $receipt['stageDatabases'] = array_keys($stagePlan); lightemWriteResetReceipt($root, $receipt);
        foreach ($stagePlan as $stage => $collation) { lightemResetCreateDatabase($admin, $stage, $collation); $createdStage[] = $stage; }
        $verifyDump = $operationDir . '/verify-backup.sql';
        lightemResetRewriteDump($receipt['backupFile'], $verifyDump, $verifyMap);
        $run([(string)$options['mysql-path'], '--defaults-file=' . $clientFile, '--binary-mode'], $receipt['diagnosticsFile'], $verifyDump);
        foreach ($names as $database) {
            if (lightemResetInventory($connect($adminConfig, $verifyMap[$database]), $verifyMap[$database], $receipt['allowedDefiners']) !== lightemMigrationMappedInventory($before[$database], $verifyMap)
                || lightemResetInventory($connect($adminConfig, $database), $database, $receipt['allowedDefiners']) !== $before[$database]) {
                throw new LightemSetupException('Backup verification failed or store data changed during backup. No database was reset.');
            }
        }
        $newPassword = 'Lt!' . bin2hex(random_bytes(10));
        $developerPassword = 'Dv!' . bin2hex(random_bytes(16));
        $targetConfig = array_replace($config, ['db' => $targetNames['primary']]);
        $targetEnv = array_replace($env, ['DB_NAME' => $targetNames['primary'], 'SECRET_KEY' => bin2hex(random_bytes(32))]);
        $targetEnvContents = lightemSerializeEnvironment($targetEnv);
        // Preserve exact existing config bytes for a same-name reset.
        $targetConfigContents = $names === $targetNames ? (string)file_get_contents($root . '/api/config.php') : "<?php\nreturn " . var_export($targetConfig, true) . ";\n";
        $receipt['targetConfigSha256'] = hash('sha256', $targetConfigContents);
        $receipt['targetEnvSha256'] = hash('sha256', $targetEnvContents);
        $schemaManifest = lightemJson($payload . '/database/schema-manifest.json');
        $freshInventory = [];
        foreach ($names as $kind => $database) {
            $fresh = array_search($targetNames[$kind], $freshMap, true);
            $pdo = $connect($adminConfig, $fresh);
            lightemImportSql($pdo, $payload . '/database/' . $kind . '.sql', $schemas[$kind]['sha256']);
            lightemSeedStore($pdo);
            lightemImportSql($pdo, $payload . '/database/bootstrap-discounts.sql', $schemaManifest['bootstrap']['discounts']['sha256'], true);
            if ($kind === 'primary') {
                lightemImportSql($pdo, $payload . '/database/bootstrap-permissions.sql', $schemaManifest['bootstrap']['permissions']['sha256'], true);
                lightemSeedAdmin($pdo, $newPassword);
                lightemSeedDeveloper($pdo, $developerPassword);
            }
            lightemVerifySchema($pdo, $fresh, $schemas[$kind]['tables'], $kind);
            $freshInventory[$targetNames[$kind]] = lightemMigrationMappedInventory(lightemResetInventory($pdo, $fresh, $receipt['allowedDefiners']), $freshMap);
        }
        $freshDump = $operationDir . '/fresh-stage.sql'; $resetDump = $operationDir . '/fresh-install.sql';
        $run([(string)$options['mysqldump-path'], '--defaults-file=' . $clientFile, '--single-transaction', '--skip-lock-tables', '--routines', '--events', '--triggers', '--hex-blob', '--no-create-db', '--result-file=' . $freshDump, '--databases', ...array_keys($freshMap)], $receipt['diagnosticsFile']);
        chmod($freshDump, 0600); lightemResetRewriteDump($freshDump, $resetDump, $freshMap);
        $receipt['phase'] = 'staged'; lightemWriteResetReceipt($root, $receipt);
        $checkpoint('afterStaging', $receipt);
        foreach ($names as $database) if (lightemResetInventory($connect($adminConfig, $database), $database, $receipt['allowedDefiners']) !== $before[$database]) throw new LightemSetupException('Store data changed after backup. No database was reset.');
        $active->execute([(string)$config['user']]);
        if ((int)$active->fetchColumn() !== 0 || (int)$admin->query('SELECT COUNT(*) FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id<>CONNECTION_ID()')->fetchColumn() !== 0) throw new LightemSetupException('A POS connection reopened during reset preparation. No database was reset.');
        $receipt['phase'] = 'resetting'; lightemWriteResetReceipt($root, $receipt); $destructive = true;
        if ($names !== $targetNames) {
            // Recheck immediately before creating: an existing database or
            // privilege is never adopted as this reset's owned destination.
            if (lightemResetGrantAccounts($admin, $config, $targetNames['primary']) !== $grantAccounts) throw new LightemSetupException('The managed app accounts changed during reset.');
            lightemResetCreateDatabase($admin, $targetNames['primary'], $collations[$names['primary']]);
            $receipt['targetCreated'] = true;
            lightemWriteResetReceipt($root, $receipt);
            // Grant intent and proof of absence are durable before GRANT.
            foreach ($grantAccounts as $account) {
                $admin->exec('GRANT ALL PRIVILEGES ON `' . lightemResetGrantPattern($targetNames['primary']) . '`.* TO ' . $admin->quote($account['user']) . '@' . $admin->quote($account['host']));
            }
        }
        $admin->exec('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($names as $kind => $database) {
                $admin->exec('DROP DATABASE ' . lightemIdentifier($database));
                if ($targetNames[$kind] === $database) lightemResetCreateDatabase($admin, $database, $collations[$database]);
                if ($kind === 'primary') $checkpoint('afterPrimaryReplace', $receipt);
            }
        } finally { $admin->exec('SET FOREIGN_KEY_CHECKS=1'); }
        $run([(string)$options['mysql-path'], '--defaults-file=' . $clientFile, '--binary-mode'], $receipt['diagnosticsFile'], $resetDump);
        foreach ($targetNames as $database) if (lightemResetInventory($connect($adminConfig, $database), $database, $receipt['allowedDefiners']) !== $freshInventory[$database]) throw new LightemSetupException('Fresh database reset verification failed.');
        lightemResetReplaceFile($root . '/.env', $targetEnvContents, $receipt['runtimeFiles']['.env']);
        if ($names !== $targetNames) lightemResetReplaceFile($root . '/api/config.php', $targetConfigContents, $receipt['runtimeFiles']['api/config.php']);
        lightemWriteFile($credentials, "Lightem fresh reset access and recovery\n\nPOS username: admin\nPOS password: {$newPassword}\n\nDeveloper username: developer\nDeveloper password: {$developerPassword}\n\nPrimary database: {$targetNames['primary']}\nReport database: {$targetNames['report']}\nVerified original backup: {$receipt['backupFile']}\n\nKeep this file private. Developer uses a separate login outside ordinary User Accounts.\nConfigure store/products/printers before trading.\n", 0600, true);
        lightemWriteFile($login, "Lightem POS initial sign-in after reset\n\nUsername: admin\nPassword: {$newPassword}\n\nSeparate developer login details are in the protected recovery file:\n{$credentials}\n\nChange this password after signing in. Configure the store before trading.\n", 0600, true);
        lightemWriteMarker($root, $manifest, 'reset', $targetConfig);
        lightemVerifyInstallation($root, $payload, false, false, $connect);
        foreach ([$credentials, $login, $root . '/' . LIGHTEM_MARKER] as $path) lightemResetSyncFile($path);
        lightemResetSyncDirectory(dirname($credentials));
        $checkpoint('beforeFinalize', $receipt);
        $result = ['success' => true, 'mode' => 'reset', 'databaseReset' => true, 'databaseName' => $targetNames['primary'], 'reportDatabaseName' => $targetNames['report'],
            'credentialsFile' => $credentials, 'loginFile' => $login, 'backupFile' => $receipt['backupFile'], 'resetReceipt' => $root . '/' . LIGHTEM_RESET_RECEIPT, 'storeSetupRequired' => true];
        $receipt['result'] = $result; $receipt['phase'] = 'committed'; lightemWriteResetReceipt($root, $receipt);
        return $result;
    } catch (Throwable $error) {
        if ($destructive && $receipt) {
            try { lightemResetRestore($root, $receipt, $admin, $adminConfig, $connect, $run, $clientFile, (string)$options['mysql-path']); }
            catch (Throwable $restoreError) { throw new LightemSetupException('Reset recovery requires attention. Keep both services stopped and retain the protected receipt and backup; automatic restore did not verify.', 0, $restoreError); }
        } elseif ($receipt && isset($receipt['backupSha256'], $receipt['inventorySha256'], $receipt['envSha256'], $receipt['configSha256'], $receipt['markerSha256'])) {
            $receipt['phase'] = 'rolled-back'; lightemWriteResetReceipt($root, $receipt);
        }
        throw $error;
    } finally {
        $admin->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (array_reverse($createdStage) as $stage) { try { $admin->exec('DROP DATABASE IF EXISTS ' . lightemIdentifier($stage)); } catch (Throwable $ignored) {} }
        $admin->exec('SET FOREIGN_KEY_CHECKS=1');
        if (is_file($clientFile)) unlink($clientFile);
    }
}
