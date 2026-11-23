<?php
declare(strict_types=1);

// Run only through the disposable, XAMPP-denied smoke-business-import.py runner.
require_once __DIR__ . '/../../installer/common/provision.php';
require_once __DIR__ . '/../../installer/common/database-admin.php';
require_once __DIR__ . '/../src/PosBusinessSetupImport.php';
require_once __DIR__ . '/../src/PosSalesTypePricing.php';
require_once __DIR__ . '/../src/PosBusinessSetup.php';

$options = getopt('', ['fixture:', 'port:', 'verify-http']);
$fixture = realpath((string)($options['fixture'] ?? ''));
if (!$fixture || !preg_match('~/lightem-business-importtest-[A-Za-z0-9_-]+$~', $fixture)) {
    throw new RuntimeException('A disposable business import fixture is required.');
}
$port = lightemDatabasePort($options['port'] ?? 0);
$config = ['host' => '127.0.0.1', 'port' => $port, 'user' => 'root', 'pass' => lightemReadRootPassword($fixture . '/root.txt')];
$admin = lightemConnect($config);
lightemVerifyPrivateDatabase($admin, $fixture . '/data', $port);
if (isset($options['verify-http'])) {
    $primary = lightemConnect($config, 'fixture_business_import');
    $report = lightemConnect($config, 'reports_database');
    $expected = json_decode((string)file_get_contents($fixture . '/http-expectations.json'), true, 512, JSON_THROW_ON_ERROR);
    foreach ($expected['corporations'] as $row) {
        $statement = $primary->prepare('SELECT CAST(ID AS DECIMAL(65,0)) AS id, CAST(Corp_Code AS DECIMAL(65,0)) AS code, Corp_Name AS name FROM tbl_main_corporations WHERE Corp_Code=?');
        $statement->execute([$row['code']]);
        if ($statement->fetchAll(PDO::FETCH_ASSOC) !== [$row]) throw new RuntimeException('HTTP form result did not match the actual primary database.');
    }
    if ((int)$primary->query('SELECT COUNT(*) FROM tbl_main_corporations WHERE Corp_Code=304')->fetchColumn() !== 0
        || $report->query('SELECT value FROM import_report_sentinel WHERE id=1')->fetchColumn() !== 'report must remain unchanged'
        || $primary->query('SELECT value FROM import_unrelated_sentinel WHERE id=1')->fetchColumn() !== 'unrelated primary rows remain') {
        throw new RuntimeException('HTTP form writes changed a protected key or unrelated database records.');
    }
    echo "PASS actual database confirms manual form edits, immutable keys and report isolation\n";
    exit;
}
foreach (['fixture_business_import', 'reports_database'] as $database) {
    $exists = $admin->prepare('SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME=?');
    $exists->execute([$database]);
    if ((int)$exists->fetchColumn() !== 0) throw new RuntimeException('The disposable database must be unused.');
    $admin->exec('CREATE DATABASE ' . lightemIdentifier($database) . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci');
}
$pdo = lightemConnect($config, 'fixture_business_import');
$schema = __DIR__ . '/../../installer/schema/primary.sql';
lightemImportSql($pdo, $schema, hash_file('sha256', $schema));
lightemSeedStore($pdo);
$pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
$report = lightemConnect($config, 'reports_database');
$report->exec('CREATE TABLE import_report_sentinel (id INT PRIMARY KEY, value VARCHAR(100))');
$report->exec("INSERT INTO import_report_sentinel VALUES (1,'report must remain unchanged')");
$pdo->exec('CREATE TABLE import_unrelated_sentinel (id INT PRIMARY KEY, value VARCHAR(100))');
$pdo->exec("INSERT INTO import_unrelated_sentinel VALUES (1,'unrelated primary rows remain')");

$checks = 0;
function importCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $checks++;
    echo 'PASS ' . $label . PHP_EOL;
}
function importRejects(callable $callback, string $fragment, string $label, ?int $code = null): void {
    try { $callback(); } catch (Throwable $error) {
        importCheck(str_contains($error->getMessage(), $fragment) && ($code === null || (int)$error->getCode() === $code), $label);
        return;
    }
    throw new RuntimeException('FAIL ' . $label . ': unexpectedly succeeded');
}
function importCsv(array $rows): string {
    $stream = fopen('php://temp', 'w+');
    fputcsv($stream, array_keys($rows[0]), ',', '"', '');
    foreach ($rows as $row) fputcsv($stream, array_values($row), ',', '"', '');
    rewind($stream); $contents = stream_get_contents($stream); fclose($stream);
    return $contents;
}
function importFiles(array $rowsByTable): array {
    return array_map(static fn(array $rows): string => importCsv($rows), $rowsByTable);
}
function importSummary(array $result, string $table): array {
    foreach ($result['tables'] ?? [] as $summary) if ($summary['table'] === $table) return $summary;
    throw new RuntimeException('Missing table summary: ' . $table);
}
function importIssues(array $result, string $fragment): bool {
    foreach ($result['errors'] ?? [] as $issue) if (str_contains(strtolower($issue['message']), strtolower($fragment))) return true;
    return false;
}
function importRowsSnapshot(PDO $connection): array {
    $result = [];
    foreach ($connection->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
        $rows = array_map('serialize', $connection->query('SELECT * FROM ' . lightemIdentifier($table))->fetchAll(PDO::FETCH_ASSOC));
        sort($rows, SORT_STRING); $result[$table] = $rows;
    }
    ksort($result, SORT_STRING);
    return $result;
}
function importCategory(string $code, string $name = 'Fixture category'): array {
    return ['ID' => '1', 'Category_Code' => $code, 'Category_Name' => $name, 'Category_Description' => '',
        'Print_Color1' => '86', 'Print_Color2' => '138', 'Print_Color3' => '255', 'Status' => 'Active', 'Remarks' => ''];
}
function importCorporation(string $code, string $name = 'Fixture corporation'): array {
    return ['ID' => '1', 'Corp_Code' => $code, 'Corp_Name' => $name, 'Corp_Address' => "Line one, suite 2\nLine two",
        'Corp_TIN' => '', 'Status' => 'Active', 'Remarks' => ''];
}
function importUnit(string $category, string $unit, string $corporation = '201'): array {
    return ['ID' => '1', 'Category_Code' => $category, 'Corp_Code' => $corporation, 'Unit_Code' => $unit,
        'Unit_Name' => 'Fixture branch', 'Unit_TIN' => '', 'Unit_Address' => "Address, building\nSecond line",
        'Business_Type' => 'Restaurant', 'VAT_Registration' => 'VAT Registered', 'Region_Name' => '', 'Area_Name' => '',
        'Notes' => '  preserve descriptive whitespace  ', 'MD' => '', 'GM' => '', 'BP' => '', 'Code_2' => '',
        'Status' => 'Active', 'Remarks' => '', 'Date_Open' => '0000-00-00'];
}
function importSalesType(string $id, string $description = 'DINE IN'): array {
    return ['seq' => '1', 'sales_type_id' => $id, 'description' => $description, 'deletestatus' => 'Active',
        'usertracker' => 'FIXTURE', 'createdtime' => 'legacy timestamp kept'];
}
function importPricing(string $unit, string $sales, string $pricing): array {
    return ['seq' => '1', 'busunitcode' => $unit, 'sales_type_id' => $sales, 'pricing_category' => $pricing,
        'deletestatus' => 'Active', 'usertracker' => 'FIXTURE', 'createdtime' => '2026-11-13 08:00:00'];
}

