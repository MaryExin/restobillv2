<?php
declare(strict_types=1);

// Only these reviewed additive changes may pass an existing-store preflight.
// No existing rows, financial values, accounts, or configuration are rewritten.
const LIGHTEM_FEATURE_TABLES = [
    'tbl_pos_qr_hosts', 'tbl_pos_qr_orders', 'tbl_pos_qr_order_items',
    'tbl_pos_product_groups', 'tbl_pos_product_group_aliases',
    'tbl_pos_product_group_selections', 'tbl_pos_product_group_sizes',
    'tbl_pos_product_group_size_components', 'tbl_pos_product_group_size_prices',
    'tbl_pos_developer_account', 'tbl_pos_permissions', 'tbl_pos_roles', 'tbl_pos_role_permissions',
];
const LIGHTEM_FEATURE_COLUMNS = [
    'tbl_pos_qr_orders' => ['continuation_order_id'],
    'tbl_pos_transactions_detailed' => ['item_instruction'],
    'tbl_pos_transactions_discounts' => ['vat_exemption'],
];

function lightemFeatureSchema(PDO $pdo, string $database): array
{
    $query = $pdo->prepare('SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?');
    $query->execute([$database]);
    $present = [];
    foreach ($query->fetchAll() as $row) $present[$row['TABLE_NAME']][$row['COLUMN_NAME']] = true;
    return $present;
}

/** Called only by the authorized provision/import phase, never by preflight. */
function lightemApplyFeatureUpgrades(PDO $pdo, string $database, string $payload, string $kind): array
{
    $schemas = lightemSchemaRequirements($payload);
    lightemVerifySchema($pdo, $database, $schemas[$kind]['tables'], $kind, true, true);
    $manifest = lightemJson($payload . '/database/schema-manifest.json');
    $file = $payload . '/database/feature-upgrades.sql';
    if (!is_file($file) || !hash_equals((string)($manifest['featureUpgrades']['sha256'] ?? ''), hash_file('sha256', $file))) {
        throw new LightemSetupException('Reviewed feature migration integrity check failed.');
    }
    $present = lightemFeatureSchema($pdo, $database);
    $applied = [];
    foreach (lightemSqlStatements((string)file_get_contents($file)) as $sql) {
        if (preg_match('/\ACREATE\s+TABLE\s+IF\s+NOT\s+EXISTS\s+`([A-Za-z0-9_]+)`/i', $sql, $match)) {
            $table = $match[1];
            if (!in_array($table, LIGHTEM_FEATURE_TABLES, true)) throw new LightemSetupException('Unreviewed feature table.');
            if (!array_key_exists($table, $schemas[$kind]['tables'])) continue;
            if (!isset($present[$table])) {
                $pdo->exec($sql);
                $applied[] = $table;
                $present = lightemFeatureSchema($pdo, $database);
            }
        } elseif (preg_match('/\AALTER\s+TABLE\s+`([A-Za-z0-9_]+)`\s+ADD\s+COLUMN\s+`([A-Za-z0-9_]+)`/i', $sql, $match)) {
            [, $table, $column] = $match;
            if (!in_array($column, LIGHTEM_FEATURE_COLUMNS[$table] ?? [], true)) throw new LightemSetupException('Unreviewed feature column.');
            if (!isset($present[$table][$column])) {
                $pdo->exec($sql);
                $applied[] = $table . '.' . $column;
                $present[$table][$column] = true;
            }
        } else {
            throw new LightemSetupException('Feature migrations may only create reviewed tables or add reviewed columns.');
        }
    }
    lightemVerifySchema($pdo, $database, $schemas[$kind]['tables'], $kind, true);
    return $applied;
}
