<?php
declare(strict_types=1);
// Set the weekly chapter goal shown on the dashboard.
require_once __DIR__ . '/includes/config.php'; require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_ok()) { http_response_code(403); exit('Invalid request.'); }

$goal = (int)($_POST['weekly_goal'] ?? 0);
if ($goal < 1 || $goal > 20) {
    if (wants_json()) json_out(['ok' => false, 'message' => 'Choose a goal between 1 and 20 chapters.'], 422);
    redirect('dashboard.php');
}
try {
    db()->prepare('UPDATE users SET weekly_goal = :g WHERE id = :id')->execute(['g' => $goal, 'id' => $_SESSION['user_id']]);
} catch (PDOException $ex) {
    if (wants_json()) json_out(['ok' => false, 'message' => 'Your goal could not be saved.'], 503);
    flash('error', 'Your goal could not be saved.'); redirect('dashboard.php');
}
$message = 'Weekly goal set to ' . $goal . ' chapter' . ($goal === 1 ? '' : 's') . '.';
if (wants_json()) json_out(['ok' => true, 'message' => $message]);
flash('success', $message);
redirect('dashboard.php');