$unrelatedCorporation = importCorporation('99', 'Existing unrelated corporation');
unset($unrelatedCorporation['ID']);
lightemInsert($pdo, 'tbl_main_corporations', $unrelatedCorporation);
$service = new PosBusinessSetupImport($pdo, 'isolated-import-signing-key', 'fixture-developer');
$original = importRowsSnapshot($pdo);
$reportOriginal = importRowsSnapshot($report);
$generic = [
    'category' => $pdo->query("SELECT * FROM tbl_main_business_category WHERE Category_Code='GEN'")->fetch(PDO::FETCH_ASSOC),
    'unit' => $pdo->query("SELECT * FROM tbl_main_business_units WHERE Unit_Code='1001'")->fetch(PDO::FETCH_ASSOC),
    'sales' => $pdo->query("SELECT * FROM lkp_sales_type WHERE sales_type_id LIKE 'ST-LOCAL-%' ORDER BY seq")->fetchAll(PDO::FETCH_ASSOC),
    'pricing' => $pdo->query("SELECT * FROM tbl_pricing_by_sales_type WHERE busunitcode='1001' ORDER BY seq")->fetchAll(PDO::FETCH_ASSOC),
];
$genericDuplicate = $service->preview(importFiles(['tbl_main_business_units' => [$generic['unit']]]));
importCheck($genericDuplicate['valid'] && importSummary($genericDuplicate, 'tbl_main_business_units')['duplicate_count'] === 1,
    'exact generic unit export is a duplicate even with an unassigned blank corporation');
