<?php
/**
 * Lists the transactions behind one X/Z-Reading figure (e.g. Cash, GCash,
 * Void, SC Disc) for the current open shift. Read-only: the connection is
 * switched to a read-only session and nothing is written.
 *
 * Filters and amount columns mirror generate_x_reading_pdf.php (readingType X)
 * and generate_z_reading_data.php (readingType Z) so the listed rows add up to
 * the figure shown on the reading.
 */
require_once __DIR__ . "/bootstrap.php";
require_once __DIR__ . "/pos_developer_auth.php";
require_once __DIR__ . "/pos_role_authorization.php";

header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json");

date_default_timezone_set('Asia/Manila');

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

$config = require __DIR__ . "/config.php";

function prtIdentifier($value, string $label): string
{
    $identifier = trim((string)$value);
    if ($identifier === "" || !preg_match('/^[A-Za-z0-9_]+$/', $identifier)) {
        throw new InvalidArgumentException("Invalid {$label} configured.");
    }
    return $identifier;
}

function prtInput(array $input, array $keys, string $default = ""): string
{
    foreach ($keys as $key) {
        if (isset($input[$key])) {
            return trim((string)$input[$key]);
        }
    }
    return $default;
}

// SQL expression that normalises a payment method the same way the readings do.
const PRT_METHOD_KEY = "UPPER(REPLACE(REPLACE(TRIM(b.payment_method), ' ', ''), '-', ''))";

// Transaction-level figures: status filter + amount column on tbl_pos_transactions.
const PRT_TRANSACTION_METRICS = [
    "sales" => ["status" => "Active", "column" => "TotalSales", "nonZero" => false],
    "vatableSales" => ["status" => "Active", "column" => "VATableSales", "nonZero" => true],
    "vatAmount" => ["status" => "Active", "column" => "VATableSales_VAT", "nonZero" => true],
    "vatExemptSales" => ["status" => "Active", "column" => "VATExemptSales", "nonZero" => true],
    "vatExemption" => ["status" => "Active", "column" => "VATExemptSales_VAT", "nonZero" => true],
    "zeroRatedSales" => ["status" => "Active", "column" => "VATZeroRatedSales", "nonZero" => true],
    "otherCharges" => ["status" => "Active", "column" => "OtherCharges", "nonZero" => true],
    "discount" => ["status" => "Active", "column" => "Discount", "nonZero" => true],
    "refund" => ["status" => "Refunded", "column" => "TotalAmountDue", "nonZero" => false],
    // X sums TotalSales for voids, Z sums TotalAmountDue.
    "void" => ["status" => "Voided", "column" => null, "nonZero" => false],
];

const PRT_PAYMENT_METRICS = ["payments", "cash", "cheque", "creditCard", "otherPayments"];

const PRT_DISCOUNT_METRICS = [
    "scDisc" => "Senior Citizen",
    "pwdDisc" => "PWD",
    "naacDisc" => "NAAC",
    "soloParentDisc" => "Solo Parent",
    "otherDisc" => null,
];

