<?php
// Sending email with PHPMailer over SMTP (Gmail by default). Settings: includes/mail_settings.php.
// Your private settings; falls back to the blank example (no email sent) when the file is missing.
// On hosting (Vercel) the private file is not uploaded: MAIL_USERNAME / MAIL_PASSWORD (and
// optionally MAIL_HOST, MAIL_PORT, MAIL_SECURE, APP_URL) come from environment variables instead.
if (!is_file(__DIR__ . '/mail_settings.php') && (string) getenv('MAIL_USERNAME') !== '') {
    $env = static fn(string $k, string $d = ''): string => (string) (getenv($k) ?: $d);
    define('MAIL_HOST', $env('MAIL_HOST', 'smtp.gmail.com'));
    define('MAIL_PORT', (int) $env('MAIL_PORT', '465'));
    define('MAIL_SECURE', $env('MAIL_SECURE', 'ssl'));
    define('MAIL_USERNAME', $env('MAIL_USERNAME'));
    define('MAIL_PASSWORD', $env('MAIL_PASSWORD'));
    define('MAIL_FROM_NAME', $env('MAIL_FROM_NAME', 'Django Girls Sierra Leone'));
    define('MAIL_SHOW_LINK_IF_NOT_SENT', false);
    define('APP_URL', $env('APP_URL'));
} else {
    require_once is_file(__DIR__ . '/mail_settings.php') ? __DIR__ . '/mail_settings.php' : __DIR__ . '/mail_settings.example.php';
}
require_once __DIR__ . '/phpmailer/Exception.php';
require_once __DIR__ . '/phpmailer/PHPMailer.php';
require_once __DIR__ . '/phpmailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

function mail_configured(): bool { return MAIL_USERNAME !== '' && MAIL_PASSWORD !== ''; }

/** The site's base address, e.g. http://localhost/django-girls-php (no trailing slash). */
function app_url(): string {
    if (APP_URL !== '') return rtrim(APP_URL, '/');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $host . $dir;
}

/** Send one email. Returns true when the SMTP server accepted it; otherwise sets $error. */
function send_mail(string $to, string $to_name, string $subject, string $html, string $text, ?string &$error = null): bool {
    $error = null;
    if (!mail_configured()) { $error = 'Email sending is not set up yet (includes/mail_settings.php).'; return false; }
    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = MAIL_HOST;
        $mail->Port = MAIL_PORT;
        $mail->SMTPAuth = MAIL_USERNAME !== '';
        $mail->Username = MAIL_USERNAME;
        $mail->Password = str_replace(' ', '', MAIL_PASSWORD);
        if (MAIL_SECURE === 'ssl') $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        elseif (MAIL_SECURE === 'tls') $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        else { $mail->SMTPSecure = ''; $mail->SMTPAutoTLS = false; }
        $mail->Timeout = 20;                         // seconds to connect
        $mail->getSMTPInstance()->Timelimit = 20;    // seconds to wait for each server reply (default 300)
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom(MAIL_USERNAME, MAIL_FROM_NAME);
        $mail->addAddress($to, $to_name);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->send();
        return true;
    } catch (MailException $ex) {
        $error = $mail->ErrorInfo ?: $ex->getMessage();
        error_log('Mail to ' . $to . ' failed: ' . $error);
        return false;
    }
}

/**
 * A simple branded email: greeting heading, paragraphs (already-safe HTML), an optional button.
 * @return array{0: string, 1: string} HTML and plain text
 */
function simple_email(string $heading, array $paragraphs, ?string $button = null, ?string $link = null, string $footer = ''): array {
    $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $body = '';
    foreach ($paragraphs as $p) $body .= '<p style="margin:0 0 16px;font-size:15px;line-height:1.6;color:#3f3f46">' . $p . '</p>';
    $btn = $button && $link ? '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:4px 0 18px"><tr><td style="border-radius:10px;background:#b03a5b"><a href="' . $h($link) . '" style="display:inline-block;padding:12px 24px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px">' . $h($button) . '</a></td></tr></table>' : '';
    $foot = $footer !== '' ? '<tr><td style="padding:16px 32px 26px;border-top:1px solid #f0efed"><p style="margin:0;font-size:12px;line-height:1.6;color:#a1a1aa">' . $h($footer) . '</p></td></tr>' : '';
    $html = '<!DOCTYPE html><html lang="en"><body style="margin:0;padding:0;background:#f6f6f4;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#18181b">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f6f4;padding:32px 12px"><tr><td align="center">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e7e5e4;border-radius:14px">'
        . '<tr><td style="padding:28px 32px 8px"><p style="margin:0;font-size:20px;font-weight:700">Django <span style="color:#b03a5b">Girls</span> <span style="font-size:13px;font-weight:400;color:#71717a">Sierra Leone</span></p></td></tr>'
        . '<tr><td style="padding:16px 32px 8px"><h1 style="margin:0 0 14px;font-size:21px;line-height:1.3">' . $h($heading) . '</h1>' . $body . $btn . '</td></tr>'
        . $foot . '</table></td></tr></table></body></html>';
    $text = $heading . "\n\n" . implode("\n\n", array_map(fn($p) => html_entity_decode(strip_tags($p), ENT_QUOTES, 'UTF-8'), $paragraphs))
        . ($link ? "\n\n" . $button . ': ' . $link : '') . ($footer !== '' ? "\n\n" . $footer : '') . "\n";
    return [$html, $text];
}