// Deliberately reverse dependency order: references resolve after all merges.
$rows = [
    'tbl_pricing_by_sales_type' => [importPricing('BU-DEMO', 'ST-DEMO', 'PRICE-DEMO')],
    'lkp_sales_type' => [importSalesType('ST-DEMO')],
    'tbl_main_business_units' => [importUnit('DEMO', 'BU-DEMO', '0201.0')],
    'tbl_main_corporations' => [importCorporation('0201.0')],
    'tbl_main_business_category' => [importCategory('DEMO')],
];
$files = importFiles($rows);
$preview = $service->preview($files);
importCheck($preview['valid'] && !$preview['applied'] && is_string($preview['preview_token'])
    && array_sum(array_column($preview['tables'], 'insert_count')) === 5,
    'five-file preview resolves combined references independent of upload order');
importCheck(importRowsSnapshot($pdo) === $original && importRowsSnapshot($report) === $reportOriginal,
    'preview performs no database changes');
importCheck(count($preview['warnings']) >= 2, 'preview warns about legacy unknown date and product prices outside this import');
$applied = $service->apply($files, $preview['preview_token']);
importCheck($applied['valid'] && $applied['applied'], 'confirmed preview atomically imports all five setup tables');
$ids = [
    'category' => $pdo->query("SELECT ID FROM tbl_main_business_category WHERE Category_Code='DEMO'")->fetchColumn(),
    'corporation' => $pdo->query('SELECT ID FROM tbl_main_corporations WHERE Corp_Code=201')->fetchColumn(),
    'unit' => $pdo->query("SELECT ID FROM tbl_main_business_units WHERE Category_Code='DEMO' AND Unit_Code='BU-DEMO'")->fetchColumn(),
    'sales' => $pdo->query("SELECT seq FROM lkp_sales_type WHERE sales_type_id='ST-DEMO'")->fetchColumn(),
    'pricing' => $pdo->query("SELECT seq FROM tbl_pricing_by_sales_type WHERE busunitcode='BU-DEMO' AND sales_type_id='ST-DEMO'")->fetchColumn(),
];
importCheck(!in_array(1, array_map('intval', $ids), true), 'reused CSV numeric IDs do not overwrite unrelated destination IDs');
$savedUnit = $pdo->query("SELECT * FROM tbl_main_business_units WHERE Unit_Code='BU-DEMO'")->fetch(PDO::FETCH_ASSOC);
importCheck($savedUnit['Corp_Code'] === '0201.0' && $savedUnit['Date_Open'] === '0000-00-00'
    && $savedUnit['Notes'] === '  preserve descriptive whitespace  ' && str_contains($savedUnit['Unit_Address'], "\n")
    && $savedUnit['MD'] === '', 'numeric corporation references, multiline text, blank strings and legacy dates retain their meaning');
importCheck($pdo->query("SELECT createdtime FROM lkp_sales_type WHERE sales_type_id='ST-DEMO'")->fetchColumn() === 'legacy timestamp kept',
    'sales-type VARCHAR creation metadata is not incorrectly forced to a datetime');
