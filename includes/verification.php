<?php
// Email confirmation: new accounts must click a link in their inbox before they can sign in.
require_once __DIR__ . '/mail.php';

const VERIFY_LINK_HOURS = 24;     // how long a link works
const VERIFY_RESEND_SECONDS = 60; // minimum wait between emails to the same person

/**
 * Create a fresh one-time link for a member and email it.
 * Only a SHA-256 hash of the token is stored, so a leaked database cannot be used to confirm accounts.
 * @return array{sent: bool, link: string, error: ?string}
 */
function send_verification_email(int $uid): array {
    $stmt = db()->prepare('SELECT name, email FROM users WHERE id = :id');
    $stmt->execute(['id' => $uid]); $user = $stmt->fetch();
    if (!$user) return ['sent' => false, 'link' => '', 'error' => 'Account not found.'];

    $token = bin2hex(random_bytes(32));
    db()->prepare('UPDATE users SET verify_token = :t, verify_sent_at = CURRENT_TIMESTAMP WHERE id = :id')
        ->execute(['t' => hash('sha256', $token), 'id' => $uid]);
    $link = app_url() . '/verify.php?token=' . $token;

    [$html, $text] = verification_email_body(first_name($user['name']), $link);
    $sent = send_mail($user['email'], $user['name'], 'Confirm your email for Django Girls Sierra Leone', $html, $text, $error);
    return ['sent' => $sent, 'link' => $link, 'error' => $error];
}

/** Seconds until another email may be sent (0 = now). */
function verification_wait(int $uid): int {
    $stmt = db()->prepare('SELECT TIMESTAMPDIFF(SECOND, verify_sent_at, NOW()) FROM users WHERE id = :id');
    $stmt->execute(['id' => $uid]); $ago = $stmt->fetchColumn();
    return $ago === null || $ago === false ? 0 : max(0, VERIFY_RESEND_SECONDS - (int)$ago);
}

/** HTML and plain-text versions of the email. Inline styles because email apps ignore stylesheets. */
function verification_email_body(string $first, string $link): array {
    $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $hours = VERIFY_LINK_HOURS;
    $html = <<<HTML
<!DOCTYPE html>
<html lang="en"><body style="margin:0;padding:0;background:#f6f6f4;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#18181b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f6f4;padding:32px 12px"><tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e7e5e4;border-radius:14px">
    <tr><td style="padding:28px 32px 8px">
      <p style="margin:0;font-size:20px;font-weight:700;letter-spacing:-.01em">Django <span style="color:#b03a5b">Girls</span> <span style="font-size:13px;font-weight:400;color:#71717a">Sierra Leone</span></p>
    </td></tr>
    <tr><td style="padding:16px 32px 8px">
      <h1 style="margin:0 0 12px;font-size:22px;line-height:1.3">Welcome, {$h($first)}! Please confirm your email</h1>
      <p style="margin:0 0 20px;font-size:15px;line-height:1.6;color:#3f3f46">Thanks for joining our community of women learning to code in Sierra Leone. Click the button below to confirm this is your email address and open your dashboard.</p>
      <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="border-radius:10px;background:#b03a5b">
        <a href="{$h($link)}" style="display:inline-block;padding:13px 26px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px">Confirm my email</a>
      </td></tr></table>
      <p style="margin:22px 0 6px;font-size:13px;line-height:1.6;color:#71717a">The button works for {$hours} hours. If it does not open, copy this link into your browser:</p>
      <p style="margin:0 0 20px;font-size:13px;line-height:1.5;word-break:break-all"><a href="{$h($link)}" style="color:#b03a5b">{$h($link)}</a></p>
    </td></tr>
    <tr><td style="padding:16px 32px 26px;border-top:1px solid #f0efed">
      <p style="margin:0;font-size:12px;line-height:1.6;color:#a1a1aa">You received this because someone signed up with this address. If it was not you, ignore this email and no account will be activated.</p>
    </td></tr>
  </table>
</td></tr></table>
</body></html>
HTML;
    $text = "Welcome, {$first}!\n\nPlease confirm your email for Django Girls Sierra Leone by opening this link (it works for {$hours} hours):\n\n{$link}\n\nIf you did not sign up, ignore this email and no account will be activated.\n";
    return [$html, $text];
}
