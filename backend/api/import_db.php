<?php

declare(strict_types=1);

// The obsolete importer used an unauthenticated upload to replace a fixed
// database. Keep its URL explicit and inert for old clients and bookmarks.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

http_response_code(410);
echo json_encode([
    'success' => false,
    'code' => 'LEGACY_IMPORT_DISABLED',
    'message' => 'Legacy database import is disabled. Ask your database administrator to restore a verified backup.',
], JSON_UNESCAPED_SLASHES);
