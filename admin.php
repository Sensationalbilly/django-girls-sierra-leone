<?php
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/events.php';

try {
    $q = fn(string $sql) => db()->query($sql)->fetchColumn();
    $k = [
        'members' => (int)$q("SELECT COUNT(*) FROM users WHERE status = 'active'"),
        'new30' => (int)$q('SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 30 DAY'),
        'newprev' => (int)$q('SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 60 DAY AND created_at < NOW() - INTERVAL 30 DAY'),
        'active30' => (int)$q('SELECT COUNT(DISTINCT user_id) FROM login_events WHERE created_at >= NOW() - INTERVAL 30 DAY'),
        'upcoming' => (int)$q("SELECT COUNT(*) FROM events WHERE status = 'published' AND starts_at > NOW()"),
        'regs_upcoming' => (int)$q("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id = r.event_id WHERE e.status = 'published' AND e.starts_at > NOW() AND r.status = 'registered'"),
        'attended' => (int)$q("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id = r.event_id WHERE e.ends_at < NOW() AND r.status = 'attended'"),
        'past_regs' => (int)$q("SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id = r.event_id WHERE e.ends_at < NOW() AND e.status = 'published' AND r.status IN ('attended','absent','registered')"),
        'posts30' => (int)$q('SELECT (SELECT COUNT(*) FROM forum_threads WHERE created_at >= NOW() - INTERVAL 30 DAY) + (SELECT COUNT(*) FROM forum_posts WHERE created_at >= NOW() - INTERVAL 30 DAY)'),
        'unanswered' => (int)$q('SELECT COUNT(*) FROM forum_threads t WHERE NOT EXISTS (SELECT 1 FROM forum_posts p WHERE p.thread_id = t.id)'),
        'res_done30' => (int)$q('SELECT COUNT(*) FROM user_resources WHERE completed_at >= NOW() - INTERVAL 30 DAY'),
        'chapters30' => (int)$q('SELECT COUNT(*) FROM chapter_progress WHERE completed_at >= NOW() - INTERVAL 30 DAY'),
        'mentorships' => (int)$q("SELECT COUNT(*) FROM mentorships WHERE status = 'active'"),
        'pending' => (int)$q("SELECT COUNT(*) FROM mentorships WHERE status = 'pending'"),
        'mentors' => (int)$q("SELECT COUNT(*) FROM users WHERE is_mentor = 1 AND status = 'active'"),
        'suspended' => (int)$q("SELECT COUNT(*) FROM users WHERE status = 'suspended'"),
    ];
    $attendance_rate = $k['past_regs'] ? (int)round($k['attended'] / $k['past_regs'] * 100) : null;

    $signups = weekly_series(db()->query('SELECT created_at FROM users')->fetchAll(PDO::FETCH_COLUMN));
    foreach ($signups as &$p) $p['tip'] = plural($p['value'], 'new member') . ', week of ' . $p['label']; unset($p);

    // Active members per week: distinct members with any sign-in that week.
    $rows = db()->query("SELECT DATE_FORMAT(created_at, '%x-%v') wk, COUNT(DISTINCT user_id) n FROM login_events WHERE created_at >= NOW() - INTERVAL 13 WEEK GROUP BY wk")->fetchAll(PDO::FETCH_KEY_PAIR);
    $active = [];
    for ($i = 11; $i >= 0; $i--) {
        $mon = strtotime("-$i weeks", strtotime('monday this week'));
        $n = (int)($rows[date('o-W', $mon)] ?? 0);
        $active[] = ['label' => date('j M', $mon), 'value' => $n, 'tip' => plural($n, 'active member') . ', week of ' . date('j M', $mon)];
    }

    $interests = db()->query('SELECT i.name label, COUNT(ui.user_id) value FROM interests i LEFT JOIN user_interests ui ON ui.interest_id = i.id GROUP BY i.id ORDER BY value DESC, i.name LIMIT 6')->fetchAll();
    foreach ($interests as &$r) { $r['value'] = (int)$r['value']; $r['suffix'] = ''; } unset($r);

    $upcoming = db()->query('SELECT ' . EVENT_COLUMNS . " FROM events e WHERE e.status = 'published' AND e.ends_at >= NOW() ORDER BY e.starts_at LIMIT 5")->fetchAll();
    $newest = db()->query("SELECT id,name,email,avatar,created_at FROM users ORDER BY created_at DESC LIMIT 5")->fetchAll();
    $recent_threads = db()->query('SELECT t.id,t.title,t.created_at,u.name FROM forum_threads t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.created_at DESC LIMIT 5')->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$delta = $k['new30'] - $k['newprev'];
admin_start('Overview', 'How the community is doing: membership, engagement, events and support.',
    '<a class="btn btn-secondary" href="admin_reports.php">' . icon('file', 15) . 'Reports</a><a class="btn btn-primary" href="admin_events.php?action=new">' . icon('plus', 15) . 'New event</a>');
?>
<div class="kpi-grid">
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('users') ?></span>Members</div><div class="st-value"><?= $k['members'] ?></div><p class="st-meta"><span class="delta<?= $delta < 0 ? ' is-down' : '' ?>"><?= $delta >= 0 ? '+' : '' ?><?= $k['new30'] ?> joined</span> in the last 30 days</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('flame') ?></span>Active members</div><div class="st-value"><?= $k['active30'] ?><small>/ <?= $k['members'] ?></small></div><div class="st-bar"><span style="width: <?= $k['members'] ? (int)round($k['active30'] / $k['members'] * 100) : 0 ?>%"></span></div><p class="st-meta">Signed in during the last 30 days</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('calendar') ?></span>Event attendance</div><div class="st-value"><?= $attendance_rate === null ? '&ndash;' : $attendance_rate . '<small>%</small>' ?></div><div class="st-bar<?= ($attendance_rate ?? 0) >= 75 ? ' is-complete' : '' ?>"><span style="width: <?= (int)$attendance_rate ?>%"></span></div><p class="st-meta"><?= $k['attended'] ?> of <?= $k['past_regs'] ?> registrations checked in</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('chat') ?></span>Forum activity</div><div class="st-value"><?= $k['posts30'] ?></div><p class="st-meta">Posts in 30 days &middot; <a class="link" href="community.php?view=unanswered"><?= $k['unanswered'] ?> unanswered</a></p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('book') ?></span>Chapters completed</div><div class="st-value"><?= $k['chapters30'] ?></div><p class="st-meta">Tutorial chapters ticked off in 30 days</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('bookmark') ?></span>Resources finished</div><div class="st-value"><?= $k['res_done30'] ?></div><p class="st-meta">Library items completed in 30 days</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('star') ?></span>Mentorships</div><div class="st-value"><?= $k['mentorships'] ?></div><p class="st-meta"><?= $k['mentors'] ?> mentors &middot; <?= plural($k['pending'], 'request') ?> waiting<?php try { $apps_waiting = (int)db()->query("SELECT COUNT(*) FROM mentor_applications WHERE status = 'pending'")->fetchColumn(); } catch (PDOException $ex) { $apps_waiting = 0; } if ($apps_waiting): ?> &middot; <a class="link" href="admin_mentors.php"><?= plural($apps_waiting, 'application') ?> to review</a><?php endif; ?></p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('clock') ?></span>Upcoming events</div><div class="st-value"><?= $k['upcoming'] ?></div><p class="st-meta"><?= plural($k['regs_upcoming'], 'registration') ?> so far</p></div>
</div>

<div class="card-grid two" style="margin-bottom: 20px">
  <section class="card chart-card">
    <div class="card-head"><div><h2>New members per week</h2><p class="muted">Last 12 weeks</p></div><span class="muted small"><?= array_sum(array_column($signups, 'value')) ?> total</span></div>
    <?= column_chart($signups, 'New members per week for the last 12 weeks') ?>
  </section>
  <section class="card chart-card">
    <div class="card-head"><div><h2>Active members per week</h2><p class="muted">Members who signed in at least once</p></div></div>
    <?= column_chart($active, 'Active members per week for the last 12 weeks') ?>
  </section>
</div>

<div class="split" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr)">
  <section class="card">
    <div class="card-head"><h2>Upcoming events</h2><a class="card-link" href="admin_events.php">Manage</a></div>
    <?php if ($upcoming): ?>
      <ul class="mini-list">
        <?php foreach ($upcoming as $ev): $pct = (int)round($ev['taken'] / max(1, $ev['capacity']) * 100); ?>
          <li><?= date_block($ev['starts_at']) ?><div class="mini-body"><a href="admin_events.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a><span><?= (int)$ev['taken'] ?> / <?= (int)$ev['capacity'] ?> registered &middot; code <span class="code-badge"><?= e($ev['checkin_code']) ?></span></span></div><span class="mini-bar" style="width:70px" data-tip="<?= $pct ?>% full"><span style="width: <?= $pct ?>%"></span></span></li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted" style="margin:0">No upcoming events. <a class="link" href="admin_events.php?action=new">Create one</a>.</p><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><div><h2>Most followed interests</h2><p class="muted">Members per topic</p></div></div>
    <?= bar_list($interests, 'Members per interest') ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Newest members</h2><a class="card-link" href="admin_users.php">All members</a></div>
    <ul class="mini-list">
      <?php foreach ($newest as $u): ?><li><?= avatar_html($u['avatar'], $u['name'], 'avatar avatar-sm') ?><div class="mini-body"><a href="profile.php?id=<?= (int)$u['id'] ?>"><?= e($u['name']) ?></a><span><?= e($u['email']) ?> &middot; <?= e(time_ago($u['created_at'])) ?></span></div></li><?php endforeach; ?>
    </ul>
  </section>
  <section class="card">
    <div class="card-head"><h2>Latest discussions</h2><a class="card-link" href="admin_forum.php">Moderate</a></div>
    <ul class="mini-list">
      <?php foreach ($recent_threads as $t): ?><li><span class="feed-icon"><?= icon('chat', 15) ?></span><div class="mini-body"><a href="thread.php?id=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a><span><?= e($t['name'] ?? 'Former member') ?> &middot; <?= e(time_ago($t['created_at'])) ?></span></div></li><?php endforeach; ?>
    </ul>
  </section>
</div>
<?php if ($k['suspended']): ?><p class="muted small" style="margin-top:16px"><?= plural($k['suspended'], 'account is', 'accounts are') ?> suspended. <a class="link" href="admin_users.php?status=suspended">Review</a></p><?php endif; ?>
<?php admin_end(); ?>
