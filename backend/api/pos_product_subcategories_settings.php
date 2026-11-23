<?php
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization");
header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
    http_response_code(200);
    exit;
}

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    require __DIR__ . "/secure_guard.php";
}

require __DIR__ . "/pdo.php";
require_once __DIR__ . "/pos_auto_schema.php";
require_once __DIR__ . "/pos_role_authorization.php";

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    posRoleAuthRequirePermission(
        $pdo,
        (string)($GLOBALS["pos_user_id"] ?? ""),
        "settings",
        "productSubcategories"
    );
}

const SUBCATEGORIES_CATEGORY    = "Display";
const SUBCATEGORIES_DESCRIPTION = "Enable Product Subcategories";

function respond($success, $message, $data = null, $statusCode = 200)
{
    http_response_code($statusCode);
    echo json_encode(["success" => $success, "message" => $message, "data" => $data]);
    exit;
}

function normalizeBoolean($value)
{
    $value = trim((string)($value ?? ""));
    return in_array(strtolower($value), ["true", "1", "yes", "on"]) ? "True" : "False";
}

function readSetting(PDO $pdo): bool
{
    $stmt = $pdo->prepare("
        SELECT `value` FROM tbl_pos_settings
        WHERE category = :category AND description = :description
        ORDER BY ID DESC LIMIT 1
    ");
    $stmt->execute([":category" => SUBCATEGORIES_CATEGORY, ":description" => SUBCATEGORIES_DESCRIPTION]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return normalizeBoolean($row["value"] ?? "False") === "True";
}

function saveSetting(PDO $pdo, bool $enabled): void
{
    $existingStmt = $pdo->prepare("
        SELECT ID FROM tbl_pos_settings
        WHERE category = :category AND description = :description
        ORDER BY ID DESC LIMIT 1
    ");
    $existingStmt->execute([":category" => SUBCATEGORIES_CATEGORY, ":description" => SUBCATEGORIES_DESCRIPTION]);
    $existingId = $existingStmt->fetchColumn();

    $val = $enabled ? "True" : "False";

    if ($existingId) {
        $pdo->prepare("UPDATE tbl_pos_settings SET `value` = :v WHERE ID = :id")
            ->execute([":v" => $val, ":id" => (int)$existingId]);
    } else {
        $nextId = (int)$pdo->query("SELECT COALESCE(MAX(ID), 0) + 1 FROM tbl_pos_settings")->fetchColumn();
        $pdo->prepare("INSERT INTO tbl_pos_settings (ID, category, description, `value`) VALUES (:id, :cat, :desc, :v)")
            ->execute([":id" => $nextId, ":cat" => SUBCATEGORIES_CATEGORY, ":desc" => SUBCATEGORIES_DESCRIPTION, ":v" => $val]);
    }
}

try {
    posEnsureTables($pdo, ['tbl_pos_settings']);
    $method = $_SERVER["REQUEST_METHOD"];

    if ($method === "GET") {
        respond(true, "Product subcategories settings loaded.", ["enable_subcategories" => readSetting($pdo)]);
    }

    if ($method !== "POST") {
        respond(false, "Method not allowed.", null, 405);
    }

    $body = json_decode(file_get_contents("php://input"), true) ?? [];

    if (array_key_exists("enable_subcategories", $body)) {
        saveSetting($pdo, normalizeBoolean($body["enable_subcategories"]) === "True");
    }

    respond(true, "Product subcategories settings saved.", ["enable_subcategories" => readSetting($pdo)]);
} catch (PosAutoSchemaException $e) {
    respond(false, $e->getMessage(), null, 503);
} catch (Throwable $e) {
    error_log("POS product subcategories settings error: " . $e->getMessage());
    respond(false, "Unable to process product subcategory settings.", null, 500);
}
