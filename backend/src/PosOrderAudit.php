<?php
declare(strict_types=1);

require_once __DIR__ . '/PosBillAudit.php';

/**
 * tbl_main_activity_logs.values_of_data is VARCHAR(255) on existing stores.
 * Keep a complete summary there; item text belongs in the order detail rows.
 */
function posOrderAuditSummary($transactionId, $orderSlipNo, array $items, float $totalAmount, ?bool $requiresRebilling = null, ?string $unitCode = null): string
{
    $quantity = 0.0;
    foreach ($items as $item) $quantity += (float)($item['sales_quantity'] ?? 0);
    $summary = [
        'transaction_id' => (string)$transactionId,
        'order_slip_no' => (string)$orderSlipNo,
        'line_count' => count($items),
        'total_quantity' => round($quantity, 4),
        'total_amount' => round($totalAmount, 2),
    ];
    if ($requiresRebilling !== null) $summary['requires_rebilling'] = $requiresRebilling;
    // Legacy numeric log columns use their existing compatibility sentinel;
    // this explicit scope keeps the exact original business ID, including zeros.
    if ($unitCode !== null) $summary['Unit_Code'] = $unitCode;
    $encoded = json_encode($summary, JSON_THROW_ON_ERROR);
    if (strlen($encoded) > 255) throw new RuntimeException('The order audit summary exceeds its supported storage length.');
    return $encoded;
}

function posOrderAuditDescription(string $description, string $unitCode, string $userId): string
{
    $description .= ' | Unit_Code: ' . $unitCode . ' | User ID: ' . $userId;
    if (strlen($description) > 1000) throw new RuntimeException('The order audit description exceeds its supported storage length.');
    return $description;
}

/** Compatibility value only for tbl_main_transaction_logs.User_ID INT(11). */
function posOrderAuditLegacyUserId(string $userId): int
{
    if (!preg_match('/\A([+-]?)([0-9]+)\z/D', trim($userId), $parts)) return 0;
    $digits = ltrim($parts[2], '0');
    if ($digits === '') return 0;
    $negative = $parts[1] === '-';
    $limit = $negative ? '2147483648' : '2147483647';
    // Compare exact decimal strings before any cast; source identity can be
    // larger than PHP's integer range and still remains intact in the text log.
    if (strlen($digits) > strlen($limit) || (strlen($digits) === strlen($limit) && strcmp($digits, $limit) > 0)) return 0;
    return (int)(($negative ? '-' : '') . $digits);
}
