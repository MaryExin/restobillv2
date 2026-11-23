<?php
declare(strict_types=1);
require_once __DIR__ . '/PosBusinessSetupImport.php';

final class PosBusinessSetupError extends RuntimeException
{
    public function __construct(string $message, int $status, public string $errorCode, public array $errors = []) { parent::__construct($message, $status); }
}

/** Manual developer forms. The internal validator is shared with merge tests. */
final class PosBusinessSetup
{
    private PosBusinessSetupImport $merge;
    private string $database;
    private $beforeApply;
    private bool $committed = false;
    private const AUDIT_COLUMNS = ['usertracker', 'createdtime'];
    private const LABELS = [
        'tbl_main_business_category' => 'Business categories', 'tbl_main_corporations' => 'Corporations',
        'tbl_main_business_units' => 'Business units', 'lkp_sales_type' => 'Sales types',
        'tbl_pricing_by_sales_type' => 'Pricing by sales type',
    ];

    /** The optional callback is an in-process concurrency-test seam, never HTTP input. */
    public function __construct(private PDO $pdo, private string $secret, private string $actor, ?callable $beforeApply = null)
    {
        $this->merge = new PosBusinessSetupImport($pdo, $secret, $actor);
        $this->database = (string)$pdo->query('SELECT DATABASE()')->fetchColumn();
        $this->beforeApply = $beforeApply;
    }

    private function version(string $table, array $row): string
    {
        return hash_hmac('sha256', 'business-setup-form-v1.' . json_encode([$this->database, $this->actor, $table, $row], JSON_THROW_ON_ERROR), $this->secret);
    }

    private function record(string $table, array $row): array
    {
        $definition = PosBusinessSetupImport::definitions()[$table];
        $values = array_diff_key($row, array_flip([$definition['id'], ...self::AUDIT_COLUMNS]));
        return ['id' => (string)$row[$definition['id']], 'key' => array_intersect_key($row, array_flip($definition['key'])), 'values' => $values, 'version' => $this->version($table, $row)];
    }

    private static function options(array $rows, string $valueColumn, string $labelColumn): array
    {
        return array_map(static fn($row) => ['value' => (string)$row[$valueColumn], 'label' => (string)$row[$labelColumn] . ' (' . (string)$row[$valueColumn] . ')'], $rows);
    }

    private function fields(string $table, array $records, bool $allowUnknownDate): array
    {
        $definition = PosBusinessSetupImport::definitions()[$table]; $fields = [];
        foreach ($definition['columns'] as $column => $kind) {
            if (in_array($column, self::AUDIT_COLUMNS, true)) continue;
            $field = ['name' => $column, 'type' => in_array($column, ['Category_Description', 'Corp_Address', 'Unit_Address', 'Notes', 'Remarks'], true) ? 'textarea' : 'text',
                'required' => in_array($column, $definition['key'], true), 'immutable' => in_array($column, $definition['key'], true), 'default_value' => ''];
            if (is_int($kind)) $field['max_length'] = $kind;
            if (in_array($kind, ['color', 'corporation'], true)) {
                $field = array_replace($field, ['type' => 'number', 'required' => true, 'min' => $kind === 'color' ? 0 : 1,
                    'max' => $kind === 'color' ? 255 : 9007199254740991, 'step' => 1, 'default_value' => $kind === 'color' ? '0' : '']);
            } elseif ($kind === 'date') $field = array_replace($field, ['type' => 'date', 'required' => true, 'allow_unknown' => $allowUnknownDate,
                'hint' => $allowUnknownDate ? '' : 'Database settings require a valid opening date. Unknown dates are not available.']);
            if (in_array($column, ['Status', 'deletestatus'], true)) {
                $field['type'] = 'select'; $field['default_value'] = 'Active';
                $values = ['', 'Active', 'Inactive', 'Deleted'];
                foreach ($records[$table] as $row) if (!in_array((string)$row[$column], $values, true)) $values[] = (string)$row[$column];
                $field['options'] = array_map(static fn($value) => ['value' => $value, 'label' => $value === '' ? 'Unspecified' : $value], $values);
            }
            if ($table === 'tbl_main_business_units' && $column === 'Category_Code') {
                $field['type'] = 'select'; $field['options'] = self::options($records['tbl_main_business_category'], 'Category_Code', 'Category_Name');
            } elseif ($table === 'tbl_main_business_units' && $column === 'Corp_Code') {
                $field['type'] = 'select'; $field['options'] = [['value' => '', 'label' => 'Unassigned'], ...self::options($records['tbl_main_corporations'], 'Corp_Code', 'Corp_Name')];
            } elseif ($table === 'tbl_pricing_by_sales_type' && $column === 'busunitcode') {
                $field['type'] = 'select'; $field['options'] = self::options($records['tbl_main_business_units'], 'Unit_Code', 'Unit_Name');
            } elseif ($table === 'tbl_pricing_by_sales_type' && $column === 'sales_type_id') {
                $field['type'] = 'select'; $field['options'] = self::options($records['lkp_sales_type'], 'sales_type_id', 'description');
            }
            $fields[] = $field;
        }
        return $fields;
    }