importCheck($pdo->query("SELECT * FROM tbl_main_business_category WHERE Category_Code='GEN'")->fetch(PDO::FETCH_ASSOC) === $generic['category']
    && $pdo->query("SELECT * FROM tbl_main_business_units WHERE Unit_Code='1001'")->fetch(PDO::FETCH_ASSOC) === $generic['unit']
    && $pdo->query("SELECT * FROM lkp_sales_type WHERE sales_type_id LIKE 'ST-LOCAL-%' ORDER BY seq")->fetchAll(PDO::FETCH_ASSOC) === $generic['sales']
    && $pdo->query("SELECT * FROM tbl_pricing_by_sales_type WHERE busunitcode='1001' ORDER BY seq")->fetchAll(PDO::FETCH_ASSOC) === $generic['pricing']
    && $pdo->query('SELECT Corp_Name FROM tbl_main_corporations WHERE Corp_Code=99')->fetchColumn() === 'Existing unrelated corporation',
    'merge preserves unrelated rows and every generic setup default');
importCheck(posFindSalesTypePricing($pdo, 'BU-DEMO', 'DINE IN') === ['sales_type_id' => 'ST-DEMO', 'pricing_category' => 'PRICE-DEMO']
    && posFindSalesTypePricing($pdo, '1001', 'DINE IN')['sales_type_id'] === 'ST-LOCAL-1',
    'actual pricing lookup resolves the selected unit despite retained generic descriptions');

$rows['tbl_main_business_category'][0]['Category_Name'] = 'Updated category';
$rows['tbl_main_corporations'][0]['Corp_Name'] = 'Updated corporation';
$rows['tbl_main_business_units'][0]['Unit_Name'] = 'Updated branch';
$rows['lkp_sales_type'][0]['usertracker'] = 'UPDATED';
$rows['tbl_pricing_by_sales_type'][0]['pricing_category'] = 'PRICE-UPDATED';
$updatedFiles = importFiles($rows);
$updates = $service->preview($updatedFiles);
importCheck($updates['valid'] && array_sum(array_column($updates['tables'], 'update_count')) === 5
    && array_sum(array_column($updates['tables'], 'insert_count')) === 0, 'changed matching keys are updates, including a changed pricing category');
$service->apply($updatedFiles, $updates['preview_token']);
$updatedIds = [
    'category' => $pdo->query("SELECT ID FROM tbl_main_business_category WHERE Category_Code='DEMO'")->fetchColumn(),
    'corporation' => $pdo->query('SELECT ID FROM tbl_main_corporations WHERE Corp_Code=201')->fetchColumn(),
    'unit' => $pdo->query("SELECT ID FROM tbl_main_business_units WHERE Unit_Code='BU-DEMO'")->fetchColumn(),
    'sales' => $pdo->query("SELECT seq FROM lkp_sales_type WHERE sales_type_id='ST-DEMO'")->fetchColumn(),
    'pricing' => $pdo->query("SELECT seq FROM tbl_pricing_by_sales_type WHERE busunitcode='BU-DEMO' AND sales_type_id='ST-DEMO'")->fetchColumn(),
];
importCheck($updatedIds === $ids && $pdo->query("SELECT pricing_category FROM tbl_pricing_by_sales_type WHERE busunitcode='BU-DEMO'")->fetchColumn() === 'PRICE-UPDATED',
    'updates retain all destination IDs and replace the same unit/sales-type mapping');
$duplicates = $service->preview($updatedFiles);
$duplicateRows = array_merge(...array_column($duplicates['tables'], 'rows'));
importCheck($duplicates['valid'] && array_sum(array_column($duplicates['tables'], 'duplicate_count')) === 5
    && array_sum(array_column($duplicates['tables'], 'update_count')) === 0
    && count(array_filter($duplicateRows, static fn($row) => $row['status'] === 'duplicate' && $row['message'] === 'Duplicate entry')) === 5,
    'identical destination rows are explicitly labeled Duplicate entry and counted as skipped');
