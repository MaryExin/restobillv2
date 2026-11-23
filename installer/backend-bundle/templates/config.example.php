<?php
// New installation only. Keep your existing api/config.php when updating.
// This must match DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS in htdocs/.env.
require_once __DIR__ . '/cors.php';

return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'user' => 'ENTER_YOUR_DATABASE_USER',
    'pass' => 'ENTER_YOUR_DATABASE_PASSWORD',
    'db' => 'ENTER_YOUR_PRIMARY_DATABASE_NAME',
    'report_db' => 'reports_database',
    'charset' => 'utf8mb4',
];
