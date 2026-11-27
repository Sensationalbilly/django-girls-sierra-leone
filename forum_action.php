<?php
declare(strict_types=1);
// Forum actions: reply, delete, and moderation (pin, lock, solve).
require_once __DIR__ . '/includes/config.php'; require_auth();
require_post();

$uid = (int)$_SESSION['user_id'];
$id = (int)($_POST['thread_id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$back = 'thread.php?id=' . $id;
$done = function (string $kind, string $message, ?string $to = null) use (&$back): never { flash($kind, $message); redirect($to ?? $back); };

try {
    $stmt = db()->prepare('SELECT id, user_id, title, is_locked, is_pinned, is_solved FROM forum_threads WHERE id = :id');
    $stmt->execute(['id' => $id]); $t = $stmt->fetch();
    if (!$t) $done('error', 'That discussion could not be found.', 'community.php');
    $owner = (int)$t['user_id'] === $uid;
    $admin = is_admin();

    switch ($action) {
        case 'reply':
            if ($t['is_locked'] && !$admin) $done('error', 'This discussion is locked.');
            $body = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
            if (mb_strlen($body) < 2 || mb_strlen($body) > 5000) $done('error', 'Replies must be between 2 and 5,000 characters.');
            $stmt = db()->prepare('SELECT COUNT(*) FROM forum_posts WHERE user_id = :u AND created_at > NOW() - INTERVAL 1 MINUTE');
            $stmt->execute(['u' => $uid]);
            if ((int)$stmt->fetchColumn() >= 3) $done('error', 'You are replying very quickly. Please wait a moment.');
            db()->prepare('INSERT INTO forum_posts (thread_id, user_id, body) VALUES (:t, :u, :b)')->execute(['t' => $id, 'u' => $uid, 'b' => $body]);
            $post_id = (int)db()->lastInsertId();
            db()->prepare('UPDATE forum_threads SET last_post_at = CURRENT_TIMESTAMP WHERE id = :id')->execute(['id' => $id]);
            // Tell the person who started the thread and everyone who replied before.
            $stmt = db()->prepare('SELECT user_id FROM forum_threads WHERE id = :a AND user_id IS NOT NULL UNION SELECT user_id FROM forum_posts WHERE thread_id = :b AND user_id IS NOT NULL');
            $stmt->execute(['a' => $id, 'b' => $id]);
            $who = (string)(me()['name'] ?? 'Someone');
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $notify_id) {
                notify((int)$notify_id, 'chat', $who . ' replied to "' . $t['title'] . '"', 'thread.php?id=' . $id . '#post-' . $post_id);
            }
            $done('success', 'Your reply has been posted.', $back . '#post-' . $post_id);

        case 'delete_post':
            $stmt = db()->prepare('SELECT user_id FROM forum_posts WHERE id = :p AND thread_id = :t');
            $stmt->execute(['p' => (int)($_POST['post_id'] ?? 0), 't' => $id]); $author = $stmt->fetchColumn();
            if ($author === false) $done('error', 'That reply could not be found.');
            if (!$admin && (int)$author !== $uid) $done('error', 'You can only delete your own replies.');
            db()->prepare('DELETE FROM forum_posts WHERE id = :p')->execute(['p' => (int)$_POST['post_id']]);
            $done('success', 'The reply has been deleted.');

        case 'delete_thread':
            if (!$admin && !$owner) $done('error', 'You can only delete your own discussions.');
            db()->prepare('DELETE FROM forum_threads WHERE id = :id')->execute(['id' => $id]);
            $done('success', 'The discussion has been deleted.', 'community.php');

        case 'solve':
            if (!$admin && !$owner) $done('error', 'Only the person who asked can mark this as solved.');
            db()->prepare('UPDATE forum_threads SET is_solved = 1 - is_solved WHERE id = :id')->execute(['id' => $id]);
            $done('success', $t['is_solved'] ? 'Marked as not solved.' : 'Marked as solved. Thank you for closing the loop.');

        case 'pin':
        case 'lock':
            if (!$admin) $done('error', 'Only administrators can do that.');
            $col = $action === 'pin' ? 'is_pinned' : 'is_locked';
            db()->prepare("UPDATE forum_threads SET $col = 1 - $col WHERE id = :id")->execute(['id' => $id]);
            $now_on = !$t[$col];
            $done('success', $action === 'pin' ? ($now_on ? 'Discussion pinned to the top.' : 'Discussion unpinned.') : ($now_on ? 'Discussion locked.' : 'Discussion unlocked.'));
    }
    $done('error', 'Unknown action.');
} catch (PDOException $ex) { $done('error', 'Something went wrong. Please try again.'); }
