<?php
declare(strict_types=1);

require_once __DIR__ . '/pos_auto_schema.php';

// Shared by the standalone order writer and authorized QR acceptance. Prepare
// before the caller starts a transaction; library writes never run DDL inside it.
const POS_TRANSACTION_MIRROR_SOURCE_TABLES = [
    'tbl_pos_transactions', 'tbl_pos_transactions_detailed', 'tbl_pos_transactions_payments',
    'tbl_pos_transactions_discounts', 'tbl_pos_transactions_other_charges', 'tbl_pos_transactions_customers',
    'tbl_pos_transactions_discounts_per_product', 'tbl_pos_loyalty_discounts',
];

const POS_ORDER_STORAGE_TABLES = [
    ...POS_TRANSACTION_MIRROR_SOURCE_TABLES,
    'tbl_pos_tables', 'tbl_pos_document_counters', 'tbl_pos_settings', 'tbl_pos_shifting_records',
    'tbl_main_activity_logs', 'tbl_main_transaction_logs', 'tbl_pos_order_allergy_logs',
];
