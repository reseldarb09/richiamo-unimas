<?php
// Shared email helper for the whole project (PHPMailer + Gmail SMTP).
//
// Usage from any page:
//     require_once __DIR__ . '/../includes/mailer.php';
//     sendEmail('ali@example.com', 'Ali', 'Your order RC-1234', "Hi Ali,\n\nYour order is confirmed.");
//
// Returns true if the email was handed to Gmail, false if it failed or email
// is not set up. It never stops the page, so a mail problem cannot break an
// order or a password reset.
//
// The Gmail address and App Password live in includes/mail_config.php, which
// is NOT on GitHub. Copy mail_config.example.php to mail_config.php and fill it in.

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

require_once __DIR__ . '/lib/PHPMailer/Exception.php';
require_once __DIR__ . '/lib/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/lib/PHPMailer/SMTP.php';

if (!function_exists('mailConfig')) {
    function mailConfig(): ?array
    {
        static $config = false;
        if ($config === false) {
            $file   = __DIR__ . '/mail_config.php';
            try {
                $config = is_file($file) ? require $file : null;
            } catch (\Throwable $e) {            // e.g. a typo in mail_config.php
                error_log('mail_config.php error: ' . $e->getMessage());
                $config = null;
            }
            if (!is_array($config) || empty($config['username']) || empty($config['password'])
                || str_contains($config['password'], 'xxxx')) {
                $config = null;   // not set up yet
            }
        }
        return $config;
    }
}

if (!function_exists('mailEnabled')) {
    // True when mail_config.php exists and is filled in.
    function mailEnabled(): bool
    {
        return mailConfig() !== null;
    }
}

if (!function_exists('sendEmail')) {
    /**
     * @param string $toEmail  recipient address
     * @param string $toName   recipient name (can be '')
     * @param string $subject  subject line
     * @param string $body     plain-text message (new lines are kept)
     */
    function sendEmail(string $toEmail, string $toName, string $subject, string $body): bool
    {
        $config = mailConfig();
        if ($config === null || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host       = $config['host'] ?? 'smtp.gmail.com';
            $mail->Port       = (int) ($config['port'] ?? 587);
            $mail->SMTPAuth   = true;
            $mail->Username   = $config['username'];
            $mail->Password   = $config['password'];
            $secure = $config['secure'] ?? 'tls';
            if ($secure === 'none') {             // local test servers only
                $mail->SMTPSecure  = '';
                $mail->SMTPAutoTLS = false;
            } else {
                $mail->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->Timeout    = 15;
            $mail->CharSet    = 'UTF-8';

            $mail->setFrom($config['username'], $config['from_name'] ?? 'Richiamo Coffee UNIMAS');
            $mail->addAddress($toEmail, $toName);

            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body    = '<div style="font-family:Arial,sans-serif;font-size:14px;line-height:1.6;color:#2b1d14;">'
                           . nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'))
                           . '<hr style="border:none;border-top:1px solid #eee;margin:20px 0;">'
                           . '<small style="color:#888;">Richiamo Coffee UNIMAS &middot; This is an automated email.</small></div>';
            $mail->AltBody = $body;

            $mail->send();
            return true;
        } catch (\Throwable $e) {       // never break the page because of email
            error_log('sendEmail failed: ' . $mail->ErrorInfo);
            return false;
        }
    }
}

if (!function_exists('sendHtmlEmail')) {
    /**
     * Send an HTML email (e.g. a receipt). $embeds maps a cid name to an image file,
     * e.g. ['richiamo_logo' => '/path/logo.jpeg'] and <img src="cid:richiamo_logo"> in the HTML.
     */
    function sendHtmlEmail(string $toEmail, string $toName, string $subject, string $html,
                           string $altText = '', array $embeds = []): bool
    {
        $config = mailConfig();
        if ($config === null || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host     = $config['host'] ?? 'smtp.gmail.com';
            $mail->Port     = (int) ($config['port'] ?? 587);
            $mail->SMTPAuth = true;
            $mail->Username = $config['username'];
            $mail->Password = $config['password'];
            $secure = $config['secure'] ?? 'tls';
            if ($secure === 'none') {
                $mail->SMTPSecure  = '';
                $mail->SMTPAutoTLS = false;
            } else {
                $mail->SMTPSecure = $secure === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            }
            $mail->Timeout = 15;
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($config['username'], $config['from_name'] ?? 'Richiamo Coffee UNIMAS');
            $mail->addAddress($toEmail, $toName);
            foreach ($embeds as $cid => $file) {
                if (is_file($file)) {
                    $mail->addEmbeddedImage($file, $cid);
                }
            }
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $html;
            $mail->AltBody = $altText !== '' ? $altText : trim(strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $html)));
            $mail->send();
            return true;
        } catch (\Throwable $e) {       // never break the page because of email
            error_log('sendHtmlEmail failed: ' . $mail->ErrorInfo);
            return false;
        }
    }
}
