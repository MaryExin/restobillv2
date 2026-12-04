<?php
require_once __DIR__ . "/cors.php";


header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");
header("Content-Type: application/json");

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$config = require __DIR__ . "/config.php";
require_once __DIR__ . "/pos_report_mirror.php";
require_once __DIR__ . "/pos_order_schema.php";
require_once __DIR__ . "/../src/PosOrderItemInstructions.php";
require_once __DIR__ . "/../src/PosCurrentBillItems.php";
require_once __DIR__ . "/../src/PosOrderSnapshot.php";
require_once __DIR__ . "/../src/PosOrderAllergies.php";
$productGroupsPath = dirname(__DIR__) . '/src/PosOrderProductGroups.php';
if (is_file($productGroupsPath)) {
    require_once $productGroupsPath;
}

$conn = new mysqli(
    $config["host"],
    $config["user"],
    $config["pass"],
    $config["db"],
    (int)($config['port'] ?? 3306)
);

if ($conn->connect_error) {
    die(json_encode([
        "status" => "error",
        "message" => "Database connection failed: " . $conn->connect_error
    ]));
}

$conn->set_charset("utf8mb4");
date_default_timezone_set('Asia/Manila');

$transaction_id = isset($_POST["transaction_id"]) ? (int) $_POST["transaction_id"] : 0;

$Category_Code = $_POST["Category_Code"] ?? '';
$Unit_Code = $_POST["Unit_Code"] ?? '';
$transaction_type = $_POST["transaction_type"] ?? '';
$transaction_date = $_POST["transaction_date"] ?? '';
$transaction_time = $_POST["transaction_time"] ?? '';
$terminal_number = $_POST["terminal_number"] ?? '';
$table_number = $_POST["table_number"] ?? '';
$order_type = $_POST["order_type"] ?? '';
$customer_head_count = $_POST["customer_head_count"] ?? '';
$discount_type = 'No Discount';
$payment_method = $_POST["payment_method"] ?? '';
$special_instructions = $_POST["special_instructions"] ?? '';
$cashier = $_POST["cashier"] ?? '';
$remarks = $_POST["remarks"] ?? '';
$order_status = $_POST["order_status"] ?? '';
$status = $_POST["status"] ?? '';
$void_date = $_POST["void_date"] ?? '';
$refund_date = $_POST["refund_date"] ?? '';

/**
 * Added user info for logs
 */
$user_id = $_POST["user_id"] ?? '';
$user_name = $_POST["user_name"] ?? $cashier;

$cart_items = isset($_POST["cart_items"]) ? json_decode($_POST["cart_items"], true) : [];

if ($transaction_id <= 0) {
    echo json_encode([
        "status" => "error",
        "message" => "Invalid transaction_id"
    ]);
    exit;
}

if (!is_array($cart_items) || count($cart_items) === 0) {
    echo json_encode([
        "status" => "error",
        "message" => "No cart items received"
    ]);
    exit;
}

$stmtUpdate = null;
$stmtDelete = null;
$stmtDetails = null;
$stmtActivityLog = null;
$stmtTransactionLog = null;
$lockTransaction = null;

