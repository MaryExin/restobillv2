<?php
declare(strict_types=1);
require_once __DIR__ . '/reset-receipt.php';
if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    try {
        $options = getopt('', ['root:', 'build-id:']);
        echo json_encode(lightemResetStatus(lightemRoot((string)($options['root'] ?? '')), (string)($options['build-id'] ?? '')), JSON_THROW_ON_ERROR) . PHP_EOL;
    } catch (Throwable $error) { lightemFail($error); }
}
