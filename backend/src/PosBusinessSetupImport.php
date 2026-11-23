<?php
declare(strict_types=1);

final class PosBusinessSetupImport
{
    public const MAX_FILE_BYTES = 2097152;
    public const MAX_TOTAL_BYTES = 8388608;
    public const MAX_ROWS = 5000;
    private array $weights = [];
    private array $weightStatements = [];
    private array $collations = [];

    public function __construct(private PDO $pdo, private string $secret, private string $actor)
    {
        if ($secret === '' || $actor === '') throw new RuntimeException('Developer authentication is not configured.', 503);
        // mysqlnd's generic stringify path uses PHP's shortened float format.
        // Fetch native values and format DOUBLEs explicitly before reusing them.
        $this->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
    }

    /** Fixed audited table/column allowlist. ID and seq are source-local only. */
    public static function definitions(): array
    {
        return [
            'tbl_main_business_category' => ['id' => 'ID', 'key' => ['Category_Code'], 'columns' => [
                'Category_Code' => 100, 'Category_Name' => 100, 'Category_Description' => 100,
                'Print_Color1' => 'color', 'Print_Color2' => 'color', 'Print_Color3' => 'color', 'Status' => 100, 'Remarks' => 100]],
            'tbl_main_corporations' => ['id' => 'ID', 'key' => ['Corp_Code'], 'columns' => [
                'Corp_Code' => 'corporation', 'Corp_Name' => 1000, 'Corp_Address' => 1000, 'Corp_TIN' => 100, 'Status' => 100, 'Remarks' => 100]],
            'tbl_main_business_units' => ['id' => 'ID', 'key' => ['Category_Code', 'Unit_Code'], 'columns' => [
                'Category_Code' => 100, 'Corp_Code' => 255, 'Unit_Code' => 255, 'Unit_Name' => 500, 'Unit_TIN' => 500,
                'Unit_Address' => 500, 'Business_Type' => 255, 'VAT_Registration' => 255, 'Region_Name' => 100,
                'Area_Name' => 100, 'Notes' => 1000, 'MD' => 200, 'GM' => 200, 'BP' => 500, 'Code_2' => 100,
                'Status' => 100, 'Remarks' => 100, 'Date_Open' => 'date']],
            'lkp_sales_type' => ['id' => 'seq', 'key' => ['sales_type_id'], 'columns' => [
                'sales_type_id' => 45, 'description' => 45, 'deletestatus' => 45, 'usertracker' => 45, 'createdtime' => 45]],
            'tbl_pricing_by_sales_type' => ['id' => 'seq', 'key' => ['busunitcode', 'sales_type_id'], 'columns' => [
                'busunitcode' => 45, 'sales_type_id' => 45, 'pricing_category' => 45, 'deletestatus' => 45, 'usertracker' => 45, 'createdtime' => 'datetime']],
        ];
    }

    private static function issue(array &$issues, string $table, int $row, string $column, string $message): void
    {
        if (count($issues) < 100) $issues[] = compact('table', 'row', 'column', 'message');
    }

    private static function corporation(string $value): ?string
    {
        if (!preg_match('/\A[0-9]+(?:\.0+)?\z/D', $value)) return null;
        $value = ltrim(explode('.', $value)[0], '0');
        if ($value === '' || strlen($value) > 16 || (float)$value > 9007199254740991) return null;
        return $value;
    }

    /** fgetcsv accepts unfinished quotes; reject invalid RFC-style quoting first. */
    private static function csvSyntax(string &$contents): ?array
    {
        $state = 'start'; $row = 1; $length = strlen($contents); $normalized = '';
        for ($offset = 0; $offset < $length; $offset++) {
            $character = $contents[$offset];
            if ($state === 'quoted') {
                $normalized .= $character;
                if ($character === '"') {
                    if ($offset + 1 < $length && $contents[$offset + 1] === '"') { $normalized .= '"'; $offset++; }
                    else $state = 'closed';
                }
                continue;
            }
            $normalized .= $character === "\r" ? "\n" : $character;
            if ($character === ',' || $character === "\n" || $character === "\r") {
                $state = 'start';
                if ($character !== ',') {
                    $row++;
                    if ($character === "\r" && $offset + 1 < $length && $contents[$offset + 1] === "\n") $offset++;
                }
            } elseif ($character === '"') {
                if ($state !== 'start') return [$row, 'Malformed CSV quoting. Quote the entire field and double any quotes inside it.'];
                $state = 'quoted';
            } elseif ($state === 'closed') {
                return [$row, 'Unexpected text after a quoted CSV field.'];
            } else $state = 'unquoted';
        }
        if ($state === 'quoted') return [$row, 'Unterminated quoted CSV field.'];
        $contents = $normalized;
        return null;
    }

