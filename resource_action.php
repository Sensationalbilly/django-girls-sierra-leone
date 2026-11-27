<?php
declare(strict_types=1);
// Save / unsave a resource, or mark it complete / not complete. Answers JSON for the in-page toggles.
require_once __DIR__ . '/includes/config.php'; require_auth();
require_post();

$uid = (int)$_SESSION['user_id'];
$id = (int)($_POST['resource_id'] ?? 0);
$action = (string)($_POST['action'] ?? '');
$back = safe_back('resources.php');
$reply = function (bool $ok, string $message, ?bool $on = null) use ($back): never {
    if (wants_json()) json_out(['ok' => $ok, 'message' => $message, 'on' => $on], $ok ? 200 : 422);
    flash($ok ? 'success' : 'error', $message); redirect($back);
};

try {
    $stmt = db()->prepare('SELECT title FROM resources WHERE id = :id AND is_published = 1');
    $stmt->execute(['id' => $id]); $title = $stmt->fetchColumn();
    if ($title === false) $reply(false, 'That resource could not be found.');
    $stmt = db()->prepare('SELECT saved, completed_at FROM user_resources WHERE user_id = :u AND resource_id = :r');
    $stmt->execute(['u' => $uid, 'r' => $id]); $row = $stmt->fetch() ?: ['saved' => 0, 'completed_at' => null];

    if ($action === 'save') {
        $on = !$row['saved'];
        db()->prepare('INSERT INTO user_resources (user_id, resource_id, saved) VALUES (:u, :r, :s) ON DUPLICATE KEY UPDATE saved = VALUES(saved)')
            ->execute(['u' => $uid, 'r' => $id, 's' => $on ? 1 : 0]);
        $reply(true, $on ? 'Saved to your library.' : 'Removed from saved.', $on);
    }
    if ($action === 'complete') {
        $on = $row['completed_at'] === null;
        db()->prepare('INSERT INTO user_resources (user_id, resource_id, completed_at) VALUES (:u, :r, ' . ($on ? 'CURRENT_TIMESTAMP' : 'NULL') . ')
            ON DUPLICATE KEY UPDATE completed_at = VALUES(completed_at)')->execute(['u' => $uid, 'r' => $id]);
        $reply(true, $on ? 'Completed: ' . $title : 'Marked as not complete.', $on);
    }
    $reply(false, 'Unknown action.');
} catch (PDOException $ex) { $reply(false, 'Something went wrong. Please try again.'); }