try {
    $raw = file_get_contents("php://input");
    $input = json_decode($raw, true);
    if (!$input || !is_array($input)) {
        $input = $_POST;
    }

    $posDbName = prtIdentifier($config["db"] ?? "db_cnc_pos", "POS database name");
    $reportDbName = prtIdentifier($config["report_db"] ?? "reports_database", "report database name");
    $charset = prtIdentifier($config["charset"] ?? "utf8mb4", "database charset");

    $scope = strtolower(prtInput($input, ["readingDatabaseScope", "reading_database_scope"], "cnc"));
    if ($scope !== "cnc" && $scope !== "report") {
        throw new InvalidArgumentException("Invalid reading database scope.");
    }
    $readingDbName = $scope === "report" ? $reportDbName : $posDbName;

    $readingType = strtoupper(prtInput($input, ["readingType", "reading_type"], "X")) === "Z" ? "Z" : "X";
    $metric = prtInput($input, ["metric"]);
    $paymentMethodKey = strtoupper(preg_replace('/[\s\-]+/', "", prtInput($input, ["paymentMethod", "payment_method"])));

    $isTransactionMetric = array_key_exists($metric, PRT_TRANSACTION_METRICS);
    $isPaymentMetric = in_array($metric, PRT_PAYMENT_METRICS, true);
    $isDiscountMetric = array_key_exists($metric, PRT_DISCOUNT_METRICS);

    if (!$isTransactionMetric && !$isPaymentMetric && !$isDiscountMetric) {
        throw new InvalidArgumentException("Unknown reading figure: {$metric}");
    }

    $pdo = new PDO(
        "mysql:host={$config['host']};dbname={$readingDbName};charset={$charset}",
        $config["user"],
        $config["pass"],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    $readingAccess = posDeveloperReadingAccess($scope, false, $pdo);
    if (!$readingAccess["authorized"]) {
        http_response_code(401);
        echo json_encode([
            "success" => false,
            "message" => "A valid POS access token is required. Report mode requires a Developer session."
        ]);
        exit;
    }

    if (!(bool)$readingAccess["is_developer"]) {
        posRoleAuthRequirePermission(
            $pdo,
            trim((string)($readingAccess["token"]["sub"] ?? "")),
            "reading",
            $readingType === "Z" ? "zReading" : "xReading"
        );
        // Only reachable from the Preview modal.
        posRoleAuthRequirePermission(
            $pdo,
            trim((string)($readingAccess["token"]["sub"] ?? "")),
            "reading",
            "readingPreview"
        );
    }

    posDeveloperMakePdoReadOnly($pdo);

    $categoryCode = prtInput($input, ["categoryCode", "category_code", "Category_Code"]);
    $unitCode = prtInput($input, ["unitCode", "unit_code", "Unit_Code"]);
    $terminalNumber = prtInput($input, ["terminalNumber", "terminal_number", "Terminal_Number"], "1");
    if ($terminalNumber === "") {
        $terminalNumber = "1";
    }

    if ($categoryCode === "" || $unitCode === "") {
        $fallbackUnit = $pdo->query("
            SELECT Category_Code, Unit_Code
            FROM tbl_main_business_units
            ORDER BY ID ASC
            LIMIT 1
        ")->fetch();

        if ($fallbackUnit) {
            if ($categoryCode === "") {
                $categoryCode = (string)$fallbackUnit["Category_Code"];
            }
            if ($unitCode === "") {
                $unitCode = (string)$fallbackUnit["Unit_Code"];
            }
        }
    }

    // Both readings report on the date the open shift started.
    $stmtShift = $pdo->prepare("
        SELECT Opening_DateTime
        FROM tbl_pos_shifting_records
        WHERE Category_Code = ?
          AND Unit_Code = ?
          AND terminal_number = ?
          AND Shift_Status = 'Open'
        ORDER BY Opening_DateTime DESC
        LIMIT 1
    ");
    $stmtShift->execute([$categoryCode, $unitCode, $terminalNumber]);
    $openingDateTime = $stmtShift->fetchColumn();

    if (!$openingDateTime) {
        throw new Exception("No open shifting record found for this terminal.");
    }

    $reportDate = date("Y-m-d", strtotime((string)$openingDateTime));

    // X-Reading can be filtered by cashier (name or username); Z is all cashiers.
    $selectedCashier = prtInput($input, ["selectedCashier", "selected_cashier"], "All Cashiers");
    $selectedCashierUsername = prtInput($input, ["selectedCashierUsername"]);
    $cashierLike = ".*";
    if ($readingType === "X" && $selectedCashier !== "" && $selectedCashier !== "All Cashiers") {
        $cashierMatchValues = array_values(array_unique(array_filter(
            [$selectedCashier, $selectedCashierUsername],
            fn($value) => $value !== ""
        )));
        $cashierLike = "^(" . implode("|", array_map(
            fn($value) => preg_quote($value),
            $cashierMatchValues
        )) . ")";
    }

    $where = [
        "a.Category_Code = ?",
        "a.Unit_Code = ?",
        "a.terminal_number = ?",
        "DATE(a.transaction_date) = ?",
    ];
    $params = [$categoryCode, $unitCode, $terminalNumber, $reportDate];

    if ($readingType === "X") {
        $where[] = "a.cashier REGEXP ?";
        $params[] = $cashierLike;
    }

    $paymentSelect = "NULL AS payment_method, NULL AS payment_reference,";
    $discountSelect = "a.discount_type AS discount_type,";
    $from = "tbl_pos_transactions a";

    if ($isTransactionMetric) {
        $definition = PRT_TRANSACTION_METRICS[$metric];
        $column = $definition["column"]
            ?? ($readingType === "Z" ? "TotalAmountDue" : "TotalSales");
        $amountExpr = "a.{$column}";
        if ($metric === "void") {
            // Same as the readings: a void made before billing has zero header
            // totals, so its amount comes from its item lines.
            $amountExpr = "CASE
                WHEN COALESCE(a.TotalSales, 0) = 0 AND COALESCE(a.TotalAmountDue, 0) = 0 THEN (
                    SELECT COALESCE(SUM(d.sales_quantity * d.selling_price), 0)
                    FROM tbl_pos_transactions_detailed d
                    WHERE d.transaction_id = a.transaction_id
                      AND d.Category_Code = a.Category_Code
                      AND d.Unit_Code = a.Unit_Code
                )
                ELSE a.{$column}
            END";
        }
        $where[] = "a.Status = ?";
        $params[] = $definition["status"];
        if ($definition["nonZero"]) {
            $where[] = "COALESCE(a.{$column}, 0) <> 0";
        }
    } elseif ($isPaymentMetric) {
        $from = "tbl_pos_transactions a
            INNER JOIN tbl_pos_transactions_payments b
                ON a.transaction_id = b.transaction_id
               AND a.Category_Code = b.Category_Code
               AND a.Unit_Code = b.Unit_Code";
        $paymentSelect = "TRIM(b.payment_method) AS payment_method, b.payment_reference AS payment_reference,";
        $where[] = "a.Status = 'Active'";

        $cashAmount = "(b.payment_amount - a.change_amount)";
        switch ($metric) {
            case "cash":
                $where[] = PRT_METHOD_KEY . " = 'CASH'";
                $amountExpr = $cashAmount;
                break;
            case "cheque":
                $where[] = PRT_METHOD_KEY . " = 'CHEQUE'";
                $amountExpr = "b.payment_amount";
                break;
            case "creditCard":
                $where[] = PRT_METHOD_KEY . " = 'CREDITCARD'";
                $amountExpr = "b.payment_amount";
                break;
            case "otherPayments":
                $where[] = PRT_METHOD_KEY . " NOT IN ('CASH', 'CHEQUE', 'CREDITCARD')";
                if ($paymentMethodKey !== "") {
                    $where[] = PRT_METHOD_KEY . " = ?";
                    $params[] = $paymentMethodKey;
                }
                $amountExpr = "b.payment_amount";
                break;
            default: // payments: every payment, cash net of change
                $amountExpr = "CASE WHEN " . PRT_METHOD_KEY . " = 'CASH' THEN {$cashAmount} ELSE b.payment_amount END";
                break;
        }
    } else {
        $discountType = PRT_DISCOUNT_METRICS[$metric];
        $namedTypes = array_values(array_filter(PRT_DISCOUNT_METRICS));
        $typePlaceholders = implode(", ", array_fill(0, count($namedTypes), "?"));

        if ($readingType === "Z") {
            // Z reads discount lines from tbl_pos_transactions_discounts filtered
            // by transaction date only (same as generate_z_reading_data.php).
            $from = "tbl_pos_transactions_discounts d
                LEFT JOIN tbl_pos_transactions a
                    ON d.transaction_id = a.transaction_id
                   AND d.Category_Code = a.Category_Code
                   AND d.Unit_Code = a.Unit_Code";
            $where = ["d.Status = 'Active'", "DATE(a.transaction_date) = ?"];
            $params = [$reportDate];
            $discountSelect = "d.discount_type AS discount_type, d.customer_name AS customer_name,";
            $amountExpr = "d.discount_amount";
            $typeColumn = "d.discount_type";
        } else {
            $where[] = "a.Status = 'Active'";
            $where[] = "COALESCE(a.Discount, 0) <> 0";
            $amountExpr = "a.Discount";
            $typeColumn = "a.discount_type";
        }

        if ($discountType !== null) {
            $where[] = "{$typeColumn} = ?";
            $params[] = $discountType;
        } else {
            $where[] = "{$typeColumn} NOT IN ({$typePlaceholders})";
            array_push($params, ...$namedTypes);
        }
    }

    if (strpos($discountSelect, "customer_name") === false) {
        $discountSelect .= " NULL AS customer_name,";
    }

    $sql = "
        SELECT
            a.transaction_id,
            a.invoice_no,
            a.billing_no,
            a.transaction_date,
            a.transaction_time,
            a.table_number,
            a.order_type,
            a.cashier,
            a.Status AS status,
            {$paymentSelect}
            {$discountSelect}
            COALESCE({$amountExpr}, 0) AS amount
        FROM {$from}
        WHERE " . implode("\n          AND ", $where) . "
        ORDER BY a.transaction_date ASC, a.transaction_time ASC, a.invoice_no ASC
        LIMIT 5000
    ";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $rows = [];
    $total = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $amount = (float)$row["amount"];
        $total += $amount;
        $rows[] = [
            "transactionId" => (string)($row["transaction_id"] ?? ""),
            "invoiceNo" => (string)($row["invoice_no"] ?? ""),
            "billingNo" => (string)($row["billing_no"] ?? ""),
            "transactionDate" => (string)($row["transaction_date"] ?? ""),
            "transactionTime" => (string)($row["transaction_time"] ?? ""),
            "tableNumber" => (string)($row["table_number"] ?? ""),
            "orderType" => (string)($row["order_type"] ?? ""),
            "cashier" => (string)($row["cashier"] ?? ""),
            "status" => (string)($row["status"] ?? ""),
            "paymentMethod" => $row["payment_method"] !== null ? (string)$row["payment_method"] : null,
            "paymentReference" => $row["payment_reference"] !== null ? (string)$row["payment_reference"] : null,
            "discountType" => $row["discount_type"] !== null ? (string)$row["discount_type"] : null,
            "customerName" => $row["customer_name"] !== null ? (string)$row["customer_name"] : null,
            "amount" => $amount,
        ];
    }

    echo json_encode([
        "success" => true,
        "data" => [
            "readingType" => $readingType,
            "metric" => $metric,
            "paymentMethod" => $paymentMethodKey,
            "reportDate" => $reportDate,
            "count" => count($rows),
            "total" => round($total, 2),
            "rows" => $rows,
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    if (http_response_code() < 400) {
        http_response_code($e instanceof InvalidArgumentException ? 422 : 500);
    }
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
    ]);
}
