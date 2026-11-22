<?php

declare(strict_types=1);

require __DIR__ . "/secure_guard.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    header("Allow: POST");
    echo json_encode(["status" => "error", "message" => "Invalid request method."]);
    exit;
}

require __DIR__ . "/pdo.php";
require_once __DIR__ . "/report_db.php";
require_once __DIR__ . "/pos_role_authorization.php";

try {
    posRoleAuthRequirePermission(
        $pdo,
        (string)($GLOBALS["pos_user_id"] ?? ""),
        "settings",
        "dataSecurity"
    );

    $body = json_decode(file_get_contents("php://input"), true);
    if (!is_array($body) || ($body["confirmation"] ?? "") !== "RESET POS DATA") {
        http_response_code(422);
        echo json_encode([
            "status" => "error",
            "message" => "Reset confirmation is required.",
        ]);
        exit;
    }

    try {
        // --- MAIN (LIVE) DATABASE ---
        $pdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        $tables = [
                'lkp_loyalty_cs_name',
                'tbl_main_activity_logs',
                'tbl_main_transaction',
                'tbl_main_transaction_logs',
                'tbl_pos_discount_type_sales_type',
                'tbl_pos_ledger',
                'tbl_pos_loyalty_discounts',
                'tbl_pos_shifting_records',
                'tbl_pos_transactions',
                'tbl_pos_transactions_customers',
                'tbl_pos_transactions_detailed',
                'tbl_pos_transactions_discounts',
                'tbl_pos_transactions_discounts_per_product',
                'tbl_pos_transactions_other_charges',
                'tbl_pos_transactions_payments',
                'tbl_pos_zreading_archive_log',
                'tbl_pos_document_counters' // truncated too, then re-seeded below
        ];

        foreach ($tables as $table) {
            $pdo->exec("TRUNCATE TABLE `$table`;");
        }

        // Tables added by newer features (reservations, customer registry) are
        // transaction data too; they exist only once their migration (or first
        // use) created them, so they are cleared when present.
        $optionalTables = ['tbl_pos_reservations', 'tbl_pos_customers'];
        $truncateIfExists = static function (PDO $db, array $names): void {
            foreach ($names as $table) {
                $exists = $db->query("SHOW TABLES LIKE " . $db->quote($table))->fetchColumn() !== false;
                if ($exists) {
                    $db->exec("TRUNCATE TABLE `$table`;");
                }
            }
        };
        $truncateIfExists($pdo, $optionalTables);

        // Hotel front desk (pos_hotel_ledger.php): folios, room / city ledger
        // charges, collections and the complimentary log are transaction data.
        // City ledger accounts are master data (companies) and stay, so their
        // account-code counter stays too; folio and collection numbers restart.
        $truncateIfExists($pdo, [
            'tbl_pos_hotel_stays',
            'tbl_pos_ar_charges',
            'tbl_pos_ar_collections',
            'tbl_pos_complimentary',
            'tbl_pos_hotel_room_status_log',
        ]);
        // Room types and room assignments are setup data and stay; every room
        // starts the next batch clean.
        if ($pdo->query("SHOW TABLES LIKE " . $pdo->quote('tbl_pos_hotel_rooms'))->fetchColumn() !== false) {
            $pdo->exec("UPDATE tbl_pos_hotel_rooms SET hk_status = 'Clean', hk_remarks = NULL, status_updated_by = NULL, status_updated_at = NULL");
        }
        if ($pdo->query("SHOW TABLES LIKE " . $pdo->quote('tbl_pos_hotel_counters'))->fetchColumn() !== false) {
            $pdo->exec("DELETE FROM tbl_pos_hotel_counters WHERE counter_key <> 'city_ledger'");
        }

            // --- INSERT NEW COUNTER VALUES WITH CODES FROM BUSINESS UNITS ---
            // The business unit supplies the Category_Code and Unit_Code.
        $sql = "INSERT INTO tbl_pos_document_counters (
                        Category_Code,
                        Unit_Code,
                        next_billing_no,
                        next_invoice_no,
                        next_transaction_id,
                        next_order_slip_no,
                        next_refund_id,
                        next_void_id
                    )
                    SELECT
                        Category_Code,
                        Unit_Code,
                        :billing,
                        :invoice,
                        :trans_id,
                        :order_slip,
                        :refund_id,
                        :void_id
                    FROM tbl_main_business_units
                    LIMIT 1"; // one counter row for the (single) business unit

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
                ':billing'    => 3000000001,
                ':invoice'    => 4000000001,
                ':trans_id'   => 1000000001,
                ':order_slip' => 2000000001,
                ':refund_id'  => 9000000001,
                ':void_id'    => 8000000001
        ]);

        $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

        // --- REPORT (ARCHIVE) DATABASE ---
        $reportPdo = getConfiguredReportPdo();
        $reportPdo->exec("SET FOREIGN_KEY_CHECKS = 0;");

        $reportTables = [
                'lkp_loyalty_cs_name',
                'tbl_main_activity_logs',
                'tbl_main_transaction',
                'tbl_main_transaction_logs',
                'tbl_pos_discount_type_sales_type',
                'tbl_pos_ledger',
                'tbl_pos_loyalty_discounts',
                'tbl_pos_report_mirror_activation',
                'tbl_pos_report_transaction_map',
                'tbl_pos_shifting_records',
                'tbl_pos_transactions',
                'tbl_pos_transactions_customers',
                'tbl_pos_transactions_detailed',
                'tbl_pos_transactions_discounts',
                'tbl_pos_transactions_discounts_per_product',
                'tbl_pos_transactions_other_charges',
                'tbl_pos_transactions_payments',
                'tbl_pos_zreading_archive_log'
        ];

        foreach ($reportTables as $table) {
            $reportPdo->exec("TRUNCATE TABLE `$table`;");
        }
        $truncateIfExists($reportPdo, $optionalTables);

        $reportPdo->exec("SET FOREIGN_KEY_CHECKS = 1;");

        echo json_encode([
            "status" => "success",
            "message" => "All tables truncated in both the live and report databases. Document counters reset with Category and Unit codes."
        ]);

    } catch (Throwable $inner) {
        error_log("POS database reset error: " . $inner->getMessage());
        http_response_code(500);
        echo json_encode([
            "status" => "error",
            "message" => "Database reset failed."
        ]);
    } finally {
        try {
            $pdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
        } catch (Throwable $restoreError) {
            error_log("POS database reset FK restore error: " . $restoreError->getMessage());
        }
        try {
            if (isset($reportPdo)) {
                $reportPdo->exec("SET FOREIGN_KEY_CHECKS = 1;");
            }
        } catch (Throwable $restoreError) {
            error_log("POS database reset report-db FK restore error: " . $restoreError->getMessage());
        }
    }
} catch (Throwable $e) {
    error_log("POS database reset request error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => "Unable to process the database reset request."]);
}
