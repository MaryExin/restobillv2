<?php

declare(strict_types=1);

// Library mode is used by QR acceptance so both writes share one transaction.
if (!defined('RESTOBILL_SAVE_ORDER_LIBRARY')) {
    require_once __DIR__ . "/cors.php";
    header("Access-Control-Allow-Origin: *");
    header("Access-Control-Allow-Methods: POST, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Content-Type: application/json");
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit;
    }
    require __DIR__ . "/bootstrap.php";
}

require_once __DIR__ . "/pos_report_mirror.php";
require_once __DIR__ . "/pos_order_schema.php";
require_once __DIR__ . "/pos_report_mirror_activation.php";
require_once __DIR__ . "/../src/PosOrderItemInstructions.php";
require_once __DIR__ . "/../src/PosOrderAudit.php";
require_once __DIR__ . "/../src/PosOrderAllergies.php";
// Preserve optional product-group support on installed terminals that provide it.
$productGroupsPath = dirname(__DIR__) . '/src/PosOrderProductGroups.php';
if (is_file($productGroupsPath)) {
    require_once $productGroupsPath;
}



/**
 * Allocate and increment a named counter from tbl_pos_document_counters.
 * MySQL/MariaDB-safe when called inside beginTransaction().
 */
function allocateDocumentCounter(
    PDO $pdo,
    string $categoryCode,
    string $unitCode,
    string $counterColumn
): int {
    $allowed = [
        'next_transaction_id' => 1000000001,
        'next_order_slip_no'  => 2000000001,
        'next_billing_no'     => 3000000001,
        'next_invoice_no'     => 4000000001,
    ];

    if (!array_key_exists($counterColumn, $allowed)) {
        throw new Exception("Unsupported counter column: {$counterColumn}");
    }

    $defaultStart = $allowed[$counterColumn];

    $stmt = $pdo->prepare("
        SELECT Category_Code, Unit_Code, {$counterColumn}
        FROM tbl_pos_document_counters
        WHERE Category_Code = :cc
          AND Unit_Code = :uc
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->execute([
        ':cc' => $categoryCode,
        ':uc' => $unitCode
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $insert = $pdo->prepare("
            INSERT INTO tbl_pos_document_counters (
                Category_Code,
                Unit_Code,
                next_transaction_id,
                next_order_slip_no,
                next_billing_no,
                next_invoice_no
            ) VALUES (
                :cc,
                :uc,
                :next_transaction_id,
                :next_order_slip_no,
                :next_billing_no,
                :next_invoice_no
            )
        ");

        try {
            $insert->execute([
                ':cc' => $categoryCode,
                ':uc' => $unitCode,
                ':next_transaction_id' => 1000000001,
                ':next_order_slip_no'  => 2000000001,
                ':next_billing_no'     => 3000000001,
                ':next_invoice_no'     => 4000000001,
            ]);
        } catch (Throwable $e) {
            // Another request may have inserted the row first.
        }

        $stmt->execute([
            ':cc' => $categoryCode,
            ':uc' => $unitCode
        ]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$row) {
        throw new Exception("Failed to initialize document counter row.");
    }

    $allocatedNumber = isset($row[$counterColumn]) ? (int)$row[$counterColumn] : 0;
    if ($allocatedNumber <= 0) {
        $allocatedNumber = $defaultStart;
    }

    $update = $pdo->prepare("
        UPDATE tbl_pos_document_counters
        SET {$counterColumn} = :next_number
        WHERE Category_Code = :cc
          AND Unit_Code = :uc
    ");
    $update->execute([
        ':next_number' => $allocatedNumber + 1,
        ':cc' => $categoryCode,
        ':uc' => $unitCode
    ]);

    return $allocatedNumber;
}

/** Save a POS order, optionally inside a transaction owned by a caller. */
function posSaveOrder(PDO $pdo, array $config, array $data, bool $manageTransaction = true): array
{
    $reportMirrorActivation = null;
    try {
    $Category_Code = (string)($data["Category_Code"] ?? '');
    $Unit_Code = (string)($data["Unit_Code"] ?? '');
    $transaction_type = (string)($data["transaction_type"] ?? '');
    $transaction_date = (string)($data["transaction_date"] ?? '');
    $transaction_time = (string)($data["transaction_time"] ?? '');
    $terminal_number = (string)($data["terminal_number"] ?? '');
    $table_number = (string)($data["table_number"] ?? '');
    $order_type = (string)($data["order_type"] ?? '');
    $customer_head_count = (int)($data["customer_head_count"] ?? 0);
    $discount_type = 'No Discount';
    $payment_method = '';
    $special_instructions = (string)($data["special_instructions"] ?? '');
    if (array_key_exists('allergy_notes', $data)) PosOrderAllergies::normalize($data['allergy_notes']);
    $cashier = (string)($data["cashier"] ?? '');
    $remarks = (string)($data["remarks"] ?? '');
    $order_status = (string)($data["order_status"] ?? '');
    $status = (string)($data["status"] ?? '');
    $void_date = (string)($data["void_date"] ?? '');
    $refund_date = (string)($data["refund_date"] ?? '');
    $date_recorded = date("Y-m-d H:i:s");

    $user_id = (string)($data["user_id"] ?? '');
    $user_name = (string)($data["user_name"] ?? $cashier);

    $cart_items = $data["cart_items"] ?? [];
    if (is_string($cart_items)) {
        $decodedCart = json_decode($cart_items, true);
        $cart_items = is_array($decodedCart) ? $decodedCart : [];
    }

    if ($Category_Code === '' || $Unit_Code === '') {
        throw new Exception("Category_Code and Unit_Code are required.");
    }

    if (!is_array($cart_items) || empty($cart_items)) {
        throw new InvalidArgumentException("No cart items received");
    }

    if ($manageTransaction) {
        posEnsureTables($pdo, POS_ORDER_STORAGE_TABLES);
    }
    $hasItemInstruction = posOrderHasItemInstructionColumn($pdo);
    posOrderValidateItemInstructions($cart_items, $hasItemInstruction);

    if ($manageTransaction) {
        $pdo->beginTransaction();
    } elseif (!$pdo->inTransaction()) {
        throw new LogicException("The caller must own the order transaction.");
    }
    if (strcasecmp(trim($order_type), 'DINE IN') === 0 && $table_number !== '') {
        // QR acceptance checks occupancy under this same scoped table lock.
        $tableLock = $pdo->prepare('SELECT ID FROM tbl_pos_tables WHERE category_code=? AND unit_code=? AND table_name=? FOR UPDATE');
        $tableLock->execute([$Category_Code, $Unit_Code, $table_number]);
        $tableLock->fetchAll(PDO::FETCH_COLUMN);
    }
    $productGroups = class_exists('PosOrderProductGroups', false) ? new PosOrderProductGroups($pdo) : null;
    if ($productGroups !== null) {
        $cart_items = $productGroups->prepareItems($cart_items, $Category_Code, $Unit_Code, $order_type);
    }

    $transaction_id = allocateDocumentCounter(
        $pdo,
        $Category_Code,
        $Unit_Code,
        'next_transaction_id'
    );

    $order_slip_no = allocateDocumentCounter(
        $pdo,
        $Category_Code,
        $Unit_Code,
        'next_order_slip_no'
    );

    // Unbilled fields used to rely on MySQL's permissive implicit ''/0 values.
    // Supply those neutral values explicitly so strict standalone databases
    // preserve the same pending-order behavior until the normal billing step.
    $sql = "INSERT INTO tbl_pos_transactions (
        transaction_id,
        Category_Code,
        Unit_Code,
        transaction_type,
        transaction_date,
        transaction_time,
        terminal_number,
        order_slip_no,
        table_number,
        order_type,
        customer_head_count,
        discount_type,
        payment_method,
        special_instructions,
        cashier,
        remarks,
        order_status,
        status,
        void_date,
        refund_date,
        date_recorded,
        Project_Code,
        purchase_order_no,
        billing_no,
        invoice_no,
        customer_count_for_discount,
        TotalSales,
        Discount,
        OtherCharges,
        TotalAmountDue,
        VATableSales,
        VATableSales_VAT,
        VATExemptSales,
        VATExemptSales_VAT,
        VATZeroRatedSales,
        payment_amount,
        change_amount,
        short_over,
        void_id,
        void_remarks,
        refund_id,
        refund_remarks
    ) VALUES (
        :transaction_id,
        :Category_Code,
        :Unit_Code,
        :transaction_type,
        :transaction_date,
        :transaction_time,
        :terminal_number,
        :order_slip_no,
        :table_number,
        :order_type,
        :customer_head_count,
        :discount_type,
        :payment_method,
        :special_instructions,
        :cashier,
        :remarks,
        :order_status,
        :status,
        :void_date,
        :refund_date,
        :date_recorded,
        '',
        0, 0, 0, 0,
        0, 0, 0, 0,
        0, 0, 0, 0, 0,
        0, 0, 0,
        0, '', 0, ''
    )";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ":transaction_id" => $transaction_id,
        ":Category_Code" => $Category_Code,
        ":Unit_Code" => $Unit_Code,
        ":transaction_type" => $transaction_type,
        ":transaction_date" => $transaction_date,
        ":transaction_time" => $transaction_time,
        ":terminal_number" => $terminal_number,
        ":order_slip_no" => $order_slip_no,
        ":table_number" => $table_number,
        ":order_type" => $order_type,
        ":customer_head_count" => $customer_head_count,
        ":discount_type" => $discount_type,
        ":payment_method" => $payment_method,
        ":special_instructions" => $special_instructions,
        ":cashier" => $cashier,
        ":remarks" => $remarks,
        ":order_status" => $order_status,
        ":status" => $status,
        ":void_date" => $void_date,
        ":refund_date" => $refund_date,
        ":date_recorded" => $date_recorded
    ]);

    // Capture the physical source row now. Later child inserts replace
    // PDO::lastInsertId(); the first skipped mirror stores this exact ID as
    // the immutable activation audit boundary.
    $sourcePosId = trim((string)$pdo->lastInsertId());
    if ($sourcePosId === "" || !preg_match('/^\d+$/', $sourcePosId) || (int)$sourcePosId <= 0) {
        $sourceIdStmt = $pdo->prepare("
            SELECT CAST(`ID` AS CHAR)
            FROM `tbl_pos_transactions`
            WHERE `transaction_id` = ?
              AND `Category_Code` = ?
              AND `Unit_Code` = ?
            ORDER BY `ID` DESC
            LIMIT 1
        ");
        $sourceIdStmt->execute([(string)$transaction_id, $Category_Code, $Unit_Code]);
        $sourcePosId = trim((string)$sourceIdStmt->fetchColumn());
    }
    if ($sourcePosId === "" || !preg_match('/^\d+$/', $sourcePosId) || (int)$sourcePosId <= 0) {
        throw new RuntimeException("Unable to identify the saved POS transaction row.");
    }

    $sqlDetails = posOrderDetailInsertSql($hasItemInstruction, true);

    $stmtDetails = $pdo->prepare($sqlDetails);

    $totalAmount = 0.0;

    foreach ($cart_items as $item) {
        $product_id = (string)($item["product_id"] ?? '');
        $sku = (string)($item["sku"] ?? '');
        $sales_quantity = round((float)($item["sales_quantity"] ?? 0), 4);
        $landing_cost = round((float)($item["landing_cost"] ?? 0), 4);
        $unit_cost = round((float)($item["unit_cost"] ?? 0), 4);
        $selling_price = round((float)($item["selling_price"] ?? 0), 4);
        $vatable = (string)($item["vatable"] ?? 'Yes');
        $isDiscountable = (string)($item["isDiscountable"] ?? '');
        $detail_status = (string)($item["order_status"] ?? '');

        $detailParams = [
            ":transaction_id" => $transaction_id,
            ":Category_Code" => $Category_Code,
            ":Unit_Code" => $Unit_Code,
            ":transaction_date" => $transaction_date,
            ":product_id" => $product_id,
            ":sku" => $sku,
            ":sales_quantity" => $sales_quantity,
            ":landing_cost" => $landing_cost,
            ":unit_cost" => $unit_cost,
            ":selling_price" => $selling_price,
            ":vatable" => $vatable,
            ":isDiscountable" => $isDiscountable,
            ":order_status" => $detail_status
        ];
        if ($hasItemInstruction) {
            $detailParams[':item_instruction'] = posOrderItemInstruction($item);
        }
        $stmtDetails->execute($detailParams);
        if ($productGroups !== null) {
            $productGroups->storePart((string)$pdo->lastInsertId(), (string)$transaction_id, $Category_Code, $Unit_Code, $item);
        }

        $lineTotal = round($sales_quantity * $selling_price, 2);
        $totalAmount += $lineTotal;

    }

    $savedAllergyNotes = PosOrderAllergies::savePos($pdo, $Category_Code, $Unit_Code, (string)$transaction_id, $data, $user_id);

    $activity_date_time = date("Y-m-d H:i:s");
    $type_of_activity = "POS ORDER";
    $activity_performed = "SAVE ORDER";
    $values_of_data = posOrderAuditSummary($transaction_id, $order_slip_no, $cart_items, $totalAmount, null, $Unit_Code);

    $sqlActivityLog = "INSERT INTO tbl_main_activity_logs (
        Category_Code,
        Unit_Code,
        activity_date_time,
        user_id,
        user_name,
        type_of_activity,
        activity_performed,
        values_of_data
    ) VALUES (
        :Category_Code,
        :Unit_Code,
        :activity_date_time,
        :user_id,
        :user_name,
        :type_of_activity,
        :activity_performed,
        :values_of_data
    )";

    $stmtActivityLog = $pdo->prepare($sqlActivityLog);
    $stmtActivityLog->execute([
        ":Category_Code" => $Category_Code,
        ":Unit_Code" => posBillAuditStoredUnit($pdo, 'tbl_main_activity_logs', $Unit_Code),
        ":activity_date_time" => $activity_date_time,
        ":user_id" => $user_id,
        ":user_name" => $user_name,
        ":type_of_activity" => $type_of_activity,
        ":activity_performed" => $activity_performed,
        ":values_of_data" => $values_of_data
    ]);

    $Register = $terminal_number !== '' ? $terminal_number : 'POS';
    $Trans_Date = $transaction_date !== '' ? $transaction_date : date("Y-m-d");
    $Reference_No = (string)$order_slip_no;
    $Trans_Type = $transaction_type !== '' ? $transaction_type : 'ORDER';
    $User_ID = posOrderAuditLegacyUserId($user_id);
    $Amount = round((float)$totalAmount, 2);
    $Description = posOrderAuditDescription("POS Save Order | Transaction ID: {$transaction_id} | Slip No: {$order_slip_no} | Cashier: {$cashier} | Order Type: {$order_type}", $Unit_Code, $user_id);
    $Log_Date = date("Y-m-d");
    $Log_Time = date("H:i:s");

    $sqlTransactionLog = "INSERT INTO tbl_main_transaction_logs (
        Category_Code,
        Unit_Code,
        Register,
        Trans_Date,
        Reference_No,
        Trans_Type,
        User_ID,
        Amount,
        Description,
        Log_Date,
        Log_Time
    ) VALUES (
        :Category_Code,
        :Unit_Code,
        :Register,
        :Trans_Date,
        :Reference_No,
        :Trans_Type,
        :User_ID,
        :Amount,
        :Description,
        :Log_Date,
        :Log_Time
    )";

    $stmtTransactionLog = $pdo->prepare($sqlTransactionLog);
    $stmtTransactionLog->execute([
        ":Category_Code" => $Category_Code,
        ":Unit_Code" => posBillAuditStoredUnit($pdo, 'tbl_main_transaction_logs', $Unit_Code),
        ":Register" => $Register,
        ":Trans_Date" => $Trans_Date,
        ":Reference_No" => $Reference_No,
        ":Trans_Type" => $Trans_Type,
        ":User_ID" => $User_ID,
        ":Amount" => $Amount,
        ":Description" => $Description,
        ":Log_Date" => $Log_Date,
        ":Log_Time" => $Log_Time
    ]);

    $posDbName = posReportMirrorIdentifier(
        $config["db"] ?? "db_cnc_pos",
        "POS database name"
    );
    $reportDbName = posReportMirrorIdentifier(
        $config["report_db"] ?? "reports_database",
        "report database name"
    );
    $reportSkipInterval = posReportMirrorGetSkipInterval(
        $pdo,
        $posDbName,
        $reportDbName
    );

    // Claim and sequence allocation are constant-time and part of the sale
    // transaction. Sequence 1 therefore identifies the first successfully
    // committed transaction using the skipping approach.
    $pdo->exec("SAVEPOINT pos_report_mirror_activation");
    try {
        $reportMirrorActivation = posReportMirrorActivationClaimAndNextSequence(
            $pdo,
            $config,
            $sourcePosId,
            (string)$transaction_id,
            $transaction_date,
            $reportSkipInterval
        );
        $pdo->exec("RELEASE SAVEPOINT pos_report_mirror_activation");
    } catch (Throwable $activationError) {
        try {
            $pdo->exec("ROLLBACK TO SAVEPOINT pos_report_mirror_activation");
            $pdo->exec("RELEASE SAVEPOINT pos_report_mirror_activation");
        } catch (Throwable $savepointError) {
            error_log(
                "Unable to restore POS report activation savepoint: " .
                $savepointError->getMessage()
            );
        }
        error_log("Unable to activate POS report skipping: " . $activationError->getMessage());
        $reportMirrorActivation = [
            "status" => "activation_failed",
            "active" => false,
            "migration_required" => false,
            "source_sequence" => null,
        ];
    }

    $activationStatus = (string)($reportMirrorActivation["status"] ?? "");
    $sourceSequence = (int)($reportMirrorActivation["source_sequence"] ?? 0);
    $activationKey = trim((string)($reportMirrorActivation["activation_key"] ?? ""));
    $canMirrorWithSkipping = $activationStatus === "active"
        || $activationStatus === "not_required"
        || (
            $reportSkipInterval === 0
            && $activationStatus === "waiting_for_first_skipped_transaction"
        );

    if ($canMirrorWithSkipping) {
        mirrorPosTransactionToReport(
            $pdo,
            $config,
            (string)$transaction_id,
            $Category_Code,
            $Unit_Code,
            true,
            $reportSkipInterval,
            $sourceSequence > 0 ? $sourceSequence : max(1, (int)$sourcePosId),
            $activationKey !== "" ? $activationKey : null,
            $sourceSequence > 0 ? $sourceSequence : null
        );
    } else {
        // Fail open for the sale, but do not create skipped report data with
        // no durable boundary. After the migration is installed, the next
        // successful save becomes the activation row and sequence 1.
        error_log(
            "POS report mirror skipped because activation state is unavailable: " .
            ($activationStatus !== "" ? $activationStatus : "unknown")
        );
    }

    if ($manageTransaction) {
        $pdo->commit();
    }

    return [
        "status" => "success",
        "message" => "Transaction saved successfully",
        "transaction_id" => $transaction_id,
        "order_slip_no" => $order_slip_no,
        "total_amount" => round($totalAmount, 2),
        "allergy_notes" => $savedAllergyNotes,
        "report_mirror_activation" => $reportMirrorActivation
    ];
    } catch (Throwable $error) {
        if ($manageTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}

if (defined('RESTOBILL_SAVE_ORDER_LIBRARY')) {
    return;
}

date_default_timezone_set('Asia/Manila');
try {
    $raw = file_get_contents("php://input");
    $json = json_decode($raw, true);
    $data = is_array($json) ? $json : $_POST;
    $config = require __DIR__ . "/config.php";
    $database = new Database(
        $config["host"] ?? "localhost",
        $config["db"] ?? "",
        $config["user"] ?? "",
        $config["pass"] ?? "",
        $config["driver"] ?? "mysql",
        $config["sqlite_path"] ?? "",
        (int)($config['port'] ?? 3306)
    );
    $pdo = $database->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo json_encode(posSaveOrder($pdo, $config, $data));
} catch (Throwable $error) {
    // Retain the legacy empty-cart response status for existing POS callers.
    http_response_code($error instanceof PosAutoSchemaException ? 503 : ($error instanceof InvalidArgumentException && $error->getMessage() === 'No cart items received' ? 200 : ($error instanceof InvalidArgumentException && $error->getCode() === 400 ? 400 : 500)));
    echo json_encode(["status" => "error", "message" => $error->getMessage()]);
}
