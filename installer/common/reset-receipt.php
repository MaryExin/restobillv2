<?php
declare(strict_types=1);
require_once __DIR__ . '/verify.php';

const LIGHTEM_RESET_RECEIPT = '.lightem-reset.json';
const LIGHTEM_RESET_PHASES = ['prepared', 'staged', 'resetting', 'committed', 'completed', 'rolled-back', 'recovery-required'];

function lightemResetSyncDirectory(string $directory): void
{
    // PHP's Windows streams cannot open a directory for FlushFileBuffers.
    // Recovery file contents are still fsynced on both platforms.
    if (PHP_OS_FAMILY === 'Windows') return;
    $handle = @fopen($directory, 'r');
    try {
        if (!$handle || !fsync($handle)) throw new LightemSetupException('Cannot flush reset recovery directory metadata to storage.');
    } finally { if (is_resource($handle)) fclose($handle); }
}

function lightemWithResetLock(string $root, callable $action): mixed
{
    static $held = [];
    if (isset($held[$root])) return $action();
    $path = $root . '/.lightem-reset.lock';
    if (is_link($path) || (file_exists($path) && !is_file($path))) throw new LightemSetupException('The installer operation lock is unsafe.');
    $handle = @fopen($path, 'c+');
    if (!$handle) throw new LightemSetupException('Cannot open the protected installer operation lock.');
    try {
        if (PHP_OS_FAMILY !== 'Windows' && (fileowner($path) !== posix_geteuid() || !chmod($path, 0600))) throw new LightemSetupException('The installer operation lock has another owner.');
        if (!flock($handle, LOCK_EX | LOCK_NB)) throw new LightemSetupException('Another installer operation is active. Wait for it to finish before trying again.');
        $held[$root] = true;
        try { return $action(); }
        finally { unset($held[$root]); flock($handle, LOCK_UN); }
    } finally { fclose($handle); }
}