$beforeDuplicate = importRowsSnapshot($pdo);
$pdo->exec("CREATE TRIGGER import_duplicate_update_guard BEFORE UPDATE ON tbl_main_business_category FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Duplicate rows must not issue updates'");
$duplicateApplied = $service->apply($updatedFiles, $duplicates['preview_token']);
importCheck($duplicateApplied['applied'] && importRowsSnapshot($pdo) === $beforeDuplicate,
    'applying duplicate entries skips DML and leaves every row unchanged');
$pdo->exec('DROP TRIGGER import_duplicate_update_guard');

$subsetRows = ['tbl_main_corporations' => [importCorporation('201', 'Subset updated corporation')]];
$subsetFiles = importFiles($subsetRows);
$subset = $service->preview($subsetFiles);
importCheck($subset['valid'] && importSummary($subset, 'tbl_main_corporations')['update_count'] === 1,
    'a single-file subset can update existing records without uploading other tables');
$service->apply($subsetFiles, $subset['preview_token']);
$largeCorporationFiles = importFiles(['tbl_main_corporations' => [importCorporation('9007199254740991', 'Exact numeric limit corporation')]]);
$largeCorporationPreview = $service->preview($largeCorporationFiles);
importCheck($largeCorporationPreview['valid'], 'largest supported exact corporation code can be previewed');
$service->apply($largeCorporationFiles, $largeCorporationPreview['preview_token']);
$pdo->exec('UPDATE tbl_main_corporations SET ID=9007199254000001 WHERE Corp_Code=9007199254740991');
$largeCorporationDuplicate = $service->preview($largeCorporationFiles);
if (!$largeCorporationDuplicate['valid'] || importSummary($largeCorporationDuplicate, 'tbl_main_corporations')['duplicate_count'] !== 1) {
    // Only fixed synthetic boundary values, never credentials or real store data.
    foreach ([false, true] as $stringify) {
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, $stringify);
        $diagnostic = $pdo->query("SELECT Corp_Code, CAST(Corp_Code AS CHAR) AS text_code, CAST(Corp_Code AS DECIMAL(65,0)) AS integer_code, ID, CAST(ID AS CHAR) AS text_id, CAST(ID AS DECIMAL(65,0)) AS integer_id FROM tbl_main_corporations WHERE Corp_Name='Exact numeric limit corporation'")->fetch(PDO::FETCH_ASSOC);
        fwrite(STDERR, json_encode(['synthetic_numeric_boundary' => true, 'stringify' => $stringify,
            'values' => $diagnostic, 'types' => array_map('gettype', $diagnostic)], JSON_THROW_ON_ERROR) . PHP_EOL);
    }
}
importCheck($largeCorporationDuplicate['valid'] && importSummary($largeCorporationDuplicate, 'tbl_main_corporations')['duplicate_count'] === 1
    && importSummary($largeCorporationDuplicate, 'tbl_main_corporations')['insert_count'] === 0,
    'largest supported corporation code roundtrips as Duplicate entry without float key drift');
$largeId = $pdo->query("SELECT CAST(ID AS DECIMAL(65,0)) FROM tbl_main_corporations WHERE Corp_Code=9007199254740991")->fetchColumn();
$largeUpdateFiles = importFiles(['tbl_main_corporations' => [importCorporation('9007199254740991', 'Updated exact numeric limit corporation')]]);
$largeUpdatePreview = $service->preview($largeUpdateFiles);
importCheck($largeUpdatePreview['valid'] && importSummary($largeUpdatePreview, 'tbl_main_corporations')['update_count'] === 1,
    'changed details on the largest corporation code target the existing row');
$service->apply($largeUpdateFiles, $largeUpdatePreview['preview_token']);
$largeUpdated = $pdo->prepare('SELECT CAST(Corp_Code AS DECIMAL(65,0)) AS code,Corp_Name FROM tbl_main_corporations WHERE ID=?');
$largeUpdated->execute([$largeId]);
$largeUpdatedRow = $largeUpdated->fetch(PDO::FETCH_ASSOC);
importCheck($largeUpdatedRow === ['code' => '9007199254740991', 'Corp_Name' => 'Updated exact numeric limit corporation']
    && importSummary($service->preview($largeUpdateFiles), 'tbl_main_corporations')['duplicate_count'] === 1,
    'updating large-code details preserves its exact numeric business key and large DOUBLE local ID');
