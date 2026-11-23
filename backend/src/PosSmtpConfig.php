<?php

use PHPMailer\PHPMailer\PHPMailer;

/** Private deployment settings. No customer-facing form may supply credentials. */
final class PosSmtpConfig
{
    public static function value(string $name, string $default = ''): string
    {
        $value = $_ENV[$name] ?? getenv($name);
        if ($value === false || $value === null || $value === '') return $default;
        return $name === 'SMTP_PASSWORD' ? (string)$value : trim((string)$value);
    }

    public static function recipients(string $name): array
    {
        $value = self::value($name);
        if ($value === '') return [];
        $addresses = preg_split('/[,;\s]+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($addresses as $address) {
            if (!filter_var($address, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Email recipients are not configured correctly.', 503);
            }
        }
        return array_values(array_unique($addresses));
    }

    public static function createMailer($host = null, $username = null, $password = null, $from = null): PHPMailer
    {
        $host = trim((string)($host ?? self::value('SMTP_HOST')));
        $username = trim((string)($username ?? self::value('SMTP_USERNAME')));
        $password = (string)($password ?? self::value('SMTP_PASSWORD'));
        $from = trim((string)($from ?? self::value('SMTP_FROM_ADDRESS')));
        $port = filter_var(self::value('SMTP_PORT', '587'), FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $encryption = strtolower(self::value('SMTP_ENCRYPTION', 'tls'));
        if ($host === '' || $username === '' || $password === '' ||
            !filter_var($from, FILTER_VALIDATE_EMAIL) || $port === false ||
            !in_array($encryption, ['tls', 'ssl'], true)) {
            throw new RuntimeException('Email delivery is not configured. Set the private SMTP settings on the server.', 503);
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->SMTPDebug = 0;
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = $password;
        $mail->SMTPSecure = $encryption;
        $mail->Port = $port;
        $mail->Timeout = 30;
        $mail->setFrom($from, self::value('SMTP_FROM_NAME', 'POS'));
        return $mail;
    }
}