function lightemReadResetReceipt(string $root): ?array
{
    $path = $root . '/' . LIGHTEM_RESET_RECEIPT;
    if (!file_exists($path) && !is_link($path)) return null;
    if (is_link($path) || !is_file($path) || (PHP_OS_FAMILY !== 'Windows'
        && (fileowner($path) !== posix_geteuid() || (fileperms($path) & 0027) !== 0))) {
        throw new LightemSetupException('The reset receipt is not protected by the installer account. Keep services stopped and review recovery.');
    }
    $receipt = lightemJson($path);
    if (($receipt['formatVersion'] ?? 0) !== 1 || ($receipt['installerId'] ?? '') !== LIGHTEM_INSTALLER_ID
        || !preg_match('/\A[a-f0-9]{24}\z/D', (string)($receipt['resetId'] ?? ''))
        || !is_string($receipt['buildId'] ?? null) || !in_array($receipt['phase'] ?? '', LIGHTEM_RESET_PHASES, true)) {
        throw new LightemSetupException('The reset receipt is invalid. Keep services stopped and retain its backup.');
    }
    if (!is_array($receipt['names'] ?? null) || array_keys($receipt['names']) !== ['primary', 'report']
        || !is_string($receipt['names']['primary']) || ($receipt['names']['report'] ?? '') !== 'reports_database'
        || $receipt['names']['primary'] === $receipt['names']['report'] || !is_string($receipt['dataDir'] ?? null)
        || !is_array($receipt['dataIdentity'] ?? null) || !is_array($receipt['runtimeFiles'] ?? null)) {
        throw new LightemSetupException('The reset receipt database identity is incomplete. Keep services stopped.');
    }
    lightemIdentifier($receipt['names']['primary']);
    if (isset($receipt['targetNames'])) {
        if (!is_array($receipt['targetNames']) || array_keys($receipt['targetNames']) !== ['primary', 'report'] || $receipt['targetNames']['report'] !== 'reports_database') throw new LightemSetupException('The reset target database identity is invalid.');
        lightemPrimaryDatabaseName($receipt['targetNames']['primary']);
        if (!is_bool($receipt['targetCreated'] ?? null) || !is_array($receipt['grantAccounts'] ?? null)) throw new LightemSetupException('The reset target ownership is incomplete.');
        foreach ($receipt['grantAccounts'] as $account) {
            if (!is_array($account) || !is_string($account['user'] ?? null) || !preg_match('/\A[A-Za-z0-9_]+\z/D', $account['user']) || !in_array($account['host'] ?? '', ['localhost', '127.0.0.1'], true)) throw new LightemSetupException('The reset target privilege ownership is invalid.');
        }
    }
    foreach (['backupFile' => 'backupSha256', 'inventoryFile' => 'inventorySha256', 'envFile' => 'envSha256', 'configFile' => 'configSha256', 'markerFile' => 'markerSha256'] as $file => $hash) {
        if (!is_string($receipt[$file] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/D', (string)($receipt[$hash] ?? ''))) {
            throw new LightemSetupException('The reset receipt backup identity is incomplete. Keep services stopped.');
        }
    }
    if (in_array($receipt['phase'], ['committed', 'completed'], true) && (!is_array($receipt['result'] ?? null)
        || ($receipt['result']['databaseReset'] ?? false) !== true || !is_string($receipt['result']['credentialsFile'] ?? null)
        || !is_string($receipt['result']['loginFile'] ?? null))) {
        throw new LightemSetupException('The completed reset receipt is incomplete. Keep services stopped.');
    }
    return $receipt;
}

function lightemWriteResetReceipt(string $root, array $receipt): void
{
    $path = $root . '/' . LIGHTEM_RESET_RECEIPT;
    $temporary = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $receipt['updatedAt'] = gmdate('c');
    $handle = @fopen($temporary, 'x');
    if (!$handle) throw new LightemSetupException('Cannot protect the reset recovery receipt.');
    try {
        $json = json_encode($receipt, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
        if (!chmod($temporary, 0600) || fwrite($handle, $json) !== strlen($json) || !fflush($handle) || (function_exists('fsync') && !fsync($handle))) {
            throw new LightemSetupException('Cannot save the reset recovery receipt.');
        }
    } finally { fclose($handle); }
    if (!rename($temporary, $path)) { @unlink($temporary); throw new LightemSetupException('Cannot finalize the reset recovery receipt.'); }
    lightemResetSyncDirectory($root);
}

function lightemResetStatus(string $root, string $buildId = ''): array
{
    $receipt = lightemReadResetReceipt($root);
    if ($receipt === null) {
        $marker = is_file($root . '/' . LIGHTEM_MARKER) ? lightemMarker($root) : null;
        $current = (string)($marker['databaseName'] ?? '');
        if ($current !== '') lightemIdentifier($current);
        return ['success' => true, 'phase' => 'none', 'pending' => false, 'requiresRecovery' => false, 'matchesBuild' => false, 'currentDatabaseName' => $current, 'targetDatabaseName' => ''];
    }
    $target = ($receipt['targetNames'] ?? $receipt['names'])['primary'];
    return ['success' => true, 'phase' => $receipt['phase'], 'resetId' => $receipt['resetId'], 'buildId' => $receipt['buildId'],
        'currentDatabaseName' => in_array($receipt['phase'], ['committed', 'completed'], true) ? $target : $receipt['names']['primary'], 'targetDatabaseName' => $target,
        'matchesBuild' => $buildId !== '' && $receipt['buildId'] === $buildId,
        'pending' => !in_array($receipt['phase'], ['completed', 'rolled-back'], true),
        'requiresRecovery' => in_array($receipt['phase'], ['resetting', 'recovery-required'], true)];
}

function lightemAssertNoPendingReset(string $root): void
{
    if (lightemResetStatus($root)['pending']) {
        throw new LightemSetupException('An unfinished database reset requires completion or verified recovery. App/backend-only update cannot change or replace its database configuration.');
    }
}

function lightemFinishReset(string $root, string $buildId): array
{
    return lightemWithResetLock($root, static fn() => lightemFinishResetLocked($root, $buildId));
}

function lightemFinishResetLocked(string $root, string $buildId): array
{
    $receipt = lightemReadResetReceipt($root);
    if (!$receipt || $receipt['buildId'] !== $buildId || !in_array($receipt['phase'], ['committed', 'completed'], true)) {
        throw new LightemSetupException('Only this release\'s committed database reset can be marked complete.');
    }
    if ($receipt['phase'] === 'committed') {
        $receipt['phase'] = 'completed';
        lightemWriteResetReceipt($root, $receipt);
    }
    return lightemResetStatus($root, $buildId);
}