    public function listing(): array
    {
        $records = $this->merge->readRecords(); $tables = [];
        $allowUnknownDate = !str_contains(strtoupper((string)$this->pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn()), 'NO_ZERO_DATE');
        foreach (PosBusinessSetupImport::definitions() as $table => $definition) {
            $tables[] = ['table' => $table, 'label' => self::LABELS[$table], 'key_columns' => $definition['key'],
                'fields' => $this->fields($table, $records, $allowUnknownDate), 'rows' => array_map(fn($row) => $this->record($table, $row), array_slice($records[$table], 0, 5000)),
                'row_count' => count($records[$table]), 'rows_truncated' => count($records[$table]) > 5000];
        }
        return ['tables' => $tables];
    }

    public function didCommit(): bool { return $this->committed; }

    public static function manualMessage(string $message): string
    {
        return str_replace(
            ['both the upload and existing records', 'Import product pricing separately before ordering.', 'before importing.', 'for atomic import.', 'CSV', 'upload'],
            ['the business setup records', 'Add product prices for this pricing category before ordering.', 'before saving.', 'to save these records safely.', 'form', 'form'],
            $message
        );
    }

    private static function issues(array $issues): array
    {
        foreach ($issues as &$issue) $issue['message'] = self::manualMessage((string)$issue['message']);
        unset($issue);
        return $issues;
    }

    private static function encodeRow(string $table, array $row): array
    {
        // No file or CSV API is exposed: this only reuses the audited typed-row
        // validation and atomic transaction engine inside the server.
        $stream = fopen('php://temp', 'w+');
        try {
            fputcsv($stream, array_keys($row), ',', '"', ''); fputcsv($stream, array_values($row), ',', '"', '');
            rewind($stream); return [$table => (string)stream_get_contents($stream)];
        } finally { fclose($stream); }
    }

