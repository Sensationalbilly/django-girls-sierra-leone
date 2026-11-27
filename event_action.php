<?php
declare(strict_types=1);
// Register for, cancel, or check in to an event.
require_once __DIR__ . '/includes/config.php'; require_auth();
require_once __DIR__ . '/includes/events.php';
require_post();

$uid = (int)$_SESSION['user_id'];
$id = (int)($_POST['event_id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$back = safe_back('event.php?id=' . $id);
$done = function (string $kind, string $message) use ($back): never { flash($kind, $message); redirect($back); };

try {
    db()->beginTransaction();
    // Lock the event row so two people cannot take the last place at the same moment.
    $stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . ' FROM events e WHERE e.id = :id FOR UPDATE');
    $stmt->execute(['id' => $id]); $ev = $stmt->fetch();
    if (!$ev) { db()->rollBack(); $done('error', 'That event could not be found.'); }
    $stmt = db()->prepare('SELECT status FROM event_registrations WHERE event_id = :e AND user_id = :u');
    $stmt->execute(['e' => $id, 'u' => $uid]); $mine = $stmt->fetchColumn() ?: null;

    if ($action === 'register') {
        if ($ev['status'] !== 'published') { db()->rollBack(); $done('error', 'This event has been cancelled.'); }
        if (event_is_past($ev)) { db()->rollBack(); $done('error', 'This event has already taken place.'); }
        if (event_started($ev)) { db()->rollBack(); $done('error', 'Registration has closed because the event has started.'); }
        if (in_array($mine, ['registered', 'attended'], true)) { db()->rollBack(); $done('success', 'You are already registered.'); }
        if (event_is_full($ev)) { db()->rollBack(); $done('error', 'Sorry, this event is full.'); }
        db()->prepare("INSERT INTO event_registrations (event_id, user_id, status) VALUES (:e, :u, 'registered')
            ON DUPLICATE KEY UPDATE status = 'registered', registered_at = CURRENT_TIMESTAMP")->execute(['e' => $id, 'u' => $uid]);
        db()->commit();
        $done('success', 'You are registered for ' . $ev['title'] . '. See you on ' . date('l j F', strtotime($ev['starts_at'])) . '. We will email you the day before, an hour before, and when it starts.');
    }

    if ($action === 'cancel') {
        if ($mine !== 'registered') { db()->rollBack(); $done('error', 'You are not registered for this event.'); }
        if (event_started($ev)) { db()->rollBack(); $done('error', 'You cannot cancel after the event has started.'); }
        db()->prepare("UPDATE event_registrations SET status = 'cancelled' WHERE event_id = :e AND user_id = :u")->execute(['e' => $id, 'u' => $uid]);
        db()->commit();
        $done('success', 'Your registration has been cancelled. Your place is now free for someone else.');
    }

    if ($action === 'checkin') {
        $code = strtoupper(trim((string)($_POST['code'] ?? '')));
        if ($mine === 'attended') { db()->rollBack(); $done('success', 'You are already checked in.'); }
        if ($mine !== 'registered') { db()->rollBack(); $done('error', 'Register for the event before checking in.'); }
        if (!checkin_open($ev)) { db()->rollBack(); $done('error', 'Check-in opens one hour before the event starts.'); }
        if (!hash_equals($ev['checkin_code'], $code)) { db()->rollBack(); $done('error', 'That code is not correct. Check with the organisers.'); }
        db()->prepare("UPDATE event_registrations SET status = 'attended' WHERE event_id = :e AND user_id = :u")->execute(['e' => $id, 'u' => $uid]);
        db()->commit();
        $done('success', 'You are checked in. Enjoy the session!');
    }

    db()->rollBack();
    $done('error', 'Unknown action.');
} catch (PDOException $ex) {
    if (db()->inTransaction()) db()->rollBack();
    $done('error', 'Something went wrong. Please try again.');
}
