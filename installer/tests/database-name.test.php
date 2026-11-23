<?php
declare(strict_types=1);
require_once __DIR__ . '/../common/verify.php';
$checks = 0;
function nameCheck(bool $condition, string $label): void {
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks++;
}
foreach (['store', 'Cafe_2026', 'A', str_repeat('a', 64)] as $name) {
    nameCheck(lightemPrimaryDatabaseName($name) === $name, 'Valid chosen names are retained exactly.');
}
foreach (['', ' ', ' store', 'store ', '1store', '_store', 'with space', 'a-b', 'a.b', 'éstore', 'a;DROP', 'a`', "a\n", str_repeat('a', 65), 'mysql', 'MYSQL', 'information_schema', 'performance_schema', 'sys', 'reports_database', 'Reports_Database', null, [], false] as $name) {
    try { lightemPrimaryDatabaseName($name); throw new RuntimeException('Invalid database name accepted.'); }
    catch (LightemSetupException $expected) { $checks++; }
}
try { lightemSelectedDatabaseName([]); throw new RuntimeException('Fresh name defaulted.'); }
catch (LightemSetupException $expected) { $checks++; }
nameCheck(lightemSelectedDatabaseName([], 'existing_store') === 'existing_store', 'Existing installs retain their configured name without a prompt.');
nameCheck(lightemSelectedDatabaseName([], '123_legacy') === '123_legacy', 'Legacy installed names are not renamed or rejected by new-name rules.');
nameCheck(lightemSelectedDatabaseName(['database-name'=>'existing_store'], 'existing_store') === 'existing_store', 'Matching supplied name is accepted for updates.');
foreach (['other_store', 'EXISTING_STORE', ''] as $name) {
    try { lightemSelectedDatabaseName(['database-name'=>$name], 'existing_store'); throw new RuntimeException('Conflicting update name accepted.'); }
    catch (LightemSetupException $expected) { $checks++; }
}
nameCheck(lightemSelectedDatabaseName([], null, false) === 'db_cnc_pos', 'Separate legacy XAMPP edition retains compatibility.');
nameCheck(lightemUpdateMode([]) === 'app-only', 'Existing updates default to app-only.');
nameCheck(lightemUpdateMode(['update-mode'=>'app-only']) === 'app-only', 'Explicit app-only mode is accepted.');
nameCheck(lightemUpdateMode(['update-mode'=>'reset']) === 'reset', 'Explicit reset mode is recognized separately from app-only.');
foreach (['', 'upgrade', 'reset-all', []] as $mode) {
    try { lightemUpdateMode(['update-mode'=>$mode]); throw new RuntimeException('Invalid update mode accepted.'); }
    catch (LightemSetupException $expected) { $checks++; }
}
echo "Passed {$checks} database-name and update-mode validation checks.\n";
