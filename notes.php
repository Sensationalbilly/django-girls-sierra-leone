<?php
declare(strict_types=1);
// Autosave endpoint for the dashboard notes pad.
require_once __DIR__ . '/includes/config.php'; require_auth();
const NOTES_MAX = 5000;
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) json_out(['ok' => false, 'message' => 'Your session expired. Refresh the page.'], 403);

$body = str_replace("\r\n", "\n", (string)($_POST['body'] ?? ''));
if (mb_strlen($body) > NOTES_MAX) json_out(['ok' => false, 'message' => 'Notes can be up to ' . NOTES_MAX . ' characters.'], 422);

try {
    db()->prepare('INSERT INTO user_notes (user_id, body) VALUES (:u, :b) ON DUPLICATE KEY UPDATE body = VALUES(body)')
        ->execute(['u' => $_SESSION['user_id'], 'b' => $body]);
} catch (PDOException $ex) {
    json_out(['ok' => false, 'message' => 'Your notes could not be saved. Check your connection.'], 503);
}
if (!wants_json()) redirect('dashboard.php#notes');
json_out(['ok' => true, 'saved_at' => date('H:i')]);