    public function mutate(array $request): array
    {
        $this->committed = false;
        $action = $request['action'] ?? ''; $table = $request['table'] ?? '';
        if (!is_string($action) || !in_array($action, ['create', 'update'], true) || !is_string($table) || !isset(PosBusinessSetupImport::definitions()[$table])) throw new PosBusinessSetupError('Choose a supported setup table and create or update action.', 400, 'INVALID_REQUEST');
        $definition = PosBusinessSetupImport::definitions()[$table]; $values = $request['values'] ?? null;
        $visible = array_diff(array_keys($definition['columns']), self::AUDIT_COLUMNS);
        if (!is_array($values) || array_is_list($values) || array_diff(array_keys($values), $visible) || array_diff($visible, array_keys($values))) throw new PosBusinessSetupError('Send the displayed business fields only. Local IDs and audit fields cannot be edited.', 422, 'VALIDATION_ERROR');
        foreach ($values as $column => $value) {
            if (!is_string($value) && !is_int($value)) throw new PosBusinessSetupError('Fields must be text or whole-number strings; NULL is not supported.', 422, 'VALIDATION_ERROR', [['table' => $table, 'row' => 0, 'column' => $column, 'message' => 'Enter a value. Use an empty string for optional fields.']]);
            $values[$column] = (string)$value;
        }
        $id = $request['id'] ?? null; $version = $request['version'] ?? null;
        $original = null;
        if ($action === 'update') {
            if ((!is_string($id) && !is_int($id)) || !preg_match('/\A[0-9]+\z/D', (string)$id) || !is_string($version) || !preg_match('/\A[a-f0-9]{64}\z/D', $version)) throw new PosBusinessSetupError('Reload and select the record before editing.', 409, 'STALE_RECORD');
            foreach ($this->merge->readRecords()[$table] as $candidate) if ((string)$candidate[$definition['id']] === (string)$id) { $original = $candidate; break; }
            if (!$original) throw new PosBusinessSetupError('This record is no longer available. Reload the list.', 404, 'RECORD_NOT_FOUND');
        } elseif ($id !== null || $version !== null) throw new PosBusinessSetupError('Create does not accept an existing record ID or revision.', 400, 'INVALID_REQUEST');

        $row = [];
        foreach ($definition['columns'] as $column => $_) {
            if ($column === 'usertracker') $row[$column] = $original[$column] ?? $this->actor;
            elseif ($column === 'createdtime') $row[$column] = $original[$column] ?? (new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('Y-m-d H:i:s');
            else $row[$column] = $values[$column];
        }
        $guard = function (array $snapshot, array $incoming, callable $findByKey) use ($action, $table, $definition, $values, $id, $version): void {
            if ($action === 'create') {
                if ($findByKey($table, $incoming[$table][0]['values']) !== null) throw new PosBusinessSetupError('Duplicate entry', 409, 'DUPLICATE_ENTRY');
                return;
            }
            $current = null;
            foreach ($snapshot[$table] as $candidate) if ((string)$candidate[$definition['id']] === (string)$id) { $current = $candidate; break; }
            if (!$current || !hash_equals($this->version($table, $current), $version)) throw new PosBusinessSetupError('This record changed. Reload it before saving your edits.', 409, 'STALE_RECORD');
            foreach ($definition['key'] as $column) if ((string)$current[$column] !== $values[$column]) throw new PosBusinessSetupError('Business keys cannot be changed. Create a separate record instead.', 409, 'IMMUTABLE_KEY');
            $matched = $findByKey($table, $incoming[$table][0]['values']);
            if (!$matched || (string)$matched[$definition['id']] !== (string)$id) throw new PosBusinessSetupError('The business key no longer identifies this record. Reload before editing.', 409, 'IMMUTABLE_KEY');
        };
        $files = self::encodeRow($table, $row);
        try {
            $preview = $this->merge->preview($files, $guard);
            if (!$preview['valid']) throw new PosBusinessSetupError('Review the highlighted business fields.', 422, 'VALIDATION_ERROR', self::issues($preview['errors']));
            if ($this->beforeApply !== null) ($this->beforeApply)($action, $table, $row);
            $applied = $this->merge->apply($files, $preview['preview_token'], $guard);
        } catch (PosBusinessSetupError $error) { throw $error; }
        catch (RuntimeException $error) {
            if ($error->getCode() === 409) throw new PosBusinessSetupError('Setup records changed. Reload the lists and try again.', 409, 'STALE_RECORD');
            throw $error;
        }
        if (!$applied['valid']) throw new PosBusinessSetupError('Review the highlighted business fields.', 422, 'VALIDATION_ERROR', self::issues($applied['errors']));
        $this->committed = true;
        $changed = ($applied['tables'][0]['insert_count'] + $applied['tables'][0]['update_count']) > 0;
        $saved = $applied['saved_rows'][0]['row'];
        return ['changed' => $changed, 'duplicate' => !$changed, 'message' => $changed ? ($action === 'create' ? 'Record created.' : 'Changes saved.') : 'Duplicate entry',
            'row' => $this->record($table, $saved), 'warnings' => self::issues($applied['warnings'])];
    }
}
