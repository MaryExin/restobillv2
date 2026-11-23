<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    exit;
}

require __DIR__ . "/pdo.php";
require_once __DIR__ . "/pos_auto_schema.php";

function normalizeDiscountTypeKey($value)
{
    $value = strtolower(trim((string)$value));

    if ($value === "senior" || $value === "senior citizen" || $value === "senior citizen discount") {
        return "senior";
    }

    if ($value === "pwd" || $value === "pwd discount") {
        return "pwd";
    }

    if (
        $value === "naac" ||
        $value === "naac discount" ||
        $value === "national athletes and coaches" ||
        $value === "national athletes and coaches discount"
    ) {
        return "naac";
    }

    if (
        $value === "solo parent" ||
        $value === "solo parent discount" ||
        $value === "soloparent"
    ) {
        return "soloParent";
    }

    if ($value === "manual" || $value === "manual discount") {
        return "manual";
    }

    return "";
}

try {
    $raw = file_get_contents("php://input");
    $body = json_decode($raw, true) ?: [];

    $transaction_id = $body["transaction_id"] ?? ($_GET["transaction_id"] ?? "");
    $categoryCodeInput = trim((string)($body["category_code"] ?? $body["Category_Code"] ?? ($_GET["category_code"] ?? "")));
    $unitCodeInput = trim((string)($body["unit_code"] ?? $body["Unit_Code"] ?? ($_GET["unit_code"] ?? "")));
    $terminalNumberInput = trim((string)($body["terminal_number"] ?? ($_GET["terminal_number"] ?? "")));

    if (!$transaction_id) {
        throw new Exception("transaction_id is required");
    }

    posEnsureTables($pdo, ['tbl_pos_transactions', 'tbl_pos_transactions_detailed', 'tbl_inventory_products_masterlist', 'tbl_pos_transactions_payments', 'tbl_pos_transactions_other_charges', 'tbl_pos_transactions_discounts', 'tbl_pos_loyalty_discounts']);

    $txnWhere = "transaction_id = :transaction_id";
    $txnParams = [
        ":transaction_id" => $transaction_id,
    ];

    if ($categoryCodeInput !== "") {
        $txnWhere .= " AND Category_Code = :category_code";
        $txnParams[":category_code"] = $categoryCodeInput;
    }

    if ($unitCodeInput !== "") {
        $txnWhere .= " AND Unit_Code = :unit_code";
        $txnParams[":unit_code"] = $unitCodeInput;
    }

    if ($terminalNumberInput !== "") {
        $txnWhere .= " AND terminal_number = :terminal_number";
        $txnParams[":terminal_number"] = $terminalNumberInput;
    }

    /* ---------------------------------------
       0. MAIN TRANSACTION SUMMARY
    --------------------------------------- */
    $sqlTxn = "
        SELECT
            ID,
            transaction_id,
            Category_Code,
            Unit_Code,
            Project_Code,
            transaction_type,
            transaction_date,
            transaction_time,
            terminal_number,
            purchase_order_no,
            order_slip_no,
            billing_no,
            invoice_no,
            table_number,
            order_type,
            customer_exclusive_id,
            customer_head_count,
            customer_count_for_discount,
            discount_type,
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
            payment_method,
            change_amount,
            short_over,
            special_instructions,
            cashier,
            remarks,
            order_status,
            status,
            void_id,
            void_remarks,
            void_date,
            refund_id,
            refund_remarks,
            refund_date,
            date_recorded
        FROM tbl_pos_transactions
        WHERE {$txnWhere}
        LIMIT 1
    ";

    $stmtTxn = $pdo->prepare($sqlTxn);
    $stmtTxn->execute($txnParams);
    $transactionSummary = $stmtTxn->fetch(PDO::FETCH_ASSOC);

    if (!$transactionSummary) {
        throw new Exception("Transaction not found.");
    }

    $categoryCode = trim((string)($transactionSummary["Category_Code"] ?? ""));
    $unitCode = trim((string)($transactionSummary["Unit_Code"] ?? ""));

    /* ---------------------------------------
       1. ITEMS
    --------------------------------------- */
    $sqlItems = "
        SELECT
            d.ID,
            d.transaction_id,
            d.Category_Code,
            d.Unit_Code,
            d.transaction_date,
            d.product_id,
            d.sku,
            d.sales_quantity,
            d.landing_cost,
            d.unit_cost,
            d.selling_price,
            d.vatable,
            d.isDiscountable,
            d.order_status,
            COALESCE(m.item_name, d.product_id) AS item_name,
            COALESCE(m.unit_of_measure, d.product_id) AS unit_of_measure
        FROM tbl_pos_transactions_detailed d
        LEFT JOIN tbl_inventory_products_masterlist m
          ON m.product_id = d.product_id
        WHERE d.transaction_id = :transaction_id
          AND d.Category_Code = :Category_Code
          AND d.Unit_Code = :Unit_Code
        ORDER BY d.ID ASC
    ";

    $stmtItems = $pdo->prepare($sqlItems);
    $stmtItems->execute([
        ":transaction_id" => $transaction_id,
        ":Category_Code" => $categoryCode,
        ":Unit_Code" => $unitCode,
    ]);
    $items = $stmtItems->fetchAll(PDO::FETCH_ASSOC);

    /* ---------------------------------------
       2. PAYMENTS
    --------------------------------------- */
    $sqlPayments = "
        SELECT
            ID,
            transaction_id,
            Category_Code,
            Unit_Code,
            Project_Code,
            transaction_date,
            payment_method,
            payment_amount,
            payment_reference
        FROM tbl_pos_transactions_payments
        WHERE transaction_id = :transaction_id
          AND Category_Code = :Category_Code
          AND Unit_Code = :Unit_Code
        ORDER BY ID ASC
    ";

    $stmtPayments = $pdo->prepare($sqlPayments);
    $stmtPayments->execute([
        ":transaction_id" => $transaction_id,
        ":Category_Code" => $categoryCode,
        ":Unit_Code" => $unitCode,
    ]);
    $payments = $stmtPayments->fetchAll(PDO::FETCH_ASSOC);

    /* ---------------------------------------
       3. OTHER CHARGES
    --------------------------------------- */
    $sqlCharges = "
        SELECT
            ID,
            transaction_id,
            Category_Code,
            Unit_Code,
            Project_Code,
            transaction_date,
            particulars,
            amount,
            reference
        FROM tbl_pos_transactions_other_charges
        WHERE transaction_id = :transaction_id
          AND Category_Code = :Category_Code
          AND Unit_Code = :Unit_Code
        ORDER BY ID ASC
    ";

    $stmtCharges = $pdo->prepare($sqlCharges);
    $stmtCharges->execute([
        ":transaction_id" => $transaction_id,
        ":Category_Code" => $categoryCode,
        ":Unit_Code" => $unitCode,
    ]);
    $otherCharges = $stmtCharges->fetchAll(PDO::FETCH_ASSOC);

    /* ---------------------------------------
       4. ACTIVE DISCOUNT ROWS
    --------------------------------------- */
    $sqlDiscountRows = "
        SELECT
            id,
            transaction_id,
            Category_Code,
            Unit_Code,
            customer_id,
            discount_type,
            discount_amount,
            customer_name,
            date_of_birth,
            gender,
            tin,
            contact_no,
            status,
            usertracker,
            created_at
        FROM tbl_pos_transactions_discounts
        WHERE transaction_id = :transaction_id
          AND Category_Code = :Category_Code
          AND Unit_Code = :Unit_Code
          AND status = 'Active'
        ORDER BY customer_id ASC, id ASC
    ";

    $stmtDiscountRows = $pdo->prepare($sqlDiscountRows);
    $stmtDiscountRows->execute([
        ":transaction_id" => $transaction_id,
        ":Category_Code" => $categoryCode,
        ":Unit_Code" => $unitCode,
    ]);
    $discountRows = $stmtDiscountRows->fetchAll(PDO::FETCH_ASSOC);

    /* ---------------------------------------
       4b. LOYALTY POINTS REDEMPTION (if any)
    --------------------------------------- */
    $sqlLoyaltyDiscount = "
        SELECT
            id,
            transaction_id,
            Category_Code,
            Unit_Code,
            loyalty_member_id,
            customer_name,
            phone_number,
            points_redeemed,
            points_earned,
            discount_amount,
            status,
            created_at
        FROM tbl_pos_loyalty_discounts
        WHERE transaction_id = :transaction_id
          AND Category_Code = :Category_Code
          AND Unit_Code = :Unit_Code
          AND status = 'Active'
        ORDER BY id DESC
        LIMIT 1
    ";

    $stmtLoyaltyDiscount = $pdo->prepare($sqlLoyaltyDiscount);
    $stmtLoyaltyDiscount->execute([
        ":transaction_id" => $transaction_id,
        ":Category_Code" => $categoryCode,
        ":Unit_Code" => $unitCode,
    ]);
    $loyaltyDiscount = $stmtLoyaltyDiscount->fetch(PDO::FETCH_ASSOC) ?: null;

    /* ---------------------------------------
       5. GROUPED DISCOUNT COUNTS
    --------------------------------------- */
    $discountCounts = [
        "senior" => 0,
        "pwd" => 0,
        "naac" => 0,
        "soloParent" => 0,
        "manual" => 0,
    ];

    // Generic bucket, by exact discount_type label, so custom (non-statutory)
    // discount lines added via the Discount Types picker also reload
    // correctly here -- $discountCounts above only understands the 5
    // original hardcoded types.
    $discountCountsByLabel = [];

    foreach ($discountRows as $row) {
        $key = normalizeDiscountTypeKey($row["discount_type"] ?? "");
        if ($key !== "") {
            $discountCounts[$key]++;
        }

        $label = trim((string)($row["discount_type"] ?? ""));
        if ($label === "") {
            continue;
        }
        if (!isset($discountCountsByLabel[$label])) {
            $discountCountsByLabel[$label] = ["count" => 0, "amount" => 0.0];
        }
        $discountCountsByLabel[$label]["count"]++;
        $discountCountsByLabel[$label]["amount"] += (float)($row["discount_amount"] ?? 0);
    }

    echo json_encode([
        "success" => true,
        "message" => "Transaction details fetched successfully.",
        "transaction_summary" => $transactionSummary,
        "discount_counts" => $discountCounts,
        "discount_counts_by_label" => $discountCountsByLabel,
        "items" => $items,
        "payments" => $payments,
        "other_charges" => $otherCharges,
        "discount_rows" => $discountRows,
        "loyalty_discount" => $loyaltyDiscount,
    ]);
} catch (Throwable $e) {
    http_response_code($e instanceof PosAutoSchemaException ? 503 : 500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "transaction_summary" => null,
        "discount_counts" => [
            "senior" => 0,
            "pwd" => 0,
            "naac" => 0,
            "soloParent" => 0,
            "manual" => 0,
        ],
        "discount_counts_by_label" => [],
        "items" => [],
        "payments" => [],
        "other_charges" => [],
        "discount_rows" => [],
        "loyalty_discount" => null,
    ]);
}
