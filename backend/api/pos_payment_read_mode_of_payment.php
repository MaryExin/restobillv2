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
    posEnsureTables($pdo, ['tbl_mode_of_payment']);

    $sql = "
        SELECT
            seq,
            mop_id,
            mop,
            sl_code,
            reference_On_Off,
            MOP_On_Off
        FROM tbl_mode_of_payment
        ORDER BY seq ASC
    ";

    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Mode of payment fetched successfully.",
        "modes" => $rows,
    ]);
} catch (Throwable $e) {
    http_response_code($e instanceof PosAutoSchemaException ? 503 : 500);
    echo json_encode([
        "success" => false,
        "message" => $e->getMessage(),
        "modes" => [],
    ]);
}