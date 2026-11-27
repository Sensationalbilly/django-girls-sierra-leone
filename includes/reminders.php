<?php
// Event reminders: "tomorrow" (up to 24 hours before), "starting soon" (about an hour before)
// and "starting now" (when the event begins).
//
// Free hosting has no scheduler (cron), so the site checks for due reminders while people use it:
// at most once a minute, during an ordinary page visit. Each reminder is recorded in event_reminders,
// so it is only ever created once. In-app notifications are created straight away; emails are sent
// a few at a time so no visitor waits long.

const REMINDER_EMAILS_PER_RUN = 3;

function run_due_reminders(): void {
    // Only one request per minute does the work: this UPDATE succeeds for exactly one of them.
    $claim = db()->prepare("UPDATE app_meta SET v = DATE_FORMAT(NOW(), '%Y-%m-%d %H:%i:%s')
        WHERE k = 'reminders_last_run' AND v < DATE_FORMAT(NOW() - INTERVAL 1 MINUTE, '%Y-%m-%d %H:%i:%s')");
    $claim->execute();
    if ($claim->rowCount() !== 1) return;

    create_due_reminders('day', 'e.starts_at > NOW() + INTERVAL 1 HOUR AND e.starts_at <= NOW() + INTERVAL 24 HOUR');
    create_due_reminders('hour', 'e.starts_at > NOW() AND e.starts_at <= NOW() + INTERVAL 65 MINUTE');
    create_due_reminders('start', 'e.starts_at <= NOW() AND e.starts_at > NOW() - INTERVAL 15 MINUTE');
    send_pending_reminder_emails(REMINDER_EMAILS_PER_RUN);
}

/** Create the in-app reminder for everyone registered for an event in the time window. */
function create_due_reminders(string $kind, string $window): void {
    // Skip people who registered in the last 10 minutes: they do not need reminding yet.
    $rows = db()->query("SELECT r.event_id, r.user_id, u.email_reminders, e.title, e.starts_at
        FROM event_registrations r
        JOIN events e ON e.id = r.event_id
        JOIN users u ON u.id = r.user_id
        WHERE r.status = 'registered' AND e.status = 'published' AND u.status = 'active' AND u.email_verified_at IS NOT NULL
          AND r.registered_at < NOW() - INTERVAL 10 MINUTE AND $window
          AND NOT EXISTS (SELECT 1 FROM event_reminders x WHERE x.event_id = r.event_id AND x.user_id = r.user_id AND x.kind = '$kind')
        LIMIT 200")->fetchAll();
    $insert = db()->prepare('INSERT IGNORE INTO event_reminders (event_id, user_id, kind, email_state) VALUES (:e, :u, :k, :s)');
    foreach ($rows as $r) {
        $insert->execute(['e' => $r['event_id'], 'u' => $r['user_id'], 'k' => $kind, 's' => $r['email_reminders'] ? 'pending' : 'skipped']);
        if ($insert->rowCount() !== 1) continue; // another request got there first
        $message = match ($kind) {
            'day' => 'Reminder: ' . $r['title'] . ' is ' . friendly_when($r['starts_at']) . '.',
            'hour' => 'Starting soon: ' . $r['title'] . ' begins at ' . date('H:i', strtotime($r['starts_at'])) . '. Remember to check in.',
            default => 'Starting now: ' . $r['title'] . ' has started. Open the event to check in.',
        };
        notify((int)$r['user_id'], 'clock', $message, 'event.php?id=' . (int)$r['event_id'], true);
    }
}

/** Email a few pending reminders. Stale ones (event started, registration cancelled) are skipped. */
function send_pending_reminder_emails(int $limit): void {
    $pending = db()->query("SELECT er.event_id, er.user_id, er.kind, e.title, e.starts_at, e.ends_at, e.venue, e.is_online, e.status AS event_status,
            u.name, u.email, r.status AS reg_status
        FROM event_reminders er
        JOIN events e ON e.id = er.event_id
        JOIN users u ON u.id = er.user_id
        LEFT JOIN event_registrations r ON r.event_id = er.event_id AND r.user_id = er.user_id
        WHERE er.email_state = 'pending' ORDER BY FIELD(er.kind, 'start', 'hour', 'day'), er.created_at LIMIT " . (int)$limit)->fetchAll();
    if (!$pending) return;
    require_once __DIR__ . '/mail.php';

    $claim = db()->prepare("UPDATE event_reminders SET email_state = 'sending' WHERE event_id = :e AND user_id = :u AND kind = :k AND email_state = 'pending'");
    $finish = db()->prepare('UPDATE event_reminders SET email_state = :s WHERE event_id = :e AND user_id = :u AND kind = :k');
    foreach ($pending as $p) {
        $key = ['e' => $p['event_id'], 'u' => $p['user_id'], 'k' => $p['kind']];
        $claim->execute($key);
        if ($claim->rowCount() !== 1) continue;
        // Too late to be useful: "start" emails up to 15 minutes after the start, the others only before it.
        $deadline = strtotime($p['starts_at']) + ($p['kind'] === 'start' ? 15 * 60 : 0);
        $stale = !mail_configured() || $p['event_status'] !== 'published' || $p['reg_status'] !== 'registered' || time() > $deadline;
        if ($stale) { $finish->execute($key + ['s' => 'skipped']); continue; }
        [$subject, $html, $text] = reminder_email($p);
        $sent = send_mail($p['email'], $p['name'], $subject, $html, $text);
        $finish->execute($key + ['s' => $sent ? 'sent' : 'failed']);
    }
}

/** Subject, HTML and plain text for a reminder email. */
function reminder_email(array $p): array {
    $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $first = first_name($p['name']);
    $link = app_url() . '/event.php?id=' . (int)$p['event_id'];
    $when = friendly_when($p['starts_at']);
    $time = date('l j F, H:i', strtotime($p['starts_at'])) . ' to ' . date('H:i', strtotime($p['ends_at']));
    $where = ($p['is_online'] && stripos($p['venue'], 'online') === false ? 'Online: ' : '') . $p['venue'];
    if ($p['kind'] === 'day') {
        $subject = 'Reminder: ' . $p['title'] . ' is ' . $when;
        $lead = 'This is a friendly reminder that you registered for <strong>' . $h($p['title']) . '</strong>, which is ' . $h($when) . '.';
        $tip = 'Charge your laptop and make sure Python is installed before you come. Cannot make it any more? Cancel your place on the event page so someone else can have it.';
    } elseif ($p['kind'] === 'start') {
        $subject = 'Starting now: ' . $p['title'];
        $lead = '<strong>' . $h($p['title']) . '</strong> is starting now. Join the session and check in so your attendance counts.';
        $tip = 'Open the event page and enter the check-in code the organisers share at the start of the session.';
    } else {
        $subject = 'Starting soon: ' . $p['title'] . ' at ' . date('H:i', strtotime($p['starts_at']));
        $lead = '<strong>' . $h($p['title']) . '</strong> starts at ' . $h(date('H:i', strtotime($p['starts_at']))) . ', about an hour from now.';
        $tip = 'When the session begins, open the event page and enter the check-in code the organisers share, so your attendance counts.';
    }
    $html = <<<HTML
<!DOCTYPE html>
<html lang="en"><body style="margin:0;padding:0;background:#f6f6f4;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#18181b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f6f6f4;padding:32px 12px"><tr><td align="center">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border:1px solid #e7e5e4;border-radius:14px">
    <tr><td style="padding:28px 32px 8px"><p style="margin:0;font-size:20px;font-weight:700">Django <span style="color:#b03a5b">Girls</span> <span style="font-size:13px;font-weight:400;color:#71717a">Sierra Leone</span></p></td></tr>
    <tr><td style="padding:16px 32px 8px">
      <h1 style="margin:0 0 12px;font-size:21px;line-height:1.3">Hi {$h($first)}, {$h($p['kind'] === 'start' ? "it's time!" : 'see you soon!')}</h1>
      <p style="margin:0 0 18px;font-size:15px;line-height:1.6;color:#3f3f46">{$lead}</p>
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;background:#fbf0f3;border:1px solid #f3d6de;border-radius:10px">
        <tr><td style="padding:14px 16px;font-size:14px;line-height:1.7;color:#3f3f46"><strong style="color:#18181b">When:</strong> {$h($time)}<br><strong style="color:#18181b">Where:</strong> {$h($where)}</td></tr>
      </table>
      <table role="presentation" cellpadding="0" cellspacing="0"><tr><td style="border-radius:10px;background:#b03a5b">
        <a href="{$h($link)}" style="display:inline-block;padding:12px 24px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:10px">{$h($p['kind'] === 'start' ? 'Open the event and check in' : 'Open the event')}</a>
      </td></tr></table>
      <p style="margin:18px 0 20px;font-size:13px;line-height:1.6;color:#71717a">{$h($tip)}</p>
    </td></tr>
    <tr><td style="padding:16px 32px 26px;border-top:1px solid #f0efed"><p style="margin:0;font-size:12px;line-height:1.6;color:#a1a1aa">You get this because you registered for this event. To stop reminder emails, untick "Email me event reminders" in Settings.</p></td></tr>
  </table>
</td></tr></table>
</body></html>
HTML;
    $text = "Hi {$first},\n\n" . strip_tags($lead) . "\n\nWhen: {$time}\nWhere: {$where}\n\nOpen the event: {$link}\n\n{$tip}\n\nTo stop reminder emails, untick \"Email me event reminders\" in Settings.\n";
    return [$subject, $html, $text];
}