$dependencyFiles = importFiles([
    'tbl_main_business_units' => [importUnit('SUBSET', 'BU-SUBSET')],
    'tbl_main_business_category' => [importCategory('SUBSET')],
]);
$dependencyPreview = $service->preview($dependencyFiles);
importCheck($dependencyPreview['valid'], 'a two-file subset resolves new category and existing corporation together');
$service->apply($dependencyFiles, $dependencyPreview['preview_token']);
$mappingSubset = importFiles(['tbl_pricing_by_sales_type' => [importPricing('BU-SUBSET', 'ST-DEMO', 'PRICE-SUBSET')]]);
$mappingPreview = $service->preview($mappingSubset);
importCheck($mappingPreview['valid'], 'a pricing-only subset resolves its business unit and sales type from existing data');
$service->apply($mappingSubset, $mappingPreview['preview_token']);
$missingReference = $service->preview(importFiles(['tbl_main_business_units' => [importUnit('MISSING', 'BU-MISSING')]]));
importCheck(!$missingReference['valid'] && importIssues($missingReference, 'Category code is missing'),
    'subset import rejects unresolved parent references');
$missingSales = $service->preview(importFiles(['tbl_pricing_by_sales_type' => [importPricing('BU-DEMO', 'ST-MISSING', 'PRICE-X')]]));
importCheck(!$missingSales['valid'] && importIssues($missingSales, 'Sales type is missing'), 'pricing import rejects missing sales-type references');
$ambiguousUnit = $service->preview(importFiles([
    'tbl_main_business_category' => [importCategory('ALTERNATE')],
    'tbl_main_business_units' => [importUnit('ALTERNATE', 'BU-DEMO')],
]));
importCheck(!$ambiguousUnit['valid'] && importIssues($ambiguousUnit, 'ambiguous across categories'),
    'business-unit composite matching cannot introduce ambiguous pricing unit codes');
$pricingCollationAlias = $service->preview(importFiles([
    'tbl_main_business_category' => [importCategory('ACCENT-A'), importCategory('ACCENT-B')],
    'tbl_main_business_units' => [importUnit('ACCENT-A', 'UNITA'), importUnit('ACCENT-B', 'UNITÄ')],
]));
importCheck(!$pricingCollationAlias['valid'] && importIssues($pricingCollationAlias, 'ambiguous across categories'),
    'unit uniqueness follows pricing collation when Latin-1 unit codes differ only by an accent');

$sourceDuplicates = $service->preview(importFiles(['tbl_main_business_category' => [
    importCategory('COLLATION', 'First'), importCategory('collation ', 'Second'),
]]));
importCheck(!$sourceDuplicates['valid'] && importIssues($sourceDuplicates, 'Duplicate entry'),
    'source duplicate keys are errors under database case and trailing-space collation');
$accentDuplicates = $service->preview(importFiles(['tbl_main_business_category' => [
    importCategory('Café', 'First'), importCategory('cafe', 'Second'),
]]));
importCheck(!$accentDuplicates['valid'] && importIssues($accentDuplicates, 'Duplicate entry'),
    'source duplicate detection follows database accent collation');
$legacyAmbiguity = importCategory('demo', 'Legacy ambiguous row'); unset($legacyAmbiguity['ID']);
lightemInsert($pdo, 'tbl_main_business_category', $legacyAmbiguity);
$ambiguousId = $pdo->lastInsertId();
$ambiguousTarget = $service->preview($subsetFiles);
importCheck(!$ambiguousTarget['valid'] && importIssues($ambiguousTarget, 'ambiguous business key'),
    'legacy destination duplicates are rejected instead of updating an arbitrary row');
$pdo->prepare('DELETE FROM tbl_main_business_category WHERE ID=?')->execute([$ambiguousId]);

