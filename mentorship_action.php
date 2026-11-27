<?php
declare(strict_types=1);
// Mentorship requests and responses.
require_once __DIR__ . '/includes/config.php'; require_auth();
require_post();

$me = me(); $uid = (int)$me['id'];
$action = (string)($_POST['action'] ?? '');
$done = function (string $kind, string $message, string $to = 'mentorship.php'): never { flash($kind, $message); redirect($to); };

try {
    if ($action === 'request') {
        $mentor_id = (int)($_POST['mentor_id'] ?? 0);
        $message = trim(str_replace("\r\n", "\n", (string)($_POST['message'] ?? '')));
        $interest = (int)($_POST['interest_id'] ?? 0);
        if ($mentor_id === $uid) $done('error', 'You cannot mentor yourself.');
        if (mb_strlen($message) < 10 || mb_strlen($message) > 600) $done('error', 'Write a message of 10 to 600 characters so the mentor knows how to help.', 'mentorship.php?mentor=' . $mentor_id . '#request');
        $stmt = db()->prepare("SELECT id, name, mentor_capacity, (SELECT COUNT(*) FROM mentorships WHERE mentor_id = u.id AND status = 'active') AS active_count
            FROM users u WHERE id = :id AND is_mentor = 1 AND status = 'active'");
        $stmt->execute(['id' => $mentor_id]); $mentor = $stmt->fetch();
        if (!$mentor) $done('error', 'That member is not available as a mentor.');
        if ((int)$mentor['active_count'] >= (int)$mentor['mentor_capacity']) $done('error', $mentor['name'] . ' has no free mentee places right now.');
        $stmt = db()->prepare("SELECT COUNT(*) FROM mentorships WHERE mentor_id = :m AND mentee_id = :u AND status IN ('pending','active')");
        $stmt->execute(['m' => $mentor_id, 'u' => $uid]);
        if ((int)$stmt->fetchColumn()) $done('error', 'You already have a request or mentorship with ' . $mentor['name'] . '.');
        $stmt = db()->prepare("SELECT COUNT(*) FROM mentorships WHERE mentee_id = :u AND status = 'pending'");
        $stmt->execute(['u' => $uid]);
        if ((int)$stmt->fetchColumn() >= 3) $done('error', 'You can have up to 3 requests waiting at once. Withdraw one or wait for a reply.');
        db()->prepare('INSERT INTO mentorships (mentor_id, mentee_id, interest_id, message) VALUES (:m, :u, :i, :msg)')
            ->execute(['m' => $mentor_id, 'u' => $uid, 'i' => isset(all_interests()[$interest]) ? $interest : null, 'msg' => $message]);
        notify($mentor_id, 'users', $me['name'] . ' asked you to be their mentor.', 'mentorship.php');
        $done('success', 'Your request has been sent to ' . $mentor['name'] . '. You will get a notification when they reply.');
    }

    // The remaining actions work on an existing mentorship this member belongs to.
    $stmt = db()->prepare('SELECT m.*, a.name AS mentor_name, b.name AS mentee_name FROM mentorships m
        JOIN users a ON a.id = m.mentor_id JOIN users b ON b.id = m.mentee_id WHERE m.id = :id');
    $stmt->execute(['id' => (int)($_POST['mentorship_id'] ?? 0)]); $m = $stmt->fetch();
    if (!$m || ((int)$m['mentor_id'] !== $uid && (int)$m['mentee_id'] !== $uid)) $done('error', 'That mentorship could not be found.');
    $is_mentor = (int)$m['mentor_id'] === $uid;
    $set = fn(string $status) => db()->prepare('UPDATE mentorships SET status = :s, responded_at = CURRENT_TIMESTAMP WHERE id = :id')->execute(['s' => $status, 'id' => $m['id']]);

    switch ($action) {
        case 'accept':
            if (!$is_mentor || $m['status'] !== 'pending') $done('error', 'This request can no longer be accepted.');
            $stmt = db()->prepare("SELECT COUNT(*) FROM mentorships WHERE mentor_id = :u AND status = 'active'");
            $stmt->execute(['u' => $uid]);
            if ((int)$stmt->fetchColumn() >= (int)$me['mentor_capacity']) $done('error', 'All your mentee places are in use. Raise your limit in settings or end a mentorship first.');
            $set('active');
            notify((int)$m['mentee_id'], 'users', $m['mentor_name'] . ' accepted your mentorship request.', 'mentorship.php');
            $done('success', 'You are now mentoring ' . $m['mentee_name'] . '. Their email is shown below so you can get in touch.');
        case 'decline':
            if (!$is_mentor || $m['status'] !== 'pending') $done('error', 'This request can no longer be declined.');
            $set('declined');
            notify((int)$m['mentee_id'], 'users', $m['mentor_name'] . ' is not able to mentor you right now. Try another mentor.', 'mentorship.php#find');
            $done('success', 'Request declined.');
        case 'withdraw':
            if ($is_mentor || $m['status'] !== 'pending') $done('error', 'This request can no longer be withdrawn.');
            db()->prepare('DELETE FROM mentorships WHERE id = :id')->execute(['id' => $m['id']]);
            $done('success', 'Your request has been withdrawn.');
        case 'end':
            if ($m['status'] !== 'active') $done('error', 'This mentorship is not active.');
            $set('ended');
            notify($is_mentor ? (int)$m['mentee_id'] : (int)$m['mentor_id'], 'users', ($is_mentor ? $m['mentor_name'] : $m['mentee_name']) . ' ended your mentorship.', 'mentorship.php');
            $done('success', 'The mentorship has ended. Thank you for taking part.');
    }
    $done('error', 'Unknown action.');
} catch (PDOException $ex) { $done('error', 'Something went wrong. Please try again.'); }
