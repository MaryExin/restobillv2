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

try {
    posEnsureTables($pdo, ['tbl_pos_list_of_other_charges']);

    $sql = "
        SELECT
            ID,
            category,
            particulars
        FROM tbl_pos_list_of_other_charges
        WHERE category = 'POS'
        ORDER BY ID ASC
    ";

    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Other charges fetched successfully.",
        "charges" => $rows,
    ]);
} catch (Throwable $e) {
    http_response_code($e instanceof PosAutoSchemaException ? 503 : 500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "charges" => [],
    ]);
}