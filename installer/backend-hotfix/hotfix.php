<?php
declare(strict_types=1);

// File-only deployment. This file never includes backend bootstrap/config or SQL.
function hotfixJson(string $file): array {
    $value = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($value)) throw new RuntimeException('Invalid hotfix metadata.');
    return $value;
}
function hotfixSafePath(string $path): void {
    for ($part = $path; $part !== dirname($part); $part = dirname($part)) {
        if (is_link($part)) throw new RuntimeException('A hotfix path is redirected; no files were replaced.');
    }
}
function hotfixHash(string $file): ?string {
    hotfixSafePath($file);
    if (!file_exists($file)) return null;
    if (!is_file($file)) throw new RuntimeException('A hotfix file is not a regular file.');
    return hash_file('sha256', $file);
}
function hotfixWrite(string $file, string $contents): void {
    $stream = fopen($file, 'xb');
    if ($stream === false) throw new RuntimeException('Cannot create a protected hotfix file.');
    try {
        if (fwrite($stream, $contents) !== strlen($contents) || !fflush($stream)) throw new RuntimeException('Cannot save the hotfix file.');
        if (function_exists('fsync') && !fsync($stream)) throw new RuntimeException('Cannot synchronize the hotfix file.');
    } finally { fclose($stream); }
}
function hotfixReceipt(string $file, array $value): void {
    $temp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
    hotfixWrite($temp, json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n");
    if (!rename($temp, $file)) throw new RuntimeException('Cannot save the hotfix recovery receipt.');
}
function hotfixPreserved(string $root): array {
    $result = [];
    foreach (['.env','api/config.php','.lightem-managed-install.json'] as $relative) {
        $value = hotfixHash($root . '/' . $relative);
        if ($value === null) throw new RuntimeException('The standalone backend configuration is incomplete.');
        $result[$relative] = $value;
    }
    return $result;
}
function hotfixPlan(string $root, string $patch, array $services): array {
    hotfixSafePath($root); hotfixSafePath($patch);
    $manifest = hotfixJson($patch . '/hotfix-manifest.json');
    if (($manifest['formatVersion'] ?? null) !== 1 ||
        !preg_match('/\A[a-z0-9-]{1,80}\z/D', (string)($manifest['patchId'] ?? '')) ||
        !is_array($manifest['buildIds'] ?? null) || !is_array($manifest['files'] ?? null) ||
        count($manifest['files']) < 1 || count($manifest['files']) > 8) throw new RuntimeException('Unsupported hotfix manifest.');
    hotfixSafePath($root . '/.lightem-managed-install.json');
    $marker = hotfixJson($root . '/.lightem-managed-install.json');
    if (($marker['installerId'] ?? '') !== 'com.lenard.restobill.setup' || ($marker['runtimeKind'] ?? '') !== 'standalone' ||
        !in_array($marker['buildId'] ?? null, $manifest['buildIds'], true)) throw new RuntimeException('This patch does not match the installed standalone build.');
    $reset = $root . '/.lightem-reset.json';
    if (is_file($reset) && (hotfixJson($reset)['phase'] ?? '') !== 'completed') throw new RuntimeException('Finish the existing installer recovery before applying this patch.');
    $preserved = hotfixPreserved($root);
    $state = $services['inspect']();
    if (!is_bool($state['running'] ?? null)) throw new RuntimeException('Cannot determine the owned HTTP service state.');
    $files = []; $seen = [];
    foreach ($manifest['dependencies'] ?? [] as $dependency) {
        $relative=$dependency['path']??'';
        if (!is_string($relative)||!preg_match('~\A(?:api|src)/[A-Za-z0-9_]+\.php\z~D',$relative)||$relative==='api/config.php'||
            !preg_match('/\A[a-f0-9]{64}\z/D',(string)($dependency['sha256']??''))||hotfixHash($root.'/'.$relative)!==$dependency['sha256']) {
            throw new RuntimeException('An unchanged backend dependency does not match this patch. Nothing was replaced.');
        }
    }
    foreach ($manifest['files'] as $entry) {
        $relative = $entry['path'] ?? '';
        if (!is_string($relative) || !preg_match('~\A(?:api|src)/[A-Za-z0-9_]+\.php\z~D', $relative) ||
            $relative === 'api/config.php' || isset($seen[strtolower($relative)]) ||
            !preg_match('/\A[a-f0-9]{64}\z/D', (string)($entry['sha256'] ?? '')) ||
            !array_key_exists('beforeSha256', $entry) || ($entry['beforeSha256'] !== null && !preg_match('/\A[a-f0-9]{64}\z/D', (string)$entry['beforeSha256']))) throw new RuntimeException('The hotfix file list is invalid.');
        $seen[strtolower($relative)] = true;
        $source = $patch . '/payload/' . $relative; $target = $root . '/' . $relative;
        if (hotfixHash($source) !== $entry['sha256']) throw new RuntimeException('A patch file failed its checksum.');
        $current = hotfixHash($target);
        if ($current !== $entry['sha256'] && $current !== $entry['beforeSha256']) throw new RuntimeException('A backend file has an unexpected version or customization. Nothing was replaced.');
        $services['lint']($source);
        $entry['source'] = $source; $entry['target'] = $target; $entry['currentHash'] = $current;
        $entry['changed'] = $current !== $entry['sha256'];
        $entry['metadata'] = $services['metadata']($current === null ? $root . '/src/Database.php' : $target);
        $files[] = $entry;
    }
    return ['patchId'=>$manifest['patchId'],'buildId'=>$marker['buildId'],'files'=>$files,'preserved'=>$preserved,'httpWasRunning'=>$state['running']];
}

function hotfixApply(string $root, string $patch, string $backupBase, array $services, bool $apply = false): array {
    hotfixSafePath($backupBase);
    $pendingFile = $backupBase . '/qr-hotfix-pending.json';
    if (file_exists($pendingFile)) throw new RuntimeException('An earlier hotfix needs recovery. Keep its private backup and recovery receipt; no files were changed.');
    $plan = hotfixPlan($root, $patch, $services);
    $changed = array_values(array_filter($plan['files'], static fn(array $entry): bool => $entry['changed']));
    if (!$apply || !$changed) return ['success'=>true,'dryRun'=>!$apply,'alreadyApplied'=>!$changed,'changedFiles'=>count($changed),'buildId'=>$plan['buildId']];
    if (!is_dir($backupBase)) throw new RuntimeException('The protected standalone backup directory is missing.');
    $oldMask = umask(0077);
    $lock = fopen($backupBase . '/qr-hotfix.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('Another hotfix is running.');
    $backup = $backupBase . '/qr-hotfix-' . $plan['patchId'] . '-' . gmdate('Ymd-His') . '-' . bin2hex(random_bytes(4));
    $temps = []; $replaced = []; $stopped = false; $recoveryRequired = false;
    $receipt = $plan + ['phase'=>'prepared','backup'=>$backup];
    try {
        if (file_exists($pendingFile)) throw new RuntimeException('Another hotfix requires recovery.');
        if (!mkdir($backup, 0700)) throw new RuntimeException('Cannot create the private hotfix backup.');
        foreach ($changed as $entry) {
            $saved = $backup . '/files/' . $entry['path'];
            if (!is_dir(dirname($saved)) && !mkdir(dirname($saved), 0700, true)) throw new RuntimeException('Cannot create the private backup directory.');
            if ($entry['currentHash'] !== null) {
                hotfixWrite($saved, (string)file_get_contents($entry['target']));
                if (hotfixHash($saved) !== $entry['currentHash']) throw new RuntimeException('The original file backup failed verification.');
            }
        }
        hotfixReceipt($backup . '/receipt.json', $receipt);
        hotfixReceipt($pendingFile, ['patchId'=>$plan['patchId'],'backup'=>$backup]);
        // Backups exist and are verified before any target replacement.
        foreach ($changed as $entry) {
            $temp = dirname($entry['target']) . '/.qr-hotfix-' . bin2hex(random_bytes(8)) . '.tmp';
            hotfixWrite($temp, (string)file_get_contents($entry['source'])); $temps[] = $temp;
            $services['setMetadata']($temp, $entry['metadata']);
            if (hotfixHash($temp) !== $entry['sha256']) throw new RuntimeException('A staged patch file failed verification.');
        }
        if ($plan['httpWasRunning']) { $stopped = true; $services['stop'](); }
        if ($services['inspect']()['running']) throw new RuntimeException('The owned HTTP service is still running.');
        foreach ($changed as $index => $entry) {
            if (hotfixHash($entry['target']) !== $entry['currentHash']) throw new RuntimeException('A backend file changed during preparation.');
            if (!rename($temps[$index], $entry['target'])) throw new RuntimeException('Cannot replace the backend file.');
            $replaced[] = $entry;
            $services['checkpoint']('afterReplace', $entry['path']);
        }
        foreach ($changed as $entry) if (hotfixHash($entry['target']) !== $entry['sha256']) throw new RuntimeException('The installed patch checksum does not match.');
        if (hotfixPreserved($root) !== $plan['preserved']) throw new RuntimeException('Private configuration changed unexpectedly during patching.');
        if ($plan['httpWasRunning']) { $services['start'](); $stopped = false; }
        if ($services['inspect']()['running'] !== $plan['httpWasRunning']) throw new RuntimeException('The HTTP service did not return to its prior state.');
        $receipt['phase'] = 'committed'; hotfixReceipt($backup . '/receipt.json', $receipt);
        if (!unlink($pendingFile)) throw new RuntimeException('Cannot finalize the hotfix recovery record.');
        return ['success'=>true,'dryRun'=>false,'changedFiles'=>count($changed),'backup'=>$backup,'configurationPreserved'=>true,'databaseUntouched'=>true,'httpRestored'=>true];
    } catch (Throwable $error) {
        try {
            if ($replaced && $services['inspect']()['running']) { $services['stop'](); $stopped = true; }
            foreach (array_reverse($replaced) as $entry) {
                if ($entry['currentHash'] === null) {
                    if (file_exists($entry['target']) && !unlink($entry['target'])) throw new RuntimeException('Cannot remove an added patch file.');
                } else {
                    $temp = dirname($entry['target']) . '/.qr-hotfix-' . bin2hex(random_bytes(8)) . '.tmp';
                    $temps[] = $temp; hotfixWrite($temp, (string)file_get_contents($backup . '/files/' . $entry['path']));
                    $services['setMetadata']($temp, $entry['metadata']);
                    if (hotfixHash($temp) !== $entry['currentHash'] || !rename($temp, $entry['target'])) throw new RuntimeException('Cannot restore a backend backup.');
                }
            }
            if ($stopped && $plan['httpWasRunning']) { $services['start'](); $stopped = false; }
            if ($services['inspect']()['running'] !== $plan['httpWasRunning']) throw new RuntimeException('Cannot restore the HTTP service state.');
            if (is_dir($backup)) { $receipt['phase']='rolled-back'; hotfixReceipt($backup . '/receipt.json', $receipt); }
            if (is_file($pendingFile)) unlink($pendingFile);
        } catch (Throwable $restoreError) {
            $recoveryRequired = true;
            if (is_dir($backup)) { $receipt['phase']='recovery-required'; try { hotfixReceipt($backup . '/receipt.json', $receipt); } catch (Throwable $ignored) {} }
        }
        throw new RuntimeException(($recoveryRequired ? 'Recovery is required; keep HTTP stopped and retain the backup. ' : 'Patch failed; original files and HTTP state were restored. ') . 'Backup: ' . $backup . '. ' . $error->getMessage());
    } finally {
        foreach ($temps as $temp) if (is_file($temp)) @unlink($temp);
        flock($lock, LOCK_UN); fclose($lock); umask($oldMask);
    }
}

function hotfixProcess(array $command): string {
    $pipes = []; $process = proc_open($command, [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, null, null, ['bypass_shell'=>true]);
    if (!is_resource($process)) throw new RuntimeException('Cannot start a private hotfix verification command.');
    fclose($pipes[0]); $out=stream_get_contents($pipes[1]); $err=stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0) throw new RuntimeException('A hotfix verification or service command failed.');
    return trim($out);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        if (PHP_OS_FAMILY === 'Windows') {
            $state = rtrim((string)getenv('ProgramData'), '\\/') . '/LightemStandalone';
            $adapter = static function (string $action, string $file = '', string $acl = ''): array {
                $powershell = (string)getenv('SystemRoot') . '/System32/WindowsPowerShell/v1.0/powershell.exe';
                $output = hotfixProcess([$powershell,'-NoProfile','-ExecutionPolicy','Bypass','-File',__DIR__.'/windows-adapter.ps1','-Action',$action,'-Path',$file,'-Acl',$acl]);
                return json_decode($output, true, 512, JSON_THROW_ON_ERROR);
            };
            $services = [
                'inspect'=>static fn():array=>$adapter('Inspect'), 'stop'=>static fn()=>$adapter('Stop'), 'start'=>static fn()=>$adapter('Start'),
                'metadata'=>static fn(string $file):array=>$adapter('Metadata',$file),
                'setMetadata'=>static fn(string $file,array $metadata)=>$adapter('SetMetadata',$file,(string)$metadata['acl']),
            ];
            $backupBase=$state.'/Installer/backups';
        } elseif (PHP_OS_FAMILY === 'Darwin') {
            require __DIR__ . '/mac-adapter.php';
            $state='/Library/Application Support/LightemStandalone'; $services=hotfixMacServices($state); $backupBase=$state.'/backups';
        } else throw new RuntimeException('This hotfix supports installed Windows and Mac standalone editions only.');
        $services['lint']=static fn(string $file)=>hotfixProcess([PHP_BINARY,'-n','-l',$file]);
        $services['checkpoint']=static function ():void {};
        $result=hotfixApply($state.'/backend',__DIR__,$backupBase,$services,in_array('--apply',$argv,true));
        echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),"\n";
    } catch (Throwable $error) { fwrite(STDERR,$error->getMessage()."\n"); exit(1); }
}
