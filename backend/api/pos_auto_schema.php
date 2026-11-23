<?php

declare(strict_types=1);

/** Public-safe error: API callers keep their existing JSON envelope and use HTTP 503. */
final class PosAutoSchemaException extends RuntimeException
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 503, $previous);
    }
}

/**
 * Create only the explicitly requested, reviewed tables and their FK parents.
 * Call after existing access checks and before starting a business transaction.
 * This never creates a database, adds columns, seeds accounts, or changes rows.
 */
function posEnsureTables(PDO|mysqli $connection, array $tables, string $catalog = 'primary'): void
{
    if ($tables === []) return;
    $definitions = posAutoSchemaCatalog($catalog);
    $ordered = [];
    $visiting = [];
    $visit = function ($name) use (&$visit, &$ordered, &$visiting, $definitions): void {
        if (!is_string($name) || !isset($definitions[$name])) {
            throw new PosAutoSchemaException('The requested POS table has no approved automatic schema. Update the backend schema files.');
        }
        if (isset($ordered[$name])) return;
        if (isset($visiting[$name])) throw new PosAutoSchemaException('The POS automatic schema catalog contains a dependency error.');
        $visiting[$name] = true;
        foreach ($definitions[$name]['depends'] as $dependency) $visit($dependency);
        unset($visiting[$name]);
        $ordered[$name] = $definitions[$name]['sql'];
    };
    foreach ($tables as $table) $visit($table);

    try {
        if ($connection instanceof PDO && $connection->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            throw new PosAutoSchemaException('Automatic POS table creation requires MySQL or MariaDB.');
        }
        $active = $connection instanceof PDO
            ? $connection->inTransaction()
            : (int)posAutoSchemaScalar($connection, 'SELECT @@session.in_transaction') !== 0;
        if ($active) {
            throw new PosAutoSchemaException('Required POS tables must be prepared before starting the transaction. No schema changes were made.');
        }
        $database = (string)posAutoSchemaScalar($connection, 'SELECT DATABASE()');
        if ($database === '') throw new PosAutoSchemaException('Select the existing POS database before preparing its tables.');

        // WeakMap is request-local and keyed by actual connection AND selected DB.
        // A different tenant/database never inherits another connection's results.
        static $checked;
        $checked ??= new WeakMap();
        $state = $checked[$connection] ?? [];
        $key = $catalog . ':' . $database;
        $known = $state[$key] ?? [];
        $required = array_values(array_diff(array_keys($ordered), array_keys($known)));
        if ($required === []) return;
        $present = posAutoSchemaPresent($connection, $required);
        foreach ($required as $name) {
            if (isset($present[$name]) && $present[$name] !== 'BASE TABLE') {
                throw new PosAutoSchemaException('A required POS table name is already used by a database view. Existing objects were preserved.');
            }
            if (isset($present[$name])) continue;
            // The SQL is from a shipped allowlist, never from an HTTP value.
            // IF NOT EXISTS makes simultaneous first requests safe.
            $creating = $name;
            if ($connection instanceof PDO) {
                if ($connection->exec($ordered[$name]) === false) throw new RuntimeException('CREATE failed.');
            } elseif ($connection->query($ordered[$name]) !== true) {
                throw new RuntimeException('CREATE failed.');
            }
        }
        $created = array_diff($required, array_keys($present));
        if ($created !== []) {
            $verified = posAutoSchemaPresent($connection, array_values($created));
            foreach ($created as $name) {
                if (($verified[$name] ?? '') !== 'BASE TABLE') throw new RuntimeException('Created table could not be verified.');
            }
        }
        foreach ($required as $name) $known[$name] = true;
        $state[$key] = $known;
        $checked[$connection] = $state;
    } catch (PosAutoSchemaException $error) {
        throw $error;
    } catch (Throwable $error) {
        error_log('POS automatic table preparation failed for ' . ($creating ?? 'metadata') . ' [' . get_class($error) . ':' . $error->getCode() . ']');
        throw new PosAutoSchemaException('Unable to create the required POS tables. Ask the database administrator to check schema compatibility and grant CREATE permission on this database, or import the supplied create-only SQL. Existing records were preserved.', $error);
    }
}

/** @return array<string,array{sql:string,depends:array}> */
function posAutoSchemaCatalog(string $catalog): array
{
    if (!in_array($catalog, ['primary', 'report'], true)) {
        throw new PosAutoSchemaException('Unknown POS schema catalog.');
    }
    static $catalogs = [];
    if (isset($catalogs[$catalog])) return $catalogs[$catalog];
    try {
        $file = __DIR__ . '/../src/pos-schema/' . $catalog . '.json';
        $raw = @file_get_contents($file);
        if ($raw === false) throw new RuntimeException('Catalog missing.');
        $value = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        if (($value['schemaVersion'] ?? null) !== 1 || ($value['catalog'] ?? null) !== $catalog || !is_array($value['tables'] ?? null)) {
            throw new RuntimeException('Catalog format invalid.');
        }
        foreach ($value['tables'] as $name => $entry) {
            if (!preg_match('/^[A-Za-z0-9_]+$/D', $name) || !is_array($entry['depends'] ?? null)
                || !is_string($entry['sql'] ?? null) || !str_starts_with($entry['sql'], 'CREATE TABLE IF NOT EXISTS `' . $name . '` (')
                || substr_count($entry['sql'], ';') !== 1 || !str_ends_with($entry['sql'], ';')) {
                throw new RuntimeException('Catalog statement invalid.');
            }
        }
        return $catalogs[$catalog] = $value['tables'];
    } catch (Throwable $error) {
        throw new PosAutoSchemaException('The POS automatic schema files are missing or invalid. Copy the complete backend, including src/pos-schema.', $error);
    }
}

function posAutoSchemaScalar(PDO|mysqli $connection, string $sql): mixed
{
    $result = $connection->query($sql);
    if ($result === false) throw new RuntimeException('Schema metadata query failed.');
    if ($result instanceof PDOStatement) return $result->fetchColumn();
    try { return $result->fetch_row()[0] ?? null; }
    finally { $result->free(); }
}

/** @return array<string,string> Names and kinds of only the requested objects. */
function posAutoSchemaPresent(PDO|mysqli $connection, array $tables): array
{
    $sql = 'SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('
        . implode(',', array_fill(0, count($tables), '?')) . ')';
    $statement = $connection->prepare($sql);
    if ($statement === false) throw new RuntimeException('Schema lookup preparation failed.');
    if ($connection instanceof PDO) {
        if (!$statement->execute($tables)) throw new RuntimeException('Schema lookup failed.');
        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    try {
        $statement->bind_param(str_repeat('s', count($tables)), ...$tables);
        if (!$statement->execute()) throw new RuntimeException('Schema lookup failed.');
        $result = $statement->get_result();
        if ($result === false) throw new RuntimeException('Schema lookup returned no result.');
        $found = [];
        while ($row = $result->fetch_assoc()) $found[$row['TABLE_NAME']] = $row['TABLE_TYPE'];
        $result->free();
        return $found;
    } finally { $statement->close(); }
}