    public static function parseFiles(array $files, bool $allowZeroDates = true): array
    {
        $definitions = self::definitions(); $rows = []; $errors = []; $warnings = []; $total = 0;
        if (!$files) self::issue($errors, '', 0, '', 'Select at least one CSV file.');
        foreach ($files as $table => $contents) {
            if (!isset($definitions[$table])) self::issue($errors, (string)$table, 0, '', 'This table is not permitted.');
            if (is_string($contents)) $total += strlen($contents);
        }
        if ($total > self::MAX_TOTAL_BYTES) self::issue($errors, '', 0, '', 'The five CSV files exceed the 8 MiB total limit.');
        foreach ($definitions as $table => $definition) {
            $rows[$table] = [];
            if (!array_key_exists($table, $files)) continue;
            if (!is_string($files[$table])) { self::issue($errors, $table, 0, '', 'CSV contents must be text.'); continue; }
            $contents = $files[$table];
            if (strlen($contents) > self::MAX_FILE_BYTES) { self::issue($errors, $table, 0, '', 'CSV exceeds the 2 MiB file limit.'); continue; }
            if (!mb_check_encoding($contents, 'UTF-8') || str_contains($contents, "\0")) { self::issue($errors, $table, 0, '', 'CSV must contain UTF-8 text without NUL bytes.'); continue; }
            $contents = preg_replace('/\A\xEF\xBB\xBF/', '', $contents);
            $syntax = self::csvSyntax($contents);
            if ($syntax !== null) { self::issue($errors, $table, $syntax[0], '', $syntax[1]); continue; }
            $stream = fopen('php://temp', 'w+'); fwrite($stream, $contents); rewind($stream);
            try {
                $headers = fgetcsv($stream, 0, ',', '"', '');
                if (!is_array($headers)) { self::issue($errors, $table, 1, '', 'CSV is empty.'); continue; }
                $headers = array_map(static fn($v) => trim((string)$v), $headers);
                $allowed = [$definition['id'], ...array_keys($definition['columns'])];
                if (count(array_unique($headers)) !== count($headers) || array_diff($headers, $allowed) || array_diff(array_keys($definition['columns']), $headers)) {
                    self::issue($errors, $table, 1, '', 'Headers must match this table template. Only the local ID/seq column may be omitted.'); continue;
                }
                $line = 1;
                while (($values = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                    $line++;
                    if (count($errors) >= 100) break;
                    if (count($values) === 1 && ($values[0] === null || $values[0] === '')) continue;
                    if (count($rows[$table]) >= self::MAX_ROWS) { self::issue($errors, $table, $line, '', 'CSV exceeds the 5,000-row limit.'); break; }
                    if (count($values) !== count($headers)) { self::issue($errors, $table, $line, '', 'Row has a different number of fields from its header.'); continue; }
                    $input = array_combine($headers, $values); $row = []; $before = count($errors);
                    foreach ($definition['columns'] as $column => $type) {
                        // Descriptive text is kept byte-for-byte. Only business
                        // keys and typed numeric/date input trim outer spacing.
                        $value = (string)$input[$column];
                        if (in_array($column, $definition['key'], true) || !is_int($type)) $value = trim($value);
                        if ($value === '\\N') { self::issue($errors, $table, $line, $column, 'This column does not allow NULL.'); continue; }
                        if (is_int($type)) {
                            if (mb_strlen($value, 'UTF-8') > $type) self::issue($errors, $table, $line, $column, "Maximum length is {$type} characters.");
                            if (str_starts_with($table, 'tbl_main_') && mb_convert_encoding(mb_convert_encoding($value, 'Windows-1252', 'UTF-8'), 'UTF-8', 'Windows-1252') !== $value) self::issue($errors, $table, $line, $column, 'This existing Latin-1 table cannot store these characters.');
                        } elseif ($type === 'corporation') {
                            $numeric = self::corporation($value);
                            if ($numeric === null) self::issue($errors, $table, $line, $column, 'Corporation code must be a positive whole number within the exact numeric range.');
                            else $value = $numeric;
                        } elseif ($type === 'color') {
                            if (!preg_match('/\A\d+(?:\.0+)?\z/D', $value) || (float)$value > 255) self::issue($errors, $table, $line, $column, 'Color channel must be a whole number from 0 to 255.');
                            else $value = (string)(int)$value;
                        } else {
                            $format = $type === 'date' ? 'Y-m-d' : 'Y-m-d H:i:s';
                            $date = DateTimeImmutable::createFromFormat('!' . $format, $value);
                            if ($type === 'date' && $value === '0000-00-00' && $allowZeroDates) {
                                self::issue($warnings, $table, $line, $column, 'Legacy unknown opening date is retained as 0000-00-00.');
                            } elseif (!$date || $date->format($format) !== $value || (int)substr($value, 0, 4) < 1000) {
                                self::issue($errors, $table, $line, $column, 'Use ' . $format . '. Unknown zero dates are accepted only when database settings permit them.');
                            }
                        }
                        if (in_array($column, $definition['key'], true) && $value === '') self::issue($errors, $table, $line, $column, 'A business key is required.');
                        $row[$column] = $value;
                    }
                    if ($table === 'tbl_main_business_units' && isset($row['Corp_Code'])) {
                        $reference = trim($row['Corp_Code']);
                        if ($reference !== '' && self::corporation($reference) === null) self::issue($errors, $table, $line, 'Corp_Code', 'Corporation reference must be blank (unassigned) or a positive numeric corporation code.');
                    }
                    if (count($errors) < 100 && count($errors) === $before) $rows[$table][] = ['row' => $line, 'values' => $row];
                }
            } finally { fclose($stream); }
        }
        return compact('rows', 'errors', 'warnings');
    }

    public function preview(array $files, ?callable $guard = null): array { return $this->execute($files, null, $guard); }
    public function apply(array $files, string $token, ?callable $guard = null): array { return $this->execute($files, $token, $guard); }

    private function fetchRows(string $table, bool $lock = false, ?array $key = null): array
    {
        $definition = self::definitions()[$table] ?? null;
        if (!$definition) throw new InvalidArgumentException('Unsupported setup table.');
        $columns = implode(',', array_map(static fn($c) => '`' . $c . '`', [$definition['id'], ...array_keys($definition['columns'])]));
        $sql = 'SELECT ' . $columns . ' FROM `' . $table . '`'; $parameters = [];
        if ($key !== null) {
            $sql .= ' WHERE ' . implode(' AND ', array_map(static fn($column) => '`' . $column . '`=?', $definition['key']));
            foreach ($definition['key'] as $column) $parameters[] = $key[$column];
        }
        $sql .= ' ORDER BY `' . $definition['id'] . '`' . ($lock ? ' FOR UPDATE' : '');
        $statement = $this->pdo->prepare($sql); $statement->execute($parameters);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) foreach ($row as &$value) if (is_float($value)) $value = sprintf(floor($value) === $value ? '%.0f' : '%.17g', $value);
        unset($row, $value);
        return $rows;
    }

