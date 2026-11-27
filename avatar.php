<?php
declare(strict_types=1);
// Upload, replace or remove the signed-in person's profile photo.
// Answers JSON for the dashboard/settings uploader, or redirects for plain form posts.
require_once __DIR__ . '/includes/config.php'; require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed.'); }

$back = ($_POST['redirect'] ?? '') === 'dashboard.php' ? 'dashboard.php' : 'settings.php#profile';
$fail = function (string $message) use ($back): never {
    if (wants_json()) json_out(['ok' => false, 'message' => $message], 422);
    flash('error', $message); redirect($back);
};

// A file bigger than post_max_size arrives with an empty $_POST.
if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) $fail('Your photo must be 2 MB or smaller.');
if (!csrf_ok()) $fail('Your session expired. Please refresh the page and try again.');

$uid = $_SESSION['user_id'];
try {
    $stmt = db()->prepare('SELECT name, avatar FROM users WHERE id = :id');
    $stmt->execute(['id' => $uid]);
    $user = $stmt->fetch();
} catch (PDOException $ex) { $fail('Your photo could not be saved. Please try again.'); }
if (!$user) $fail('Your account could not be found.');

if (($_POST['action'] ?? 'upload') === 'remove') {
    $new = null;
    $message = 'Your profile photo has been removed.';
} else {
    $new = store_avatar($_FILES['avatar'] ?? [], $error);
    if ($error) $fail($error);
    if ($new === null) $fail('Choose a photo to upload.');
    $message = 'Your profile photo has been updated.';
}

try {
    db()->prepare('UPDATE users SET avatar = :a WHERE id = :id')->execute(['a' => $new, 'id' => $uid]);
} catch (PDOException $ex) {
    delete_avatar($new);
    $fail('Your photo could not be saved. Please try again.');
}
delete_avatar($user['avatar']);
$_SESSION['user_avatar'] = $new;

if (wants_json()) json_out(['ok' => true, 'message' => $message, 'url' => avatar_url($new), 'initials' => initials($user['name'])]);
flash('success', $message);
redirect($back);
