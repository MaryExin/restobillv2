<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/PosBusinessSetupImport.php';

$checks = 0;
function checkSetup(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $checks++;
}
function setupCsv(string $table, array $rows, ?array $headers = null): string {
    $definition = PosBusinessSetupImport::definitions()[$table];
    $headers ??= [$definition['id'], ...array_keys($definition['columns'])];
    $handle = fopen('php://temp', 'w+'); fputcsv($handle, $headers, ',', '"', '');
    foreach ($rows as $row) {
        $values = [];
        foreach ($headers as $column) $values[] = $row[$column] ?? '';
        fputcsv($handle, $values, ',', '"', '');
    }
    rewind($handle); $result = stream_get_contents($handle); fclose($handle); return $result;
}
function parsedSetup(string $table, array $row, bool $zero = true): array {
    return PosBusinessSetupImport::parseFiles([$table => setupCsv($table, [$row])], $zero);
}
$category = ['ID' => 'external ID is ignored', 'Category_Code' => 'CAT', 'Category_Name' => 'Sample', 'Print_Color1' => '12', 'Print_Color2' => '23', 'Print_Color3' => '34'];
$unit = ['ID' => '1', 'Category_Code' => 'CAT', 'Corp_Code' => '00201', 'Unit_Code' => 'BU-TEST', 'Date_Open' => '0000-00-00'];
$sales = ['seq' => '57', 'sales_type_id' => 'ST-TEST', 'description' => 'DINE IN', 'createdtime' => 'legacy free text'];
$mapping = ['busunitcode' => 'BU-TEST', 'sales_type_id' => 'ST-TEST', 'pricing_category' => 'PC-TEST', 'createdtime' => '2026-11-13 12:34:56'];