    public function readRecords(): array
    {
        $this->schema(); $this->pdo->beginTransaction();
        try {
            $records = [];
            foreach (self::definitions() as $table => $_) $records[$table] = $this->fetchRows($table);
            $this->pdo->commit(); return $records;
        } catch (Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
    }

    public function recordByKey(string $table, array $key): ?array
    {
        $rows = $this->fetchRows($table, false, $key);
        if (count($rows) > 1) throw new RuntimeException('Business key is ambiguous. Resolve duplicate records before editing.', 409);
        return $rows[0] ?? null;
    }

    private function key(string $table, array $row, ?array $columns = null): string
    {
        $parts = [];
        foreach ($columns ?? self::definitions()[$table]['key'] as $column) {
            $value = $table === 'tbl_main_corporations' && $column === 'Corp_Code' && is_float($row[$column])
                ? sprintf(floor($row[$column]) === $row[$column] ? '%.0f' : '%.17g', $row[$column]) : (string)$row[$column];
            if ($table === 'tbl_main_corporations' && $column === 'Corp_Code') { $parts[] = self::corporation(trim($value)) ?? $value; continue; }
            $collation = $this->collations[$table][$column] ?? 'utf8mb4_general_ci';
            $cache = $collation . "\0" . $value;
            if (!isset($this->weights[$cache])) {
                if (!isset($this->weightStatements[$collation])) {
                    if (!preg_match('/\A([a-zA-Z0-9]+)_[a-zA-Z0-9_]+\z/D', $collation, $match)) throw new RuntimeException('Unsupported import column collation.', 503);
                    $this->weightStatements[$collation] = $this->pdo->prepare('SELECT HEX(WEIGHT_STRING(RTRIM(CONVERT(? USING ' . $match[1] . ')) COLLATE ' . $collation . '))');
                }
                $statement = $this->weightStatements[$collation]; $statement->execute([$value]);
                $this->weights[$cache] = (string)$statement->fetchColumn();
            }
            $parts[] = $this->weights[$cache];
        }
        return json_encode($parts, JSON_THROW_ON_ERROR);
    }

    private function schema(): string
    {
        $database = (string)$this->pdo->query('SELECT DATABASE()')->fetchColumn();
        $engine = $this->pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
        $columns = $this->pdo->prepare('SELECT COLUMN_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME=?');
        foreach (self::definitions() as $table => $definition) {
            $engine->execute([$database, $table]);
            if (strtoupper((string)$engine->fetchColumn()) !== 'INNODB') throw new RuntimeException('All five setup tables must exist and use InnoDB for atomic import.', 503);
            $columns->execute([$database, $table]); $found = [];
            foreach ($columns->fetchAll(PDO::FETCH_ASSOC) as $column) { $found[] = $column['COLUMN_NAME']; $this->collations[$table][$column['COLUMN_NAME']] = $column['COLLATION_NAME']; }
            if (array_diff([$definition['id'], ...array_keys($definition['columns'])], $found)) throw new RuntimeException('A setup table does not match the supported columns.', 503);
        }
        return $database;
    }

    private static function base64(string $value): string { return rtrim(strtr(base64_encode($value), '+/', '-_'), '='); }
    private function sign(array $payload): string
    {
        $body = self::base64(json_encode($payload, JSON_THROW_ON_ERROR));
        return $body . '.' . self::base64(hash_hmac('sha256', 'business-setup-import-v1.' . $body, $this->secret, true));
    }
    private function verifyToken(string $token): array
    {
        if (strlen($token) > 4096 || substr_count($token, '.') !== 1) throw new RuntimeException('Preview this upload before applying it.', 409);
        [$body, $signature] = explode('.', $token);
        if (!hash_equals(self::base64(hash_hmac('sha256', 'business-setup-import-v1.' . $body, $this->secret, true)), $signature)) throw new RuntimeException('The import preview is invalid. Preview these files again.', 409);
        $payload = json_decode((string)base64_decode(strtr($body, '-_', '+/'), true), true);
        if (!is_array($payload) || ($payload['actor'] ?? '') !== $this->actor || !is_int($payload['expires'] ?? null) || $payload['expires'] < time()) throw new RuntimeException('The import preview expired or belongs to another developer. Preview again.', 409);
        return $payload;
    }

    private function execute(array $files, ?string $token, ?callable $guard = null): array
    {
        $apply = $token !== null; $proof = $apply ? $this->verifyToken($token) : null;
        $database = $this->schema();
        $sqlMode = strtoupper((string)$this->pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn());
        $parsed = self::parseFiles($files, !str_contains($sqlMode, 'NO_ZERO_DATE'));
        $result = ['valid' => false, 'mode' => 'merge', 'applied' => false, 'tables' => [], 'errors' => $parsed['errors'], 'warnings' => $parsed['warnings'], 'preview_token' => null, 'expires_at' => null];
        foreach (self::definitions() as $table => $_) if (isset($files[$table])) $result['tables'][] = ['table' => $table, 'row_count' => count($parsed['rows'][$table]), 'insert_count' => 0, 'update_count' => 0, 'duplicate_count' => 0, 'unchanged_count' => 0, 'rows' => [], 'rows_truncated' => false];
        if ($result['errors']) return $result;
        $fileHash = hash('sha256', json_encode($parsed['rows'], JSON_THROW_ON_ERROR));
        $this->pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->pdo->beginTransaction();
        try {
            $existing = []; $snapshot = [];
            foreach (self::definitions() as $table => $definition) {
                $snapshot[$table] = $this->fetchRows($table, $apply);
                $existing[$table] = [];
                foreach ($snapshot[$table] as $row) {
                    $key = $this->key($table, $row);
                    if (isset($existing[$table][$key])) self::issue($result['errors'], $table, 0, '', 'Existing rows have an ambiguous business key. Resolve duplicates before importing.');
                    $existing[$table][$key] = $row;
                }
            }
            if ($guard !== null) $guard($snapshot, $parsed['rows'], fn(string $table, array $values) => $existing[$table][$this->key($table, $values)] ?? null);
            $stateHash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
            if ($apply && (($proof['database'] ?? '') !== $database || ($proof['files'] ?? '') !== $fileHash || ($proof['state'] ?? '') !== $stateHash)) throw new RuntimeException('The files or setup records changed since preview. Preview again before applying.', 409);
            $effective = $existing; $operations = []; $incomingKeys = [];
            foreach (self::definitions() as $table => $definition) {
                foreach ($parsed['rows'][$table] as $input) {
                    $row = $input['values']; $key = $this->key($table, $row);
                    if (isset($incomingKeys[$table][$key])) { self::issue($result['errors'], $table, $input['row'], '', 'Duplicate entry: this business key appears more than once in the CSV.'); continue; }
                    $incomingKeys[$table][$key] = true;
                    $old = $existing[$table][$key] ?? null;
                    if ($old) foreach ($definition['key'] as $column) $row[$column] = $old[$column];
                    $effective[$table][$key] = $row;
                    $changed = !$old;
                    if ($old) foreach ($row as $column => $value) if ((string)$old[$column] !== (string)$value) { $changed = true; break; }
                    $operations[] = ['table' => $table, 'row' => $input['row'], 'values' => $row, 'id' => $old[$definition['id']] ?? null, 'action' => !$old ? 'insert' : ($changed ? 'update' : 'unchanged')];
                }
            }
            $this->references($effective, $operations, $result);
            foreach ($operations as $operation) foreach ($result['tables'] as &$summary) if ($summary['table'] === $operation['table']) {
                $summary[$operation['action'] . '_count']++;
                $duplicate = $operation['action'] === 'unchanged';
                if ($duplicate) $summary['duplicate_count']++;
                if (count($summary['rows']) < 100) {
                    $rowKey = array_intersect_key($operation['values'], array_flip(self::definitions()[$operation['table']]['key']));
                    $summary['rows'][] = ['row' => $operation['row'], 'status' => $duplicate ? 'duplicate' : $operation['action'], 'key' => $rowKey, 'message' => $duplicate ? 'Duplicate entry' : ''];
                } else $summary['rows_truncated'] = true;
            }
            unset($summary);
            if ($result['errors']) { $this->pdo->rollBack(); return $result; }
            if ($apply) {
                foreach ($operations as $operation) {
                    if ($operation['action'] === 'unchanged') continue;
                    $table = $operation['table']; $values = $operation['values']; $columns = array_keys($values);
                    if ($operation['action'] === 'insert') {
                        $sql = 'INSERT INTO `' . $table . '` (`' . implode('`,`', $columns) . '`) VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')';
                        $parameters = array_values($values);
                    } else {
                        foreach (self::definitions()[$table]['key'] as $column) unset($values[$column]);
                        $columns = array_keys($values);
                        $sql = 'UPDATE `' . $table . '` SET ' . implode(',', array_map(static fn($c) => '`' . $c . '`=?', $columns)) . ' WHERE `' . self::definitions()[$table]['id'] . '`=?';
                        $parameters = [...array_values($values), $operation['id']];
                    }
                    $this->pdo->prepare($sql)->execute($parameters);
                }
            }
            $savedRows = [];
            if ($apply && $guard !== null) {
                foreach ($operations as $operation) {
                    $saved = $this->fetchRows($operation['table'], false, $operation['values']);
                    if (count($saved) !== 1) throw new RuntimeException('The saved business key is ambiguous. Reload the records.', 409);
                    $savedRows[] = ['table' => $operation['table'], 'row' => $saved[0]];
                }
            }
            $this->pdo->commit(); $result['valid'] = true; $result['applied'] = $apply;
            if ($apply && $guard !== null) $result['saved_rows'] = $savedRows;
            if (!$apply) {
                $expires = time() + 900;
                $result['preview_token'] = $this->sign(['actor' => $this->actor, 'database' => $database, 'files' => $fileHash, 'state' => $stateHash, 'expires' => $expires]);
                $result['expires_at'] = gmdate('c', $expires);
            }
            return $result;
        } catch (Throwable $error) { if ($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $error; }
    }

    private function references(array $effective, array $operations, array &$result): void
    {
        $units = []; $sales = $effective['lkp_sales_type']; $categories = $effective['tbl_main_business_category']; $corporations = $effective['tbl_main_corporations'];
        foreach ($effective['tbl_main_business_units'] as $row) {
            // Pricing's collation decides which unit codes its lookup aliases.
            // It can differ from the older Latin-1 business-unit table.
            $unit = $this->key('tbl_pricing_by_sales_type', ['busunitcode' => $row['Unit_Code']], ['busunitcode']);
            if (isset($units[$unit])) self::issue($result['errors'], 'tbl_main_business_units', 0, 'Unit_Code', 'Unit code is ambiguous across categories. Pricing requires one unique unit code.');
            $units[$unit] = $row;
        }
        $activeDescriptions = [];
        foreach ($effective['tbl_pricing_by_sales_type'] as $row) {
            $salesKey = $this->key('lkp_sales_type', $row);
            $type = $sales[$salesKey] ?? null;
            if (!$type || strcasecmp(trim((string)$row['deletestatus']), 'Active') !== 0 || strcasecmp(trim((string)$type['deletestatus']), 'Active') !== 0) continue;
            $key = $this->key('tbl_pricing_by_sales_type', $row, ['busunitcode']) . ':' . $this->key('lkp_sales_type', $type, ['description']);
            if (isset($activeDescriptions[$key])) self::issue($result['errors'], 'tbl_pricing_by_sales_type', 0, 'sales_type_id', 'A unit has multiple active pricing mappings for the same sales-type description.');
            $activeDescriptions[$key] = true;
        }
        $pricingCodes = [];
        foreach ($operations as $operation) {
            $table = $operation['table']; $row = $operation['values']; $line = $operation['row'];
            if ($table === 'tbl_main_business_units') {
                if (!isset($categories[$this->key('tbl_main_business_category', $row)])) self::issue($result['errors'], $table, $line, 'Category_Code', 'Category code is missing from both the upload and existing records.');
                if (trim((string)$row['Corp_Code']) !== '' && !isset($corporations[$this->key('tbl_main_corporations', $row)])) self::issue($result['errors'], $table, $line, 'Corp_Code', 'Corporation code is missing from both the upload and existing records.');
            } elseif ($table === 'tbl_pricing_by_sales_type') {
                if (!isset($units[$this->key('tbl_pricing_by_sales_type', $row, ['busunitcode'])])) self::issue($result['errors'], $table, $line, 'busunitcode', 'Business unit is missing from both the upload and existing records.');
                if (!isset($sales[$this->key('lkp_sales_type', $row)])) self::issue($result['errors'], $table, $line, 'sales_type_id', 'Sales type is missing from both the upload and existing records.');
                if (!isset($pricingCodes[$row['pricing_category']])) {
                    $statement = $this->pdo->prepare('SELECT 1 FROM tbl_pricing_details WHERE pricing_code=? LIMIT 1'); $statement->execute([$row['pricing_category']]);
                    if ($statement->fetchColumn() === false) self::issue($result['warnings'], $table, $line, 'pricing_category', 'No product prices currently use this pricing category. Import product pricing separately before ordering.');
                    $pricingCodes[$row['pricing_category']] = true;
                }
            }
        }
    }
}
