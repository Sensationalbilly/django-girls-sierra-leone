<?php
require_once __DIR__ . '/includes/admin.php';

const PERIODS = ['30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months', 'all' => 'All time'];
$period = (string)($_GET['period'] ?? '30');
if (!isset(PERIODS[$period])) $period = '30';
$since = $period === 'all' ? '1970-01-01 00:00:00' : date('Y-m-d H:i:s', strtotime("-$period days"));
$export = (string)($_GET['export'] ?? '');

try {
    // Per-member engagement in the period. Score weights: event 5, post 3, chapter 2, resource 2, sign-in 1.
    $stmt = db()->prepare("SELECT u.id, u.name, u.email, u.role, u.status, u.skill_level, u.is_mentor, u.created_at,
            (SELECT COUNT(*) FROM login_events l WHERE l.user_id = u.id AND l.created_at >= :s1) AS signins,
            (SELECT COUNT(*) FROM chapter_progress c WHERE c.user_id = u.id AND c.completed_at >= :s2) AS chapters,
            (SELECT COUNT(*) FROM event_registrations r JOIN events e ON e.id = r.event_id WHERE r.user_id = u.id AND r.status = 'attended' AND e.starts_at >= :s3) AS events,
            (SELECT COUNT(*) FROM user_resources x WHERE x.user_id = u.id AND x.completed_at >= :s4) AS resources,
            (SELECT COUNT(*) FROM forum_threads t WHERE t.user_id = u.id AND t.created_at >= :s5) + (SELECT COUNT(*) FROM forum_posts p WHERE p.user_id = u.id AND p.created_at >= :s6) AS posts,
            (SELECT COUNT(*) FROM chapter_progress c WHERE c.user_id = u.id) AS chapters_total
        FROM users u ORDER BY u.name");
    $stmt->execute(['s1' => $since, 's2' => $since, 's3' => $since, 's4' => $since, 's5' => $since, 's6' => $since]);
    $members = $stmt->fetchAll();
    foreach ($members as &$m) $m['score'] = (int)$m['events'] * 5 + (int)$m['posts'] * 3 + (int)$m['chapters'] * 2 + (int)$m['resources'] * 2 + (int)$m['signins'];
    unset($m);
    usort($members, fn($a, $b) => $b['score'] <=> $a['score'] ?: strcmp($a['name'], $b['name']));

    $stmt = db()->prepare("SELECT e.id, e.title, e.type, e.starts_at, e.capacity, e.status,
            SUM(r.status IN ('registered','attended','absent')) AS registered, SUM(r.status = 'attended') AS attended,
            SUM(r.status = 'absent') AS absent, SUM(r.status = 'cancelled') AS cancelled
        FROM events e LEFT JOIN event_registrations r ON r.event_id = e.id WHERE e.starts_at >= :s GROUP BY e.id ORDER BY e.starts_at DESC");
    $stmt->execute(['s' => $since]); $events = $stmt->fetchAll();

    $resources = db()->query('SELECT r.id, r.title, r.type, r.level, r.interest_id,
            (SELECT COUNT(*) FROM user_resources x WHERE x.resource_id = r.id AND x.saved = 1) AS saves,
            (SELECT COUNT(*) FROM user_resources x WHERE x.resource_id = r.id AND x.completed_at IS NOT NULL) AS completions
        FROM resources r ORDER BY completions DESC, saves DESC, r.title')->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$stamp = date('Y-m-d');
if ($export === 'members') csv_download("member-engagement-$stamp.csv",
    ['Name', 'Email', 'Role', 'Status', 'Mentor', 'Experience', 'Joined', 'Sign-ins', 'Chapters (period)', 'Chapters (total)', 'Events attended', 'Resources completed', 'Forum posts', 'Engagement score'],
    array_map(fn($m) => [$m['name'], $m['email'], $m['role'], $m['status'], $m['is_mentor'] ? 'Yes' : 'No', LEVELS[$m['skill_level']], date('Y-m-d', strtotime($m['created_at'])),
        $m['signins'], $m['chapters'], $m['chapters_total'], $m['events'], $m['resources'], $m['posts'], $m['score']], $members));
if ($export === 'events') csv_download("event-participation-$stamp.csv",
    ['Event', 'Type', 'Date', 'Status', 'Capacity', 'Registered', 'Attended', 'Absent', 'Cancelled', 'Attendance rate %'],
    array_map(fn($e) => [$e['title'], EVENT_TYPES[$e['type']], date('Y-m-d H:i', strtotime($e['starts_at'])), $e['status'], $e['capacity'], (int)$e['registered'], (int)$e['attended'], (int)$e['absent'], (int)$e['cancelled'],
        strtotime($e['starts_at']) < time() && $e['registered'] ? round($e['attended'] / $e['registered'] * 100) : ''], $events));
if ($export === 'resources') csv_download("resource-usage-$stamp.csv",
    ['Resource', 'Type', 'Level', 'Topic', 'Saved by', 'Completed by'],
    array_map(fn($r) => [$r['title'], RESOURCE_TYPES[$r['type']], LEVELS[$r['level']], interest_name($r['interest_id'] ? (int)$r['interest_id'] : null), $r['saves'], $r['completions']], $resources));

// Summary for the period.
$active = array_filter($members, fn($m) => $m['status'] === 'active');
$engaged = count(array_filter($active, fn($m) => $m['score'] > 0));
$tot = fn(string $col) => array_sum(array_map(fn($m) => (int)$m[$col], $members));
$past = array_filter($events, fn($e) => strtotime($e['starts_at']) < time() && $e['status'] === 'published');
$past_reg = array_sum(array_map(fn($e) => (int)$e['registered'], $past));
$past_att = array_sum(array_map(fn($e) => (int)$e['attended'], $past));
$rate = $past_reg ? (int)round($past_att / $past_reg * 100) : null;

$levels = [];
foreach (LEVELS as $k => $l) $levels[] = ['label' => $l, 'value' => count(array_filter($active, fn($m) => $m['skill_level'] === $k))];
$progress_bands = ['Not started' => 0, '1 to 5 chapters' => 0, '6 to 10 chapters' => 0, '11 to 19 chapters' => 0, 'All 20 chapters' => 0];
foreach ($active as $m) { $c = (int)$m['chapters_total']; $progress_bands[$c === 0 ? 'Not started' : ($c <= 5 ? '1 to 5 chapters' : ($c <= 10 ? '6 to 10 chapters' : ($c < count(chapters()) ? '11 to 19 chapters' : 'All 20 chapters')))]++; }
$bands = array_map(fn($k, $v) => ['label' => $k, 'value' => $v], array_keys($progress_bands), $progress_bands);
$q = fn(string $exp) => 'admin_reports.php?' . http_build_query(['period' => $period, 'export' => $exp]);

admin_start('Reports', 'Member engagement and participation for ' . strtolower(PERIODS[$period]) . '. Export any table as CSV for Excel.',
    '<button class="btn btn-secondary" type="button" onclick="window.print()">' . icon('file', 15) . 'Print</button>');
?>
<form class="filters no-print" method="get" action="admin_reports.php">
  <label for="period" class="muted small">Period</label>
  <select id="period" name="period" onchange="this.form.submit()"><?php foreach (PERIODS as $k => $l): ?><option value="<?= $k ?>"<?= $period === (string)$k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
  <noscript><button class="btn btn-primary" type="submit">Show</button></noscript>
  <span class="muted small">Generated <?= e(date('j M Y, H:i')) ?></span>
</form>

<div class="kpi-grid">
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('users') ?></span>Engaged members</div><div class="st-value"><?= $engaged ?><small>/ <?= count($active) ?></small></div><div class="st-bar"><span style="width: <?= count($active) ? (int)round($engaged / count($active) * 100) : 0 ?>%"></span></div><p class="st-meta">Did at least one thing in the period</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('calendar') ?></span>Attendance rate</div><div class="st-value"><?= $rate === null ? '&ndash;' : $rate . '<small>%</small>' ?></div><p class="st-meta"><?= $past_att ?> of <?= $past_reg ?> registrations at <?= plural(count($past), 'past event') ?></p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('book') ?></span>Learning</div><div class="st-value"><?= $tot('chapters') ?></div><p class="st-meta">chapters and <?= $tot('resources') ?> resources completed</p></div>
  <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('chat') ?></span>Forum posts</div><div class="st-value"><?= $tot('posts') ?></div><p class="st-meta"><?= $tot('signins') ?> sign-ins in the period</p></div>
</div>

<section class="card" style="margin-bottom:20px">
  <div class="card-head"><div><h2>Member engagement</h2><p class="muted">Top 15 by engagement score. Score = events attended &times; 5 + forum posts &times; 3 + chapters &times; 2 + resources &times; 2 + sign-ins.</p></div><a class="btn btn-secondary btn-sm no-print" href="<?= e($q('members')) ?>"><?= icon('download', 14) ?>Export CSV</a></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>#</th><th>Member</th><th class="num">Sign-ins</th><th class="num">Chapters</th><th class="num">Events</th><th class="num">Resources</th><th class="num">Posts</th><th class="num">Score</th></tr></thead>
      <tbody>
        <?php $top = max(1, (int)($members[0]['score'] ?? 1)); foreach (array_slice($members, 0, 15) as $i => $m): ?>
          <tr><td class="muted"><?= $i + 1 ?></td><td><a href="profile.php?id=<?= (int)$m['id'] ?>" style="text-decoration:none; font-weight:600"><?= e($m['name']) ?></a><?= $m['is_mentor'] ? ' <span class="pill pill-success">Mentor</span>' : '' ?><?= $m['status'] !== 'active' ? ' <span class="pill pill-danger">Suspended</span>' : '' ?></td>
            <td class="num"><?= (int)$m['signins'] ?></td><td class="num"><?= (int)$m['chapters'] ?></td><td class="num"><?= (int)$m['events'] ?></td><td class="num"><?= (int)$m['resources'] ?></td><td class="num"><?= (int)$m['posts'] ?></td>
            <td class="num"><span class="mini-bar" style="width:60px; margin-right:8px"><span style="width: <?= (int)round($m['score'] / $top * 100) ?>%"></span></span><strong><?= (int)$m['score'] ?></strong></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<section class="card" style="margin-bottom:20px">
  <div class="card-head"><div><h2>Event participation</h2><p class="muted">Events starting in the period.</p></div><a class="btn btn-secondary btn-sm no-print" href="<?= e($q('events')) ?>"><?= icon('download', 14) ?>CSV</a></div>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Event</th><th>Date</th><th class="num">Registered</th><th class="num">Attended</th><th class="num">Absent</th><th class="num">Cancelled</th><th>Attendance</th></tr></thead>
      <tbody>
        <?php foreach ($events as $e): $is_past = strtotime($e['starts_at']) < time(); $r = $is_past && $e['registered'] ? (int)round($e['attended'] / $e['registered'] * 100) : null; ?>
          <tr><td><a href="admin_events.php?id=<?= (int)$e['id'] ?>" style="text-decoration:none; font-weight:600"><?= e($e['title']) ?></a><?= $e['status'] === 'cancelled' ? ' <span class="pill pill-danger">Cancelled</span>' : '' ?><br><span class="muted small"><?= e(EVENT_TYPES[$e['type']]) ?></span></td>
            <td class="small"><?= e(date('j M Y', strtotime($e['starts_at']))) ?></td>
            <td class="num"><?= (int)$e['registered'] ?> / <?= (int)$e['capacity'] ?></td><td class="num"><?= (int)$e['attended'] ?></td><td class="num"><?= (int)$e['absent'] ?></td><td class="num"><?= (int)$e['cancelled'] ?></td>
            <td><?php if ($r === null): ?><span class="muted small"><?= $is_past ? 'No registrations' : 'Upcoming' ?></span><?php else: ?><span class="mini-bar" style="width:70px; margin-right:8px"><span style="width: <?= $r ?>%"></span></span><strong><?= $r ?>%</strong><?php endif; ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$events): ?><tr><td colspan="7" class="muted" style="text-align:center; padding:28px">No events in this period.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="card-grid two" style="margin-bottom:20px">
  <section class="card"><div class="card-head"><div><h2>Tutorial progress</h2><p class="muted">Active members by chapters completed (all time)</p></div></div><?= bar_list($bands, 'Members by tutorial progress') ?></section>
  <section class="card"><div class="card-head"><div><h2>Experience levels</h2><p class="muted">Active members</p></div></div><?= bar_list($levels, 'Members by experience level') ?></section>
</div>

<section class="card">
  <div class="card-head"><div><h2>Resource usage</h2><p class="muted">All time, most completed first.</p></div><a class="btn btn-secondary btn-sm no-print" href="<?= e($q('resources')) ?>"><?= icon('download', 14) ?>CSV</a></div>
  <?= bar_list(array_map(fn($r) => ['label' => $r['title'], 'value' => (int)$r['completions'], 'suffix' => ''], array_slice($resources, 0, 8)), 'Completions per resource') ?>
</section>
<?php admin_end(); ?>
