<?php
declare(strict_types=1);

// Separate process avoids the production authentication helper's static cache.
// Only read fixture credentials, and return assertions rather than secrets.
$options = getopt('', ['root:', 'credentials:', 'socket:']);
$root = realpath((string)($options['root'] ?? ''));
$credentials = realpath((string)($options['credentials'] ?? ''));
if (!$root || !$credentials || !str_starts_with($root, '/private/tmp/lightem-') || !str_starts_with($credentials, '/private/tmp/lightem-')) {
    throw new RuntimeException('Developer authentication fixture requires isolated temporary paths.');
}
require $root . '/vendor/autoload.php';
$_ENV = Dotenv\Dotenv::parse((string)file_get_contents($root . '/.env'));
if (isset($options['socket'])) {
    $_ENV['DB_HOST'] = 'localhost';
    ini_set('pdo_mysql.default_socket', (string)$options['socket']);
}
require $root . '/api/pos_role_authorization.php';
$contents = (string)file_get_contents($credentials);
preg_match('/^Developer password: (.+)$/m', $contents, $developerMatch);
preg_match('/^POS password: (.+)$/m', $contents, $adminMatch);
$password = $developerMatch[1] ?? '';
$adminPassword = $adminMatch[1] ?? '';
$pdo = posDeveloperDatabaseConnection();
if (!$pdo instanceof PDO) throw new RuntimeException('Cannot connect to the isolated developer authentication fixture.');
$subject = posDeveloperSubject();
$payload = ['sub' => $subject, 'pos_developer_mode' => true, 'pos_developer_full_access' => true,
    'pos_developer_version' => posDeveloperCredentialVersion()];
$admin = (string)$pdo->query("SELECT uuid FROM tbl_users_global_assignment WHERE email='admin'")->fetchColumn();
$GLOBALS['pos_developer_mode'] = false;
$checks = [
    'configured' => posDeveloperConfigured(),
    'validPassword' => $password !== '' && posDeveloperAuthenticate('developer', $password),
    'caseInsensitiveUsername' => posDeveloperAuthenticate('  DeVeLoPeR  ', $password),
    'wrongPasswordDenied' => !posDeveloperAuthenticate('developer', $password . '!'),
    'adminPasswordDenied' => $password !== $adminPassword && !posDeveloperAuthenticate('developer', $adminPassword),
    'subjectIsSeparate' => $subject !== '' && $subject !== $admin && (int)$pdo->query('SELECT COUNT(*) FROM tbl_users_global_assignment WHERE uuid=' . $pdo->quote($subject))->fetchColumn() === 0,
    'notOrdinaryUser' => (int)$pdo->query("SELECT COUNT(*) FROM tbl_users_global_assignment WHERE LOWER(TRIM(email))='developer'")->fetchColumn() === 0,
    'validFullAccessToken' => posDeveloperFullAccessTokenIsValid($payload),
    'wrongSubjectDenied' => !posDeveloperFullAccessTokenIsValid(array_replace($payload, ['sub' => $admin])),
    'wrongVersionDenied' => !posDeveloperFullAccessTokenIsValid(array_replace($payload, ['pos_developer_version' => 'invalid'])),
    'adminRoleIsolated' => !posRoleAuthHasPermission($pdo, $admin, 'settings', 'roleAccess'),
];
$GLOBALS['pos_developer_mode'] = true;
$checks['developerRoleAccess'] = posRoleAuthHasPermission($pdo, $subject, 'settings', 'roleAccess');
echo json_encode($checks, JSON_THROW_ON_ERROR) . PHP_EOL;
exit(in_array(false, $checks, true) ? 1 : 0);
