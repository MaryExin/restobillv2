<?php
declare(strict_types=1);
require __DIR__ . '/secure_guard.php';
require_once __DIR__ . '/../src/PosBusinessSetup.php';
require_once __DIR__ . '/pos_auto_schema.php';
header('Cache-Control: no-store');

try {
    if (($pos_developer_mode ?? false) !== true) throw new PosBusinessSetupError('Only the Developer account can manage business setup.', 403, 'DEVELOPER_REQUIRED');
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET', 'POST'], true)) { header('Allow: GET, POST, OPTIONS'); throw new PosBusinessSetupError('Method not allowed.', 405, 'METHOD_NOT_ALLOWED'); }
    $request = [];
    if ($method === 'POST') {
        if (!preg_match('~\Aapplication/json(?:\s*;|\s*$)~i', (string)($_SERVER['CONTENT_TYPE'] ?? ''))) throw new PosBusinessSetupError('Send the business form as JSON.', 415, 'INVALID_CONTENT_TYPE');
        $body = (string)file_get_contents('php://input', false, null, 0, 65537);
        if (strlen($body) > 65536) throw new PosBusinessSetupError('Business form is too large.', 413, 'REQUEST_TOO_LARGE');
        try { $request = json_decode($body, true, 32, JSON_THROW_ON_ERROR); }
        catch (JsonException $error) { throw new PosBusinessSetupError('Send a valid business form JSON object.', 400, 'INVALID_REQUEST'); }
        if (!is_array($request) || array_is_list($request)) throw new PosBusinessSetupError('Send a business form JSON object.', 400, 'INVALID_REQUEST');
    }
    $config = require __DIR__ . '/config.php';
    $pdo = new PDO('mysql:host=' . $config['host'] . ';port=' . (int)($config['port'] ?? 3306) . ';dbname=' . $config['db'] . ';charset=utf8mb4', $config['user'], $config['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    posEnsureTables($pdo, ['tbl_main_business_category', 'tbl_main_corporations', 'tbl_main_business_units', 'lkp_sales_type', 'tbl_pricing_by_sales_type']);
    $setup = new PosBusinessSetup($pdo, posDeveloperEnv('SECRET_KEY'), (string)$pos_user_id);
    $result = $method === 'GET' ? $setup->listing() : $setup->mutate($request);
    echo json_encode(['success' => true, 'data' => $result], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    $status = (int)$error->getCode();
    if (!in_array($status, [400, 403, 404, 405, 409, 413, 415, 422, 503], true)) $status = 500;
    if ($error instanceof PDOException && (string)$error->getCode() === '40001') $status = 409;
    if ($status >= 500) error_log('Business setup: ' . $error->getMessage());
    http_response_code($status);
    $failedMessage = isset($setup) && $setup->didCommit() ? 'The record was saved, but its response could not be completed. Reload the lists before trying again.' : 'Business setup could not be saved. No changes were committed.';
    echo json_encode(['success' => false, 'message' => $status === 500 ? $failedMessage : ($error instanceof PDOException ? 'Records are busy. Reload before saving again.' : PosBusinessSetup::manualMessage($error->getMessage())),
        'code' => $error instanceof PosBusinessSetupError ? $error->errorCode : ($status === 409 ? 'STALE_RECORD' : 'SETUP_ERROR'),
        'errors' => $error instanceof PosBusinessSetupError ? $error->errors : []], JSON_THROW_ON_ERROR);
}