$staleRows = ['tbl_main_corporations' => [importCorporation('201', 'Planned stale update')]];
$staleFiles = importFiles($staleRows);
$stalePreview = $service->preview($staleFiles);
$beforeStale = importRowsSnapshot($pdo);
$changedFiles = importFiles(['tbl_main_corporations' => [importCorporation('201', 'Changed after preview')]]);
importRejects(fn() => $service->apply($changedFiles, $stalePreview['preview_token']), 'changed since preview', 'preview token rejects changed file contents', 409);
importCheck(importRowsSnapshot($pdo) === $beforeStale, 'changed-file rejection writes no rows');
$pdo->exec("UPDATE tbl_main_corporations SET Remarks='concurrent external edit' WHERE Corp_Code=99");
$afterExternal = importRowsSnapshot($pdo);
importRejects(fn() => $service->apply($staleFiles, $stalePreview['preview_token']), 'changed since preview', 'preview token rejects changed destination state', 409);
importCheck(importRowsSnapshot($pdo) === $afterExternal, 'stale-state rejection preserves the concurrent external edit');

$pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION'");
$noZeroDate = $service->preview(importFiles(['tbl_main_business_units' => [$rows['tbl_main_business_units'][0]]]));
importCheck(!$noZeroDate['valid'] && count(array_filter($noZeroDate['errors'], static fn($issue) => $issue['column'] === 'Date_Open')) > 0,
    'zero opening dates are rejected clearly when the database forbids them');
$pdo->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
$rollbackFiles = importFiles([
    'tbl_main_business_category' => [importCategory('ROLLBACK')],
    'tbl_main_corporations' => [importCorporation('202')],
    'tbl_main_business_units' => [importUnit('ROLLBACK', 'BU-ROLLBACK', '202')],
    'lkp_sales_type' => [importSalesType('ST-ROLLBACK', 'ROLLBACK ORDER')],
    'tbl_pricing_by_sales_type' => [importPricing('BU-ROLLBACK', 'ST-ROLLBACK', 'PRICE-ROLLBACK')],
]);
$pdo->exec("CREATE TRIGGER import_late_failure BEFORE INSERT ON tbl_pricing_by_sales_type FOR EACH ROW BEGIN IF NEW.busunitcode='BU-ROLLBACK' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Fixture late mapping failure'; END IF; END");
$rollbackPreview = $service->preview($rollbackFiles);
importCheck($rollbackPreview['valid'], 'late-failure fixture has a valid reviewed import');
$beforeRollback = importRowsSnapshot($pdo);
importRejects(fn() => $service->apply($rollbackFiles, $rollbackPreview['preview_token']), 'Fixture late mapping failure',
    'a database failure on the final pricing insert is propagated');
importCheck(!$pdo->inTransaction() && importRowsSnapshot($pdo) === $beforeRollback,
    'late failure rolls back earlier category, corporation, unit and sales-type inserts atomically');
$pdo->exec('DROP TRIGGER import_late_failure');
importCheck(importRowsSnapshot($report) === $reportOriginal
    && $pdo->query('SELECT value FROM import_unrelated_sentinel WHERE id=1')->fetchColumn() === 'unrelated primary rows remain',
    'merge and rollback never modify report or unrelated primary tables');

$manual = new PosBusinessSetup($pdo, 'isolated-import-signing-key', 'fixture-developer');
$manualListing = $manual->listing();
$corpTable = importSummary($manualListing, 'tbl_main_corporations');
$editTarget = null;
foreach ($corpTable['rows'] as $row) if ((string)$row['values']['Corp_Code'] === '201') $editTarget = $row;
importCheck(is_array($editTarget) && is_string($editTarget['id']) && is_string($editTarget['version']),
    'manual listing supplies stable string IDs and record versions for explicit edits');
$competing = lightemConnect($config, 'fixture_business_import');
$racingEdit = new PosBusinessSetup($pdo, 'isolated-import-signing-key', 'fixture-developer',
    static function () use ($competing): void {
        $competing->exec("UPDATE tbl_main_corporations SET Corp_Name='Concurrent edit preserved' WHERE Corp_Code=201");
    });
