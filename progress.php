<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php'; require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) {
    if (wants_json()) json_out(['ok' => false, 'message' => 'Your session expired. Refresh the page.'], 403);
    http_response_code(403); exit('Invalid request.');
}

$chapter = (string)($_POST['chapter'] ?? '');
$action = (string)($_POST['action'] ?? '');
if (!isset(chapters()[$chapter]) || !in_array($action, ['complete', 'undo'], true)) {
    if (wants_json()) json_out(['ok' => false, 'message' => 'Unknown chapter.'], 400);
    http_response_code(400); exit('Unknown chapter.');
}

try {
    $sql = $action === 'complete'
        ? 'INSERT IGNORE INTO chapter_progress (user_id,chapter) VALUES (:id,:chapter)'
        : 'DELETE FROM chapter_progress WHERE user_id = :id AND chapter = :chapter';
    db()->prepare($sql)->execute(['id' => $_SESSION['user_id'], 'chapter' => $chapter]);
} catch (PDOException $ex) {
    if (wants_json()) json_out(['ok' => false, 'message' => 'Your progress could not be saved. Please try again.'], 503);
    flash('error', 'Your progress could not be saved. Please try again.');
}
if (wants_json()) {
    $title = chapters()[$chapter]['title'];
    json_out(['ok' => true, 'done' => $action === 'complete', 'message' => $action === 'complete' ? "Completed: $title" : "Marked as not done: $title"]);
}
redirect('dashboard.php#ch-' . $chapter);
