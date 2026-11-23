<?php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

class EmailSendController
{
    public function __construct()
    {}

    public function sendEmail($host, $username, $password, $from, $to, $subject, $body)
    {
        $mail = PosSmtpConfig::createMailer($host, $username, $password, $from);

        try {
            $mail->addAddress($to);

            // Email content
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $body;

            // Send the email
            $mail->send();

        } catch (Exception $e) {
            throw new RuntimeException('Unable to send email. Check the private SMTP settings.', 503);
        }
    }

    public function sendEmailtoBoard($host, $username, $password, $from, $to, $cc, $subject, $body)
{
    $mail = PosSmtpConfig::createMailer($host, $username, $password, $from);

    try {
        $mail->addAddress($to);

        // Add CC recipients
        if (!empty($cc)) {
            if (is_array($cc)) {
                foreach ($cc as $ccRecipient) {
                    $mail->addCC($ccRecipient);
                }
            } else {
                $mail->addCC($cc);
            }
        }

        // Email content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;

        // Send the email
        $mail->send();
    } catch (Exception $e) {
        throw new RuntimeException('Unable to send email. Check the private SMTP settings.', 503);
    }
}

}