$samples = [];
foreach (PosBusinessSetupImport::definitions() as $table => $_) $samples[$table] = (string)file_get_contents(__DIR__ . '/../../database/' . $table . '.csv');
$parsed = PosBusinessSetupImport::parseFiles($samples);
checkSetup(!$parsed['errors'], 'all five existing export CSV structures are supported');
checkSetup(count($parsed['rows']['lkp_sales_type']) === 5, 'existing export row counts retained');
checkSetup(count($parsed['warnings']) > 0, 'legacy zero date produces explicit warning');
checkSetup((bool)PosBusinessSetupImport::parseFiles([])['errors'], 'empty selection rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['other_table' => 'id'])['errors'], 'arbitrary table rejected');
checkSetup(!parsedSetup('tbl_main_business_category', $category)['errors'], 'single-table subset and blank descriptive fields allowed');
checkSetup(!parsedSetup('lkp_sales_type', $sales)['errors'], 'sales lookup timestamp remains a VARCHAR field');
$parsed = parsedSetup('tbl_main_business_units', $unit);
checkSetup(!$parsed['errors'] && $parsed['rows']['tbl_main_business_units'][0]['values']['Corp_Code'] === '00201', 'string corporation reference preserves leading zeros');
checkSetup(!parsedSetup('tbl_main_business_units', array_replace($unit, ['Corp_Code' => '']))['errors'], 'blank corporation reference remains an unassigned unit');
checkSetup((bool)parsedSetup('tbl_main_business_units', $unit, false)['errors'], 'zero date rejected when database SQL mode forbids it');
checkSetup((bool)parsedSetup('tbl_main_business_units', array_replace($unit, ['Date_Open' => '2026-02-30']))['errors'], 'impossible date rejected');
checkSetup((bool)parsedSetup('tbl_main_business_units', array_replace($unit, ['Date_Open' => '']))['errors'], 'required SQL DATE cannot be blank');
checkSetup(!parsedSetup('tbl_pricing_by_sales_type', $mapping)['errors'], 'mapping DATETIME accepts exact calendar timestamp');
checkSetup((bool)parsedSetup('tbl_pricing_by_sales_type', array_replace($mapping, ['createdtime' => 'yesterday']))['errors'], 'mapping DATETIME rejects non-date strings');
checkSetup((bool)parsedSetup('tbl_pricing_by_sales_type', array_replace($mapping, ['createdtime' => '2026-11-13 25:34:56']))['errors'], 'invalid time rejected');
$text = "  Caf\xc3\xa9, quote \"ok\"\nsecond line  ";
$parsed = parsedSetup('tbl_main_business_category', array_replace($category, ['Category_Code' => ' CAT ', 'Category_Description' => $text]));
checkSetup(!$parsed['errors'] && $parsed['rows']['tbl_main_business_category'][0]['values']['Category_Description'] === $text, 'quoted commas multiline text and surrounding descriptive whitespace preserved');
checkSetup($parsed['rows']['tbl_main_business_category'][0]['values']['Category_Code'] === 'CAT', 'business keys trim outer spacing');
checkSetup(!array_key_exists('ID', $parsed['rows']['tbl_main_business_category'][0]['values']), 'source-local IDs are never imported');
checkSetup((bool)parsedSetup('tbl_main_business_category', array_replace($category, ['Category_Name' => "\xf0\x9f\x8d\xbd"]))['errors'], 'unrepresentable Latin-1 characters rejected before SQL');
checkSetup(!parsedSetup('lkp_sales_type', array_replace($sales, ['description' => "\xf0\x9f\x8d\xbd"]))['errors'], 'UTF-8 sales lookup permits supported characters');
checkSetup((bool)parsedSetup('lkp_sales_type', array_replace($sales, ['description' => str_repeat('a', 46)]))['errors'], 'VARCHAR length enforced');
checkSetup((bool)parsedSetup('lkp_sales_type', array_replace($sales, ['description' => '\\N']))['errors'], 'SQL NULL export marker rejected for NOT NULL column');
checkSetup((bool)parsedSetup('lkp_sales_type', array_replace($sales, ['sales_type_id' => ' ']))['errors'], 'blank natural key rejected');
checkSetup((bool)parsedSetup('tbl_main_business_category', array_replace($category, ['Print_Color1' => '256']))['errors'], 'RGB overflow rejected');
checkSetup((bool)parsedSetup('tbl_main_business_category', array_replace($category, ['Print_Color1' => '1.5']))['errors'], 'fractional RGB rejected');
checkSetup((bool)parsedSetup('tbl_main_corporations', ['Corp_Code' => 'NaN'])['errors'], 'invalid numeric corporation code rejected');
checkSetup((bool)parsedSetup('tbl_main_corporations', ['Corp_Code' => '9007199254740992'])['errors'], 'inexact numeric corporation identity rejected');
$headers = array_keys(PosBusinessSetupImport::definitions()['lkp_sales_type']['columns']);
$csv = setupCsv('lkp_sales_type', [$sales], $headers);
checkSetup(!PosBusinessSetupImport::parseFiles(['lkp_sales_type' => "\xEF\xBB\xBF" . $csv])['errors'], 'UTF-8 BOM and omitted local seq accepted');
$mixed = preg_replace('/\n/', "\r\n", $csv, 1);
checkSetup(!PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $mixed])['errors'], 'mixed CRLF header and LF records accepted');
$crOnly = str_replace("\n", "\r", $csv);
checkSetup(!PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $crOnly])['errors'], 'CR-only record separators normalized');
$multiline = setupCsv('lkp_sales_type', [array_replace($sales, ['description' => "one\r\ntwo\rthree\nfour"])]);
$multilineResult = PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $multiline]);
checkSetup(!$multilineResult['errors'] && $multilineResult['rows']['lkp_sales_type'][0]['values']['description'] === "one\r\ntwo\rthree\nfour", 'record normalization preserves quoted multiline cell bytes');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $csv . "one,two\n"])['errors'], 'row field count mismatch rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => str_replace('description', 'unknown_column', $csv)])['errors'], 'unknown and missing headers rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => str_replace('description', 'sales_type_id', $csv)])['errors'], 'duplicate headers rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $csv . 'ST-BAD,"unfinished,DINE IN,,,'])['errors'], 'unterminated CSV quote rejected before permissive fgetcsv');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $csv . 'ST-BAD,"closed"extra,,,,'])['errors'], 'text after quoted CSV field rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $csv . 'ST-BAD,stray"quote,,,,'])['errors'], 'quote inside unquoted field rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $csv . "\xff"])['errors'], 'invalid UTF-8 rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => $csv . "\0"])['errors'], 'NUL byte rejected');
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => str_repeat('a', PosBusinessSetupImport::MAX_FILE_BYTES + 1)])['errors'], 'oversized CSV rejected');
checkSetup(!PosBusinessSetupImport::parseFiles(['lkp_sales_type' => setupCsv('lkp_sales_type', [])])['errors'], 'header-only selected table has no row changes');
$many = array_fill(0, 5001, $sales);
checkSetup((bool)PosBusinessSetupImport::parseFiles(['lkp_sales_type' => setupCsv('lkp_sales_type', $many)])['errors'], 'row count limit enforced');
$invalid = array_fill(0, 200, array_replace($sales, ['sales_type_id' => '', 'description' => str_repeat('a', 100)]));
$parsed = PosBusinessSetupImport::parseFiles(['lkp_sales_type' => setupCsv('lkp_sales_type', $invalid)]);
checkSetup(count($parsed['errors']) === 100 && !$parsed['rows']['lkp_sales_type'], 'error cap cannot admit invalid rows');
$pdo = new class extends PDO { public function __construct() {} public function setAttribute(int $attribute, mixed $value): bool { return true; } };
$service = new PosBusinessSetupImport($pdo, 'fixture-only-signing-key', 'developer-test');
try { $service->apply([], 'forged.token'); throw new RuntimeException('Forged token accepted'); }
catch (RuntimeException $error) { checkSetup($error->getCode() === 409, 'forged apply token rejected before database access'); }
echo "Passed {$checks} business setup parser/security checks.\n";
