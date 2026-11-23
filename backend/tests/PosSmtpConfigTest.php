<?php
declare(strict_types=1);

$vendor = $argv[1] ?? dirname(__DIR__, 2) . '/installer/cache/backend-bundle-dependencies/vendor';
require $vendor . '/autoload.php';
require_once dirname(__DIR__) . '/src/PosSmtpConfig.php';
$checks = 0;
function check(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}
function rejects(callable $fn, string $label): void {
    try { $fn(); } catch (RuntimeException $e) {
        check($e->getCode() === 503, $label);
        return;
    }
    throw new RuntimeException($label);
}

foreach (['SMTP_HOST','SMTP_USERNAME','SMTP_PASSWORD','SMTP_FROM_ADDRESS','SMTP_FROM_NAME',
    'SMTP_PORT','SMTP_ENCRYPTION','SMTP_BOARD_CC'] as $key) {
    unset($_ENV[$key]);
    putenv($key);
}
rejects(fn() => PosSmtpConfig::createMailer(), 'Missing settings must fail before SMTP connection.');
$_ENV += [
    'SMTP_HOST' => 'smtp.example.invalid', 'SMTP_USERNAME' => 'fixture-user',
    'SMTP_PASSWORD' => ' fixture-only password ', 'SMTP_FROM_ADDRESS' => 'fixture@example.invalid',
    'SMTP_FROM_NAME' => 'Fixture Store',
];
$mail = PosSmtpConfig::createMailer();
check($mail->Mailer === 'smtp' && $mail->Host === 'smtp.example.invalid', 'Configured transport is preserved.');
check($mail->Password === ' fixture-only password ', 'Password whitespace is preserved.');
check($mail->SMTPAuth && $mail->Port === 587 && $mail->SMTPSecure === 'tls', 'Secure default transport.');
check($mail->From === 'fixture@example.invalid' && $mail->FromName === 'Fixture Store', 'Configured sender.');
$_ENV['SMTP_PORT'] = '465'; $_ENV['SMTP_ENCRYPTION'] = 'ssl';
$mail = PosSmtpConfig::createMailer();
check($mail->Port === 465 && $mail->SMTPSecure === 'ssl', 'Existing SSL servers remain configurable.');
$_ENV['SMTP_PORT'] = 'not-a-port';
rejects(fn() => PosSmtpConfig::createMailer(), 'Malformed port is rejected.');
$_ENV['SMTP_PORT'] = '587'; $_ENV['SMTP_ENCRYPTION'] = 'invalid';
rejects(fn() => PosSmtpConfig::createMailer(), 'Malformed security setting is rejected.');
$_ENV['SMTP_ENCRYPTION'] = 'tls'; $_ENV['SMTP_FROM_ADDRESS'] = 'invalid';
rejects(fn() => PosSmtpConfig::createMailer(), 'Malformed sender is rejected.');
check(PosSmtpConfig::recipients('SMTP_BOARD_CC') === [], 'Optional CC defaults empty.');
$_ENV['SMTP_BOARD_CC'] = 'one@example.invalid, two@example.invalid;one@example.invalid';
check(PosSmtpConfig::recipients('SMTP_BOARD_CC') === ['one@example.invalid','two@example.invalid'], 'Configured CC list deduplicates.');
$_ENV['SMTP_BOARD_CC'] = 'invalid';
rejects(fn() => PosSmtpConfig::recipients('SMTP_BOARD_CC'), 'Malformed recipient is rejected.');
echo "PASS $checks SMTP configuration checks; no mail sent.\n";
