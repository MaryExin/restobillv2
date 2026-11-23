<?php
declare(strict_types=1);

require_once __DIR__ . '/verify.php';

/** A data-only payload, never executable SQL. Called only for a first install. */
function lightemLoadInitialData(string $payload, array $manifest, array $schemas): ?array
{
    $path = $payload . '/database/initial-data.json';
    if (!array_key_exists('initialData', $manifest)) {
        if (file_exists($path)) throw new LightemSetupException('Initial data is present without its release integrity metadata.');
        return null;
    }
    if (($manifest['runtimeKind'] ?? '') !== 'standalone') throw new LightemSetupException('Initial data is supported only by the standalone installer.');
    $meta = $manifest['initialData'];
    if (!is_array($meta) || !is_file($path) || is_link($path) || filesize($path) > 64 * 1024 * 1024) {
        throw new LightemSetupException('The initial data payload is missing or invalid.');
    }
    foreach (['sha256', 'sourceSha256'] as $key) {
        if (!is_string($meta[$key] ?? null) || !preg_match('/\A[a-f0-9]{64}\z/D', $meta[$key])) throw new LightemSetupException('Initial data integrity metadata is invalid.');
    }
    if (!hash_equals($meta['sha256'], hash_file('sha256', $path))) throw new LightemSetupException('Initial data integrity check failed.');
    try { $data = lightemJson($path); }
    catch (Throwable $error) { throw new LightemSetupException('The initial data payload is not valid JSON.'); }
    if (($data['formatVersion'] ?? null) !== 1 || !is_string($data['sourceSha256'] ?? null)
        || !hash_equals($meta['sourceSha256'], $data['sourceSha256']) || !is_array($data['tables'] ?? null)
        || !array_is_list($data['tables']) || !$data['tables']) {
        throw new LightemSetupException('Unsupported initial data payload format.');
    }
    $seen = []; $rowCount = 0;
    foreach ($data['tables'] as $table) {
        if (!is_array($table) || !is_string($table['name'] ?? null) || !preg_match('/\A[A-Za-z0-9_]+\z/D', $table['name'])
            || isset($seen[$table['name']]) || !is_array($table['columns'] ?? null) || !array_is_list($table['columns'])
            || !$table['columns'] || !is_array($table['rows'] ?? null) || !array_is_list($table['rows'])) {
            throw new LightemSetupException('An initial data table definition is invalid.');
        }
        $name = $table['name']; $seen[$name] = true; $columns = [];
        foreach (['primary', 'report'] as $kind) {
            if (!isset($schemas[$kind]['tables'][$name])) throw new LightemSetupException('Initial data contains an unsupported table: ' . $name . '.');
        }
        foreach ($table['columns'] as $column) {
            if (!is_string($column) || !preg_match('/\A[A-Za-z0-9_]+\z/D', $column) || isset($columns[$column])) throw new LightemSetupException('Initial data columns are invalid for ' . $name . '.');
            $columns[$column] = true;
            // Empty source declarations may predate a destination-only feature;
            // only actual INSERT columns need to exist in both destinations.
            if ($table['rows']) foreach (['primary', 'report'] as $kind) {
                if (!in_array($column, $schemas[$kind]['tables'][$name], true)) throw new LightemSetupException('Initial data column is unavailable in ' . $kind . ': ' . $name . '.' . $column . '.');
            }
        }
        foreach ($table['rows'] as $row) {
            if (!is_array($row) || !array_is_list($row) || count($row) !== count($columns)) throw new LightemSetupException('Initial data row shape is invalid for ' . $name . '.');
            foreach ($row as $value) if ($value !== null && !is_string($value)) throw new LightemSetupException('Initial data must preserve values as strings or null for ' . $name . '.');
            $rowCount++;
        }
    }
    foreach (['tableCount' => count($seen), 'rowCount' => $rowCount] as $key => $expected) {
        if (!is_int($meta[$key] ?? null) || !is_int($data[$key] ?? null) || $meta[$key] !== $expected || $data[$key] !== $expected) throw new LightemSetupException('Initial data counts do not match the release metadata.');
    }
    $counters = $data['tableAutoIncrement'] ?? [];
    if (!is_array($counters)) throw new LightemSetupException('Initial data next-ID metadata is invalid.');
    foreach ($counters as $name => $next) {
        if (!isset($seen[$name]) || !is_string($next) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $next)
            || (strlen($next) === 20 && strcmp($next, '18446744073709551615') > 0)) {
            throw new LightemSetupException('Initial data next-ID metadata is invalid.');
        }
    }
    $active = false;
    foreach ($data['tables'] as $table) if ($table['name'] === 'tbl_users_global_assignment') {
        $status = array_search('status', $table['columns'], true);
        $deleted = array_search('deletestatus', $table['columns'], true);
        if ($status === false || $deleted === false) continue;
        foreach ($table['rows'] as $row) if (strcasecmp(rtrim((string)$row[$status]), 'Active') === 0 && strcasecmp(rtrim((string)$row[$deleted]), 'Active') === 0) $active = true;
    }
    if (!$active) throw new LightemSetupException('Initial data has no active POS account. Restore a usable source account before building this installer.');
    return $data;
}

function lightemInitialDataHasRows(array $data, string $name): bool
{
    foreach ($data['tables'] as $table) if ($table['name'] === $name) return (bool)$table['rows'];
    return false;
}

