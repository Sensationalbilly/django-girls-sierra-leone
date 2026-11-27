<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$uid = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    try {
        if (($_POST['action'] ?? '') === 'open') {
            // Mark one as read, then follow its link (links are stored by the app, never by users).
            $stmt = db()->prepare('SELECT link FROM notifications WHERE id = :id AND user_id = :u');
            $stmt->execute(['id' => (int)($_POST['id'] ?? 0), 'u' => $uid]); $link = $stmt->fetchColumn();
            db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = :id AND user_id = :u')->execute(['id' => (int)($_POST['id'] ?? 0), 'u' => $uid]);
            redirect($link && preg_match('/^[a-z_]+\.php/', $link) ? $link : 'notifications.php');
        }
        db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :u')->execute(['u' => $uid]);
        flash('success', 'All notifications marked as read.');
    } catch (PDOException $ex) { flash('error', 'Something went wrong.'); }
    redirect('notifications.php');
}

try {
    $stmt = db()->prepare('SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT 50');
    $stmt->execute(['u' => $uid]); $items = $stmt->fetchAll();
} catch (PDOException $ex) { db_fail(); }
$unread = count(array_filter($items, fn($n) => !$n['is_read']));
$page_title = 'Notifications';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container narrow">
    <?php display_flash(); ?>
    <div class="page-head row">
      <div><h1>Notifications</h1><p><?= $unread ? plural($unread, 'unread notification') : 'You are all caught up.' ?></p></div>
      <?php if ($unread): ?><form method="post" action="notifications.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button class="btn btn-secondary btn-sm" type="submit"><?= icon('check', 15) ?>Mark all as read</button></form><?php endif; ?>
    </div>
    <div class="card">
      <?php if ($items): ?>
        <ul class="notif-list">
          <?php foreach ($items as $n): ?>
            <li class="notif<?= $n['is_read'] ? '' : ' is-unread' ?>">
              <span class="notif-icon"><?= icon($n['icon'], 17) ?></span>
              <div class="notif-body">
                <form method="post" action="notifications.php" class="inline-form"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="open"><input type="hidden" name="id" value="<?= (int)$n['id'] ?>">
                  <button type="submit" class="link-btn"><?= e($n['message']) ?></button></form>
                <time datetime="<?= e(date('c', strtotime($n['created_at']))) ?>"><?= e(time_ago($n['created_at'])) ?></time>
              </div>
              <?php if (!$n['is_read']): ?><span class="unread-dot" aria-label="Unread"></span><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?>
        <div class="empty" style="border:0"><?= icon('bell', 28) ?><h3>No notifications yet</h3><p>Replies to your discussions and mentorship updates will appear here.</p></div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