try {
    if (array_key_exists('allergy_notes', $_POST)) PosOrderAllergies::normalize($_POST['allergy_notes']);
    $originalCartItems = null;
    if (array_key_exists('original_cart_items', $_POST)) {
        if (!is_string($_POST['original_cart_items'])) throw new InvalidArgumentException('original_cart_items must be a JSON array.', 400);
        try {
            $originalCartItems = json_decode($_POST['original_cart_items'], true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new InvalidArgumentException('original_cart_items must be a JSON array.', 400);
        }
        if (!is_array($originalCartItems) || !str_starts_with(ltrim($_POST['original_cart_items']), '[')) {
            throw new InvalidArgumentException('original_cart_items must be a JSON array.', 400);
        }
    }
    posEnsureTables($conn, [...POS_TRANSACTION_MIRROR_SOURCE_TABLES, 'tbl_main_activity_logs', 'tbl_main_transaction_logs', 'tbl_pos_order_allergy_logs']);
    $hasItemInstruction = posOrderHasItemInstructionColumn($conn);
    posOrderValidateItemInstructions($cart_items, $hasItemInstruction);

    if (!$conn->begin_transaction()) {
        throw new Exception("Failed to start transaction: " . $conn->error);
    }

    $lockTransaction = $conn->prepare("
        SELECT 
            transaction_id,
            order_slip_no,
            remarks,
            status,
            order_status
        FROM tbl_pos_transactions
        WHERE transaction_id = ?
          AND Category_Code = ?
          AND Unit_Code = ?
        LIMIT 1
        FOR UPDATE
    ");
    if (!$lockTransaction) {
        throw new Exception("Lock prepare error: " . $conn->error);
    }

    $lockTransaction->bind_param("iss", $transaction_id, $Category_Code, $Unit_Code);
    if (!$lockTransaction->execute()) {
        throw new Exception("Lock execute error: " . $lockTransaction->error);
    }

    $lockResult = $lockTransaction->get_result();
    $existing = $lockResult ? $lockResult->fetch_assoc() : null;
    $lockTransaction->close();
    $lockTransaction = null;

    if (!$existing) {
        throw new Exception("Transaction not found.");
    }

    posAssertBillNotCancelled($existing);

    if (
        strcasecmp((string)($existing['remarks'] ?? ''), 'Paid') === 0 ||
        strcasecmp((string)($existing['status'] ?? ''), 'Paid') === 0
    ) {
        throw new Exception("Paid transaction can no longer be updated from this endpoint.");
    }

    $order_slip_no = $existing["order_slip_no"] ?? '';
    posOrderAssertCurrentSnapshot($conn, (string)$transaction_id, (string)$Category_Code, (string)$Unit_Code, $originalCartItems);
    $remarks = posOrderPreserveRebillRemarks($existing, (string)$remarks);
    $productGroups = class_exists('PosOrderProductGroups', false) ? new PosOrderProductGroups($conn) : null;
    if ($productGroups !== null) {
        $cart_items = $productGroups->prepareItems($cart_items, (string)$Category_Code, (string)$Unit_Code, (string)$order_type, (string)$transaction_id);
        posOrderValidateItemInstructions($cart_items, $hasItemInstruction);
    }

    $sqlUpdate = "UPDATE tbl_pos_transactions SET
        Category_Code=?,
        Unit_Code=?,
        transaction_type=?,
        transaction_date=?,
        transaction_time=?,
        terminal_number=?,
        table_number=?,
        order_type=?,
        customer_head_count=?,
        discount_type=?,
        payment_method=?,
        special_instructions=?,
        cashier=?,
        remarks=?,
        order_status=?,
        status=?,
        void_date=?,
        refund_date=?
        WHERE transaction_id=? AND Category_Code=? AND Unit_Code=?";

    $stmtUpdate = $conn->prepare($sqlUpdate);
    if (!$stmtUpdate) {
        throw new Exception("Update Prepare Error: " . $conn->error);
    }

    $stmtUpdate->bind_param(
        "ssssssssssssssssssiss",
        $Category_Code,
        $Unit_Code,
        $transaction_type,
        $transaction_date,
        $transaction_time,
        $terminal_number,
        $table_number,
        $order_type,
        $customer_head_count,
        $discount_type,
        $payment_method,
        $special_instructions,
        $cashier,
        $remarks,
        $order_status,
        $status,
        $void_date,
        $refund_date,
        $transaction_id,
        $Category_Code,
        $Unit_Code
    );

    if (!$stmtUpdate->execute()) {
        throw new Exception("Update Execute Error: " . $stmtUpdate->error);
    }
    $stmtUpdate->close();
    $stmtUpdate = null;

    if ($productGroups !== null) {
        $productGroups->clearOrder((string)$transaction_id, (string)$Category_Code, (string)$Unit_Code);
    }
    $stmtDelete = $conn->prepare("DELETE FROM tbl_pos_transactions_detailed WHERE transaction_id=? AND Category_Code=? AND Unit_Code=?");
    if (!$stmtDelete) {
        throw new Exception("Delete Prepare Error: " . $conn->error);
    }

    $stmtDelete->bind_param("iss", $transaction_id, $Category_Code, $Unit_Code);
    if (!$stmtDelete->execute()) {
        throw new Exception("Delete Execute Error: " . $stmtDelete->error);
    }
    $stmtDelete->close();
    $stmtDelete = null;

    $sqlDetails = posOrderDetailInsertSql($hasItemInstruction);

    $stmtDetails = $conn->prepare($sqlDetails);
    if (!$stmtDetails) {
        throw new Exception("Details Prepare Error: " . $conn->error);
    }

    $totalAmount = 0;
    $itemSummary = [];

    foreach ($cart_items as $item) {
        $product_id = $item["product_id"] ?? '';
        $sku = $item["sku"] ?? '';
        $sales_quantity = isset($item["sales_quantity"]) ? round((float) $item["sales_quantity"], 4) : 0;
        $landing_cost = isset($item["landing_cost"]) ? (float) $item["landing_cost"] : 0;
        $unit_cost = isset($item["unit_cost"]) ? (float) $item["unit_cost"] : 0;
        $selling_price = isset($item["selling_price"]) ? (float) $item["selling_price"] : 0;
        $vatable = isset($item["vatable"]) ? (string) $item["vatable"] : 'Yes';
        $isDiscountable = isset($item["isDiscountable"]) ? (string) $item["isDiscountable"] : '';
        $detail_status = $item["order_status"] ?? '';

        $detailValues = [
            $transaction_id,
            $Category_Code,
            $Unit_Code,
            $transaction_date,
            $product_id,
            $sku,
            $sales_quantity,
            $landing_cost,
            $unit_cost,
            $selling_price,
            $vatable,
            $isDiscountable,
            $detail_status
        ];
        if ($hasItemInstruction) {
            $detailValues[] = posOrderItemInstruction($item);
        }
        $stmtDetails->bind_param(
            'isssssddddsss' . ($hasItemInstruction ? 's' : ''),
            ...$detailValues
        );

        if (!$stmtDetails->execute()) {
            throw new Exception("Details Execute Error: " . $stmtDetails->error);
        }
        if ($productGroups !== null) {
            $productGroups->storePart((string)$conn->insert_id, (string)$transaction_id, (string)$Category_Code, (string)$Unit_Code, $item);
        }

        $lineTotal = $sales_quantity * $selling_price;
        $totalAmount += $lineTotal;

        $itemSummary[] = [
            "product_id" => $product_id,
            "sku" => $sku,
            "qty" => $sales_quantity,
            "selling_price" => $selling_price,
            "line_total" => $lineTotal
        ];
    }

    $stmtDetails->close();
    $stmtDetails = null;

    /**
     * INSERT INTO tbl_main_activity_logs
     */
    $activity_date_time = date("Y-m-d H:i:s");
    $type_of_activity = "POS ORDER";
    $activity_performed = "UPDATE ORDER";

    $values_of_data = json_encode([
        "transaction_id" => $transaction_id,
        "order_slip_no" => $order_slip_no,
        "transaction_type" => $transaction_type,
        "transaction_date" => $transaction_date,
        "transaction_time" => $transaction_time,
        "terminal_number" => $terminal_number,
        "table_number" => $table_number,
        "order_type" => $order_type,
        "customer_head_count" => $customer_head_count,
        "payment_method" => $payment_method,
        "cashier" => $cashier,
        "remarks" => $remarks,
        "order_status" => $order_status,
        "status" => $status,
        "total_amount" => $totalAmount,
        "cart_items" => $itemSummary
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $sqlActivityLog = "INSERT INTO tbl_main_activity_logs (
        Category_Code,
        Unit_Code,
        activity_date_time,
        user_id,
        user_name,
        type_of_activity,
        activity_performed,
        values_of_data
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)";

    $stmtActivityLog = $conn->prepare($sqlActivityLog);
    if (!$stmtActivityLog) {
        throw new Exception("Activity log prepare failed: " . $conn->error);
    }

    $stmtActivityLog->bind_param(
        "ssssssss",
        $Category_Code,
        $Unit_Code,
        $activity_date_time,
        $user_id,
        $user_name,
        $type_of_activity,
        $activity_performed,
        $values_of_data
    );

    if (!$stmtActivityLog->execute()) {
        throw new Exception("Activity log insert failed: " . $stmtActivityLog->error);
    }
    $stmtActivityLog->close();
    $stmtActivityLog = null;

    /**
     * INSERT INTO tbl_main_transaction_logs
     */
    $Register = $terminal_number !== '' ? $terminal_number : 'POS';
    $Trans_Date = $transaction_date !== '' ? $transaction_date : date("Y-m-d");
    $Reference_No = (string)$order_slip_no;
    $Trans_Type = "UPDATE ORDER";
    $User_ID = is_numeric($user_id) ? (int)$user_id : 0;
    $Amount = (float)$totalAmount;
    $Description = "POS Update Order | Transaction ID: {$transaction_id} | Slip No: {$order_slip_no} | Cashier: {$cashier} | Order Type: {$order_type}";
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
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

    $stmtTransactionLog = $conn->prepare($sqlTransactionLog);
    if (!$stmtTransactionLog) {
        throw new Exception("Transaction log prepare failed: " . $conn->error);
    }

    $stmtTransactionLog->bind_param(
        "ssssssidsss",
        $Category_Code,
        $Unit_Code,
        $Register,
        $Trans_Date,
        $Reference_No,
        $Trans_Type,
        $User_ID,
        $Amount,
        $Description,
        $Log_Date,
        $Log_Time
    );

    if (!$stmtTransactionLog->execute()) {
        throw new Exception("Transaction log insert failed: " . $stmtTransactionLog->error);
    }
    $stmtTransactionLog->close();
    $stmtTransactionLog = null;

    $savedAllergyNotes = PosOrderAllergies::savePos($conn, (string)$Category_Code, (string)$Unit_Code, (string)$transaction_id, $_POST, (string)$user_id);
    $savedOriginalCartItems = posOrderReadSnapshot($conn, (string)$transaction_id, (string)$Category_Code, (string)$Unit_Code);
    if (!$conn->commit()) {
        throw new Exception("Commit failed: " . $conn->error);
    }

    $reportMirrorWarning = "";
    try {
        $dsn = "mysql:host={$config['host']};dbname={$config['db']};charset={$config['charset']}" . ";port=" . (int)($config['port'] ?? 3306);
        $mirrorPdo = new PDO($dsn, $config["user"], $config["pass"], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        mirrorPosTransactionToReport($mirrorPdo, $config, (string)$transaction_id, $Category_Code, $Unit_Code);
    } catch (Throwable $mirrorError) {
        $reportMirrorWarning = $mirrorError->getMessage();
    }

    echo json_encode([
        "status" => "success",
        "message" => "Transaction updated successfully",
        "transaction_id" => $transaction_id,
        "order_slip_no" => $order_slip_no,
        "total_amount" => $totalAmount,
        "allergy_notes" => $savedAllergyNotes,
        "original_cart_items" => $savedOriginalCartItems,
        "requires_rebilling" => $remarks === 'Pending QR Rebill',
        "report_mirror_warning" => $reportMirrorWarning
    ]);
} catch (Throwable $e) {
    try {
        @$conn->rollback();
    } catch (Throwable $rollbackError) {
    }

    $errorStatus = (int)$e->getCode();
    http_response_code(in_array($errorStatus, [400, 409, 503], true) ? $errorStatus : 500);
    echo json_encode([
        "status" => "error",
        "message" => $e->getMessage()
    ]);
} finally {
    if ($lockTransaction instanceof mysqli_stmt) {
        $lockTransaction->close();
    }

    if ($stmtUpdate instanceof mysqli_stmt) {
        $stmtUpdate->close();
    }

    if ($stmtDelete instanceof mysqli_stmt) {
        $stmtDelete->close();
    }

    if ($stmtDetails instanceof mysqli_stmt) {
        $stmtDetails->close();
    }

    if ($stmtActivityLog instanceof mysqli_stmt) {
        $stmtActivityLog->close();
    }

    if ($stmtTransactionLog instanceof mysqli_stmt) {
        $stmtTransactionLog->close();
    }

    $conn->close();
}
?>