$editRequest = ['action' => 'update', 'table' => 'tbl_main_corporations', 'id' => $editTarget['id'],
    'version' => $editTarget['version'], 'values' => array_replace($editTarget['values'], ['Corp_Name' => 'Must not overwrite concurrent edit'])];
importRejects(fn() => $racingEdit->mutate($editRequest), '', 'record changed between validation and locked apply rejects stale manual edit', 409);
importCheck($pdo->query('SELECT Corp_Name FROM tbl_main_corporations WHERE Corp_Code=201')->fetchColumn() === 'Concurrent edit preserved',
    'manual edit race preserves the independently committed change');
$raceCreateValues = importCorporation('402', 'Requested create must not overwrite'); unset($raceCreateValues['ID']);
$racingCreate = new PosBusinessSetup($pdo, 'isolated-import-signing-key', 'fixture-developer',
    static function () use ($competing): void {
        $other = importCorporation('402', 'Concurrent creation preserved'); unset($other['ID']);
        lightemInsert($competing, 'tbl_main_corporations', $other);
    });
importRejects(fn() => $racingCreate->mutate(['action' => 'create', 'table' => 'tbl_main_corporations', 'values' => $raceCreateValues]),
    'Duplicate entry', 'create race reports Duplicate entry instead of turning into an update', 409);
importCheck($pdo->query('SELECT Corp_Name FROM tbl_main_corporations WHERE Corp_Code=402')->fetchAll(PDO::FETCH_COLUMN) === ['Concurrent creation preserved'],
    'duplicate create race leaves the independently created record untouched');

// Optional HTTP harness preparation: private tokens are never sent to stdout.
if (is_dir($fixture . '/http-backend')) {
    $httpRoot = $fixture . '/http-backend';
    require_once $httpRoot . '/vendor/autoload.php';
    $secret = bin2hex(random_bytes(32));
    $httpConfig = $config + ['db' => 'fixture_business_import', 'report_db' => 'reports_database'];
    lightemWriteFile($httpRoot . '/api/config.php', "<?php\nreturn " . var_export($httpConfig, true) . ";\n", 0600);
    $_ENV = ['DB_HOST' => $config['host'], 'DB_PORT' => (string)$port, 'DB_NAME' => 'fixture_business_import',
        'DB_USER' => $config['user'], 'DB_PASS' => $config['pass'], 'SECRET_KEY' => $secret];
    lightemWriteFile($httpRoot . '/.env', lightemSerializeEnvironment($_ENV), 0600);
    lightemSeedAdmin($pdo, 'Fixture-only-admin-password');
    lightemSeedDeveloper($pdo, 'Fixture-only-developer-password');
    require_once __DIR__ . '/../api/pos_developer_auth.php';
    require_once __DIR__ . '/../src/JWTCodec.php';
    $codec = new JWTCodec($secret);
    $developer = ['sub' => posDeveloperSubject(), 'token_type' => 'access', 'exp' => time() + 600,
        'pos_developer_mode' => true, 'pos_developer_full_access' => true, 'pos_developer_read_only' => false,
        'pos_developer_version' => posDeveloperCredentialVersion()];
    lightemWriteFile($fixture . '/http-fixture.json', json_encode([
        'admin' => $codec->encode(['sub' => $pdo->query("SELECT uuid FROM tbl_users_global_assignment WHERE email='admin'")->fetchColumn(),
            'token_type' => 'access', 'exp' => time() + 600]),
        'developer' => $codec->encode($developer),
        'expired' => $codec->encode(array_replace($developer, ['exp' => time() - 60])),
        'forged' => (new JWTCodec('different-fixture-secret'))->encode($developer),
        'wrongVersion' => $codec->encode(array_replace($developer, ['pos_developer_version' => 'incorrect'])),
    ], JSON_THROW_ON_ERROR), 0600);
}
echo "Completed {$checks} isolated manual-setup/internal-merge checks.\n";