/** Import only into a newly created, completely empty audited schema. */
function lightemImportInitialData(PDO $pdo, array $data, array $requiredTables): void
{
    if ($pdo->inTransaction()) throw new LightemSetupException('Initial data requires its own import transaction.');
    foreach ($requiredTables as $name => $columns) {
        if ($pdo->query('SELECT 1 FROM ' . lightemIdentifier($name) . ' LIMIT 1')->fetchColumn() !== false) throw new LightemSetupException('Initial data target is not empty: ' . $name . '. No rows were imported.');
    }
    $tables = [];
    foreach ($data['tables'] as $table) {
        if (!$table['rows']) continue;
        if (!isset($requiredTables[$table['name']]) || array_diff($table['columns'], $requiredTables[$table['name']])) throw new LightemSetupException('Initial data does not match the target schema.');
        $tables[$table['name']] = $table;
    }
    $counters = $data['tableAutoIncrement'] ?? [];
    $automatic = $pdo->query("SELECT TABLE_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND EXTRA LIKE '%auto_increment%'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($counters as $name => $next) {
        if (!isset($requiredTables[$name]) || !in_array($name, $automatic, true)
            || !is_string($next) || !preg_match('/\A[1-9][0-9]{0,19}\z/D', $next)
            || (strlen($next) === 20 && strcmp($next, '18446744073709551615') > 0)) throw new LightemSetupException('Initial data next-ID metadata does not match the target schema.');
    }
    $dependencies = [];
    foreach ($pdo->query('SELECT TABLE_NAME, REFERENCED_TABLE_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL')->fetchAll() as $key) {
        $dependencies[$key['TABLE_NAME']][$key['REFERENCED_TABLE_NAME']] = true;
    }
    $ordered = []; $visiting = []; $visited = [];
    $visit = static function (string $name) use (&$visit, &$ordered, &$visiting, &$visited, $dependencies, $tables): void {
        if (isset($visited[$name])) return;
        if (isset($visiting[$name])) throw new LightemSetupException('Initial data has a cyclic foreign-key dependency.');
        $visiting[$name] = true;
        foreach ($dependencies[$name] ?? [] as $parent => $_) if (isset($tables[$parent])) $visit($parent);
        unset($visiting[$name]); $visited[$name] = true; $ordered[] = $tables[$name];
    };
    foreach (array_keys($tables) as $name) $visit($name);
    $settings = $pdo->query('SELECT @@SESSION.sql_mode AS sql_mode, @@SESSION.time_zone AS time_zone, @@SESSION.foreign_key_checks AS foreign_key_checks')->fetch();
    $modes = array_values(array_filter(explode(',', (string)$settings['sql_mode']), static fn(string $mode): bool => !in_array(strtoupper($mode), ['NO_ZERO_DATE', 'NO_ZERO_IN_DATE'], true)));
    $modes = array_unique([...$modes, 'STRICT_ALL_TABLES', 'NO_AUTO_VALUE_ON_ZERO']);
    $tableName = ''; $rowNumber = 0;
    try {
        $pdo->exec('SET SESSION sql_mode=' . $pdo->quote(implode(',', $modes)));
        $pdo->exec("SET SESSION time_zone='+00:00'");
        $pdo->exec('SET SESSION foreign_key_checks=1');
        $pdo->beginTransaction();
        foreach ($ordered as $table) {
            $tableName = $table['name']; $rowNumber = 0;
            $columns = array_map('lightemIdentifier', $table['columns']);
            $stmt = $pdo->prepare('INSERT INTO ' . lightemIdentifier($tableName) . ' (' . implode(',', $columns) . ') VALUES (' . implode(',', array_fill(0, count($columns), '?')) . ')');
            foreach ($table['rows'] as $row) {
                $rowNumber++;
                foreach ($row as $index => $value) $stmt->bindValue($index + 1, $value, $value === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
                $stmt->execute();
                if ((int)$pdo->query('SHOW COUNT(*) WARNINGS')->fetchColumn() !== 0) throw new LightemSetupException('Initial data produced a conversion warning.');
            }
            if ((int)$pdo->query('SELECT COUNT(*) FROM ' . lightemIdentifier($tableName))->fetchColumn() !== count($table['rows'])) throw new LightemSetupException('Initial data row count verification failed.');
        }
        $pdo->commit();
        // These tables were verified empty before import and were created by
        // first-install provisioning. Preserve deleted-history high watermarks;
        // never pass through DDL from the source dump or run it in a transaction.
        foreach ($counters as $name => $next) {
            $tableName = $name; $rowNumber = 0;
            $pdo->exec('ALTER TABLE ' . lightemIdentifier($name) . ' AUTO_INCREMENT=' . $next);
            $check = $pdo->prepare('SELECT CAST(AUTO_INCREMENT AS CHAR) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
            $check->execute([$name]);
            if ((string)$check->fetchColumn() !== $next) throw new LightemSetupException('Initial data next-ID verification failed.');
        }
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        // SQL errors can include password hashes, tokens, or customer values.
        throw new LightemSetupException('Initial data import failed in ' . $tableName . ' at row ' . $rowNumber . '. No source database was changed; keep the protected recovery file.');
    } finally {
        $pdo->exec('SET SESSION sql_mode=' . $pdo->quote((string)$settings['sql_mode']));
        $pdo->exec('SET SESSION time_zone=' . $pdo->quote((string)$settings['time_zone']));
        $pdo->exec('SET SESSION foreign_key_checks=' . ((int)$settings['foreign_key_checks'] === 0 ? '0' : '1'));
    }
}
