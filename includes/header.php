<?php
$title = $page_title ?? 'Django Girls Sierra Leone';
$here = basename($_SERVER['SCRIPT_NAME'] ?? '');
$nav = fn(string $page) => $here === $page ? ' class="is-current" aria-current="page"' : '';
$nav_any = fn(array $pages) => in_array($here, $pages, true) ? ' class="is-current" aria-current="page"' : '';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <meta name="description" content="Django Girls Sierra Leone community platform: learn, attend workshops, share resources and find a mentor.">
  <title><?= e($title) ?> | Django Girls Sierra Leone</title>
  <link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
  <meta name="color-scheme" content="light dark">
  <script>
    // Apply the light or dark theme before the page draws, so it never flashes the wrong colours.
    (function () {
      var d = document.documentElement, t = null;
      d.classList.add('js');
      try { t = localStorage.getItem('dgsl-theme'); } catch (e) {}
      if (t !== 'light' && t !== 'dark') t = window.matchMedia && matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
      d.setAttribute('data-theme', t);
    })();
  </script>
  <?php // Version assets by modification time so browsers never use a stale copy after an update. ?>
  <link rel="stylesheet" href="assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
  <link rel="stylesheet" href="assets/css/refresh.css?v=<?= filemtime(__DIR__ . '/../assets/css/refresh.css') ?>">
  <script src="assets/js/main.js?v=<?= filemtime(__DIR__ . '/../assets/js/main.js') ?>" defer></script>
</head>
<body>
  <a class="skip-link" href="#main">Skip to content</a>
  <header class="site-header">
    <div class="container nav-wrap">
      <a class="brand" href="index.php" aria-label="Django Girls Sierra Leone home"><?= wordmark() ?><span class="brand-tag">Sierra Leone</span></a>
      <button class="menu-toggle" type="button" aria-controls="site-nav" aria-expanded="false">Menu</button>
      <nav class="nav-links" id="site-nav" aria-label="Main navigation">
        <?php if (signed_in()): ?>
          <a href="dashboard.php"<?= $nav('dashboard.php') ?>>Dashboard</a>
          <a href="events.php"<?= $nav_any(['events.php', 'event.php']) ?>>Events</a>
          <a href="resources.php"<?= $nav_any(['resources.php', 'resource.php']) ?>>Resources</a>
          <a href="community.php"<?= $nav_any(['community.php', 'thread.php', 'members.php', 'profile.php']) ?>>Community</a>
          <a href="mentorship.php"<?= $nav('mentorship.php') ?>>Mentorship</a>
          <?php if (is_admin()): ?><a href="admin.php" class="nav-admin<?= str_starts_with($here, 'admin') ? ' is-current' : '' ?>"<?= str_starts_with($here, 'admin') ? ' aria-current="page"' : '' ?>><?= icon('shield', 15) ?>Admin</a><?php endif; ?>
          <?php $nav_unread = unread_notifications(); ?>
          <a class="nav-bell<?= $here === 'notifications.php' ? ' is-current' : '' ?>" href="notifications.php" aria-label="Notifications<?= $nav_unread ? ', ' . $nav_unread . ' unread' : '' ?>"><?= icon('bell', 19) ?><?php if ($nav_unread): ?><span class="bell-count"><?= $nav_unread > 9 ? '9+' : $nav_unread ?></span><?php endif; ?><span class="nav-bell-label">Notifications</span></a>
          <?php $nav_user = current_user_brief(); $nav_name = mb_convert_case($nav_user['name'], MB_CASE_TITLE); ?>
          <div class="user-menu" data-user-menu>
            <button class="user-trigger" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="user-dropdown">
              <?= avatar_html($nav_user['avatar'], $nav_user['name'], 'avatar avatar-sm') ?>
              <span class="user-trigger-text">
                <span class="user-trigger-name"><?= e(explode(' ', trim($nav_name))[0]) ?></span>
                <span class="user-trigger-email"><?= e($nav_user['email']) ?></span>
              </span>
              <span class="caret" aria-hidden="true"></span>
            </button>
            <div class="user-dropdown" id="user-dropdown">
              <div class="ud-head">
                <?= avatar_html($nav_user['avatar'], $nav_user['name'], 'avatar avatar-md') ?>
                <div class="ud-id"><strong><?= e($nav_name) ?></strong><span><?= e($nav_user['email']) ?></span></div>
              </div>
              <a class="ud-item" href="profile.php"><?= icon('user') ?>My profile</a>
              <a class="ud-item" href="events.php?view=mine"><?= icon('calendar') ?>My events</a>
              <a class="ud-item" href="resources.php?view=saved"><?= icon('bookmark') ?>Saved resources</a>
              <a class="ud-item" href="members.php"><?= icon('users') ?>Members directory</a>
              <a class="ud-item" href="settings.php"><?= icon('settings') ?>Settings</a>
              <?php if (is_admin()): ?><a class="ud-item" href="admin.php"><?= icon('shield') ?>Admin panel</a><?php endif; ?>
              <form method="post" action="logout.php" class="ud-signout"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><button type="submit" class="ud-item"><?= icon('exit') ?>Sign out</button></form>
            </div>
          </div>
        <?php else: ?>
          <a href="index.php"<?= $nav('index.php') ?>>Home</a>
          <a href="events.php"<?= $nav_any(['events.php', 'event.php']) ?>>Events</a>
          <a href="login.php"<?= $nav('login.php') ?>>Sign in</a>
          <a href="register.php" class="btn btn-primary btn-sm">Create account</a>
        <?php endif; ?>
      </nav>
      <button class="theme-toggle" type="button" data-theme-toggle aria-label="Switch to dark theme" title="Light / dark"><span class="t-moon"><?= icon('moon', 18) ?></span><span class="t-sun"><?= icon('sun', 18) ?></span></button>
    </div>
    <div class="scroll-progress" aria-hidden="true"><span></span></div>
  </header>
  <?php
  // "Starting soon" bar: the member's next registered event that starts within 2 hours or is on now.
  $soon = null;
  if (signed_in() && $here !== 'event.php') {
      try {
          $stmt = db()->prepare("SELECT e.id, e.title, e.starts_at, e.ends_at, r.status FROM event_registrations r JOIN events e ON e.id = r.event_id
              WHERE r.user_id = :u AND r.status IN ('registered','attended') AND e.status = 'published'
                AND e.starts_at <= NOW() + INTERVAL 2 HOUR AND e.ends_at >= NOW() ORDER BY e.starts_at LIMIT 1");
          $stmt->execute(['u' => $_SESSION['user_id']]); $soon = $stmt->fetch() ?: null;
      } catch (PDOException $ex) { $soon = null; }
  }
  if ($soon): $soon_live = strtotime($soon['starts_at']) <= time(); ?>
    <div class="soon-bar" role="status" data-soon="<?= (int)$soon['id'] ?>">
      <div class="container soon-inner">
        <span class="soon-icon"><?= icon('clock', 17) ?></span>
        <p><strong><?= e($soon['title']) ?></strong> <span class="soon-sep">&middot;</span> <?= countdown_html($soon['starts_at'], $soon['ends_at'], 'soon-time') ?></p>
        <a class="btn btn-sm soon-btn" href="event.php?id=<?= (int)$soon['id'] ?>"><?= $soon['status'] === 'registered' && $soon_live ? 'Check in' : 'Open event' ?></a>
        <button class="soon-close" type="button" aria-label="Hide this reminder" data-soon-close><?= icon('x', 16) ?></button>
      </div>
    </div>
  <?php endif; ?>
  <main id="main">
