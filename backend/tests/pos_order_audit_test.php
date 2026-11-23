<?php
declare(strict_types=1);
require_once __DIR__ . '/../src/PosOrderAudit.php';

$checks = 0;
function orderAuditCheck(bool $condition, string $label): void
{
    global $checks;
    if (!$condition) throw new RuntimeException($label);
    $checks++;
}
$items = [
    ['sales_quantity' => 1.25, 'item_instruction' => str_repeat('少糖 😀 ', 100)],
    ['sales_quantity' => 2.5, 'item_instruction' => 'Do not discard this order detail.'],
];
$original = $items;
$encoded = posOrderAuditSummary('9007199254740991', '2000000001', $items, 321.126);
$summary = json_decode($encoded, true, 512, JSON_THROW_ON_ERROR);
orderAuditCheck(strlen($encoded) <= 255, 'The complete audit JSON must fit the existing column.');
orderAuditCheck($summary['transaction_id'] === '9007199254740991' && $summary['order_slip_no'] === '2000000001', 'Numeric references retain their exact string values.');
orderAuditCheck($summary['line_count'] === 2 && $summary['total_quantity'] === 3.75, 'The summary retains line and quantity counts.');
orderAuditCheck($summary['total_amount'] === 321.13, 'Audit money uses the saved two-decimal total.');
orderAuditCheck($items === $original, 'Preparing an audit never changes full item instructions.');
orderAuditCheck(!array_key_exists('cart_items', $summary) && !str_contains($encoded, 'instruction'), 'Free-form detail text stays out of the short audit field.');
$large = array_fill(0, 50, ['sales_quantity' => 99, 'item_instruction' => str_repeat('長', 500)]);
$additional = posOrderAuditSummary('1000000001', '2000000001', $large, 999999999.99, true);
$decoded = json_decode($additional, true, 512, JSON_THROW_ON_ERROR);
orderAuditCheck(strlen($additional) <= 255 && $decoded['line_count'] === 50 && $decoded['total_quantity'] === 4950, 'Large multiline Unicode orders still produce a bounded complete summary.');
orderAuditCheck($decoded['requires_rebilling'] === true, 'Additional-order audit retains its rebilling requirement.');
$decoded = json_decode(posOrderAuditSummary('1', '2', [], 0, false), true, 512, JSON_THROW_ON_ERROR);
orderAuditCheck($decoded['requires_rebilling'] === false && $decoded['total_amount'] === 0, 'False rebilling and zero totals are retained.');
$scoped = json_decode(posOrderAuditSummary('1', '2', $items, 3, null, '0001'), true, 512, JSON_THROW_ON_ERROR);
orderAuditCheck($scoped['Unit_Code'] === '0001', 'The audit preserves numeric-looking business IDs including leading zeros.');
$scoped = json_decode(posOrderAuditSummary('1', '2', $items, 3, true, 'UNIT-ñ'), true, 512, JSON_THROW_ON_ERROR);
orderAuditCheck($scoped['Unit_Code'] === 'UNIT-ñ', 'Textual and Unicode business scope remains exact in the audit.');
$description = posOrderAuditDescription('POS order | Transaction ID: 1', 'UNIT-ñ', 'USER-0001');
orderAuditCheck(str_contains($description, 'Unit_Code: UNIT-ñ') && str_contains($description, 'User ID: USER-0001') && strlen($description) <= 1000, 'Transaction audit preserves exact textual unit and user references.');
try {
    posOrderAuditDescription(str_repeat('x', 1000), 'U', '1');
    throw new LogicException('An oversized audit description must not be silently truncated.');
} catch (RuntimeException $error) {
    orderAuditCheck(true, 'Oversized descriptions are rejected without truncating scope.');
}
try {
    posOrderAuditSummary(str_repeat('1', 256), '2', $items, 1);
    throw new LogicException('An oversized reference must not be silently truncated.');
} catch (RuntimeException $error) {
    orderAuditCheck(!($error instanceof LogicException), 'Oversized summaries fail instead of producing truncated JSON.');
}
orderAuditCheck(posOrderAuditLegacyUserId('2147483647') === 2147483647, 'The largest signed32 actor ID remains representable.');
orderAuditCheck(posOrderAuditLegacyUserId('-2147483648') === -2147483648, 'The smallest signed32 actor ID remains representable.');
orderAuditCheck(posOrderAuditLegacyUserId('2147483648') === 0 && posOrderAuditLegacyUserId('-2147483649') === 0, 'Both signed32 overflow boundaries use the existing log sentinel.');
orderAuditCheck(posOrderAuditLegacyUserId(str_repeat('9', 100)) === 0, 'An actor ID beyond PHP integer range is checked before casting.');
orderAuditCheck(posOrderAuditLegacyUserId('000123') === 123 && posOrderAuditLegacyUserId('+000123') === 123, 'Representable numeric actor IDs retain their full value.');
orderAuditCheck(posOrderAuditLegacyUserId('USER-123') === 0 && posOrderAuditLegacyUserId('12.5') === 0, 'Text and fractional identities are not assigned invented integer IDs.');
echo "{$checks} order audit checks passed.\n";
