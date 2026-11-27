<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$viewer = me();
$id = (int)($_GET['id'] ?? $viewer['id']);
$is_self = $id === (int)$viewer['id'];

try {
    $stmt = db()->prepare('SELECT id,name,email,avatar,role,status,bio,location,skill_level,is_mentor,mentor_capacity,created_at FROM users WHERE id = :id');
    $stmt->execute(['id' => $id]); $user = $stmt->fetch();
    if (!$user || ($user['status'] !== 'active' && !is_admin())) { http_response_code(404); flash('error', 'That member could not be found.'); redirect('members.php'); }

    $interests = array_intersect_key(all_interests(), array_flip(user_interest_ids($id)));

    $stmt = db()->prepare('SELECT chapter, completed_at FROM chapter_progress WHERE user_id = :id');
    $stmt->execute(['id' => $id]); $done = array_intersect_key($stmt->fetchAll(PDO::FETCH_KEY_PAIR), chapters());

    $stmt = db()->prepare("SELECT e.id,e.title,e.type,e.starts_at,e.ends_at,r.status FROM event_registrations r JOIN events e ON e.id = r.event_id
        WHERE r.user_id = :id AND r.status IN ('registered','attended') AND e.status = 'published' ORDER BY e.starts_at DESC");
    $stmt->execute(['id' => $id]); $events = $stmt->fetchAll();
    $attended = array_values(array_filter($events, fn($e) => $e['status'] === 'attended'));
    $upcoming = array_reverse(array_values(array_filter($events, fn($e) => $e['status'] === 'registered' && strtotime($e['ends_at']) > time())));

    $stmt = db()->prepare('SELECT r.id,r.title,u.completed_at FROM user_resources u JOIN resources r ON r.id = u.resource_id WHERE u.user_id = :id AND u.completed_at IS NOT NULL ORDER BY u.completed_at DESC');
    $stmt->execute(['id' => $id]); $res_done = $stmt->fetchAll();

    $stmt = db()->prepare('SELECT id,title,created_at FROM forum_threads WHERE user_id = :id ORDER BY created_at DESC LIMIT 10');
    $stmt->execute(['id' => $id]); $threads = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT p.created_at,t.id,t.title FROM forum_posts p JOIN forum_threads t ON t.id = p.thread_id WHERE p.user_id = :id ORDER BY p.created_at DESC LIMIT 10');
    $stmt->execute(['id' => $id]); $replies = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT (SELECT COUNT(*) FROM forum_threads WHERE user_id = :a) + (SELECT COUNT(*) FROM forum_posts WHERE user_id = :b)');
    $stmt->execute(['a' => $id, 'b' => $id]); $post_count = (int)$stmt->fetchColumn();

    // Active mentorships, both directions.
    $stmt = db()->prepare("SELECT m.mentor_id, m.mentee_id, u.id AS other_id, u.name AS other_name, u.avatar AS other_avatar
        FROM mentorships m JOIN users u ON u.id = IF(m.mentor_id = :a, m.mentee_id, m.mentor_id)
        WHERE m.status = 'active' AND (m.mentor_id = :b OR m.mentee_id = :c)");
    $stmt->execute(['a' => $id, 'b' => $id, 'c' => $id]); $pairs = $stmt->fetchAll();
    $mentees = array_filter($pairs, fn($p) => (int)$p['mentor_id'] === $id);
    $mentors = array_filter($pairs, fn($p) => (int)$p['mentee_id'] === $id);

    // Can the viewer ask this person to mentor them?
    $can_request = false;
    if (!$is_self && $user['is_mentor'] && $user['status'] === 'active') {
        $stmt = db()->prepare("SELECT COUNT(*) FROM mentorships WHERE mentor_id = :m AND mentee_id = :me AND status IN ('pending','active')");
        $stmt->execute(['m' => $id, 'me' => $viewer['id']]);
        $can_request = (int)$stmt->fetchColumn() === 0;
    }
} catch (PDOException $ex) { db_fail(); }

// Recent activity, newest first.
$feed = [];
foreach ($done as $slug => $ts) $feed[] = ['ts' => $ts, 'icon' => 'check', 'html' => 'Completed chapter <strong>' . e(chapters()[$slug]['title']) . '</strong>'];
foreach ($attended as $ev) $feed[] = ['ts' => $ev['starts_at'], 'icon' => 'calendar', 'html' => 'Attended <a href="event.php?id=' . (int)$ev['id'] . '">' . e($ev['title']) . '</a>'];
foreach ($res_done as $r) $feed[] = ['ts' => $r['completed_at'], 'icon' => 'book', 'html' => 'Finished <a href="resource.php?id=' . (int)$r['id'] . '">' . e($r['title']) . '</a>'];
foreach ($threads as $t) $feed[] = ['ts' => $t['created_at'], 'icon' => 'chat', 'html' => 'Started <a href="thread.php?id=' . (int)$t['id'] . '">' . e($t['title']) . '</a>'];
foreach ($replies as $p) $feed[] = ['ts' => $p['created_at'], 'icon' => 'chat', 'html' => 'Replied to <a href="thread.php?id=' . (int)$p['id'] . '">' . e($p['title']) . '</a>'];
usort($feed, fn($a, $b) => strtotime($b['ts']) <=> strtotime($a['ts']));
$feed = array_slice($feed, 0, 10);

$total = count(chapters()); $completed = count($done); $pct = (int)round($completed / $total * 100);
$page_title = $is_self ? 'My profile' : $user['name'];
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <?php display_flash(); ?>
    <?php if (!$is_self): ?><a class="back-link" href="members.php">Members directory</a><?php endif; ?>

    <header class="profile-hero hero-in">
      <?= avatar_html($user['avatar'], $user['name'], 'avatar avatar-xl') ?>
      <div>
        <h1><?= e($user['name']) ?></h1>
        <ul class="meta-list">
          <?php if ($user['role'] === 'admin'): ?><li><span class="pill pill-accent"><?= icon('shield', 12) ?>Organiser</span></li><?php endif; ?>
          <?php if ($user['is_mentor']): ?><li><span class="pill pill-success"><?= icon('star', 12) ?>Mentor</span></li><?php endif; ?>
          <?php if ($user['status'] !== 'active'): ?><li><span class="pill pill-danger">Suspended</span></li><?php endif; ?>
          <li><?= icon('layers', 15) ?><?= e(LEVELS[$user['skill_level']]) ?></li>
          <?php if ($user['location']): ?><li><?= icon('map', 15) ?><?= e($user['location']) ?></li><?php endif; ?>
          <li><?= icon('calendar', 15) ?>Member since <?= e(fmt_date($user['created_at'], 'M Y')) ?></li>
        </ul>
        <?php if ($user['bio']): ?><p class="bio"><?= nl2br(e($user['bio']), false) ?></p>
        <?php elseif ($is_self): ?><p class="bio muted">You have not written a bio yet. <a class="link" href="settings.php#profile">Add one</a> so other members know what you are working on.</p><?php endif; ?>
      </div>
      <div class="page-actions">
        <?php if ($is_self): ?>
          <a class="btn btn-secondary" href="settings.php#profile"><?= icon('pencil', 15) ?>Edit profile</a>
        <?php elseif ($can_request): ?>
          <a class="btn btn-primary" href="mentorship.php?mentor=<?= (int)$user['id'] ?>#request"><?= icon('users', 15) ?>Ask to be my mentor</a>
        <?php endif; ?>
      </div>
    </header>

    <div class="profile-stats">
      <div class="stat-tile hero-in" style="--d: 60ms"><div class="st-head"><span class="st-icon"><?= icon('book') ?></span>Tutorial</div><div class="st-value"><?= $completed ?><small>/ <?= $total ?> chapters</small></div><div class="st-bar"><span style="width: <?= $pct ?>%"></span></div></div>
      <div class="stat-tile hero-in" style="--d: 120ms"><div class="st-head"><span class="st-icon"><?= icon('calendar') ?></span>Events attended</div><div class="st-value"><?= count($attended) ?></div><p class="st-meta"><?= count($upcoming) ? plural(count($upcoming), 'upcoming registration') : 'No upcoming registrations' ?></p></div>
      <div class="stat-tile hero-in" style="--d: 180ms"><div class="st-head"><span class="st-icon"><?= icon('bookmark') ?></span>Resources finished</div><div class="st-value"><?= count($res_done) ?></div><p class="st-meta">From the learning library</p></div>
      <div class="stat-tile hero-in" style="--d: 240ms"><div class="st-head"><span class="st-icon"><?= icon('chat') ?></span>Forum posts</div><div class="st-value"><?= $post_count ?></div><p class="st-meta">Questions and replies</p></div>
    </div>

    <div class="split">
      <div class="stack">
        <section class="card hero-in" style="--d: 280ms">
          <div class="card-head"><h2>Interests</h2><?php if ($is_self): ?><a class="card-link" href="settings.php#profile">Edit</a><?php endif; ?></div>
          <?php if ($interests): ?>
            <ul class="chips"><?php foreach ($interests as $i): ?><li><a class="chip" href="members.php?interest=<?= e($i['slug']) ?>"><?= e($i['name']) ?></a></li><?php endforeach; ?></ul>
          <?php else: ?><p class="muted" style="margin:0">No interests chosen yet.</p><?php endif; ?>
        </section>

        <section class="card hero-in" style="--d: 320ms">
          <div class="card-head"><h2>Recent activity</h2></div>
          <?php if ($feed): ?>
            <ul class="activity-feed">
              <?php foreach ($feed as $f): ?>
                <li><span class="feed-icon"><?= icon($f['icon'], 16) ?></span><div><?= $f['html'] ?><time datetime="<?= e(date('c', strtotime($f['ts']))) ?>"><?= e(time_ago($f['ts'])) ?></time></div></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?><p class="muted" style="margin:0">Nothing here yet.</p><?php endif; ?>
        </section>
      </div>

      <aside class="stack">
        <section class="card hero-in" style="--d: 300ms">
          <div class="card-head"><h2>Training progress</h2></div>
          <ol class="path">
            <?php $si = 0; foreach (CURRICULUM as $section => $items): $si++;
              $n = count(array_intersect_key($done, $items)); $all = count($items); $state = $n === $all ? 'is-done' : ($n > 0 ? 'is-current' : ''); ?>
              <li class="path-step <?= $state ?>">
                <span class="path-dot" aria-hidden="true"><?= $state === 'is-done' ? icon('check', 14) : $si ?></span>
                <div class="path-body"><div class="path-row"><strong><?= e($section) ?></strong><span class="muted"><?= $n ?>/<?= $all ?></span></div><div class="mini-bar"><span style="width: <?= (int)round($n / $all * 100) ?>%"></span></div></div>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>

        <?php if ($mentors || $mentees): ?>
        <section class="card hero-in" style="--d: 340ms">
          <div class="card-head"><h2>Mentorship</h2></div>
          <ul class="mini-list">
            <?php foreach ($mentors as $p): ?><li><?= avatar_html($p['other_avatar'], $p['other_name'], 'avatar avatar-sm') ?><div class="mini-body"><a href="profile.php?id=<?= (int)$p['other_id'] ?>"><?= e($p['other_name']) ?></a><span>Mentor</span></div></li><?php endforeach; ?>
            <?php foreach ($mentees as $p): ?><li><?= avatar_html($p['other_avatar'], $p['other_name'], 'avatar avatar-sm') ?><div class="mini-body"><a href="profile.php?id=<?= (int)$p['other_id'] ?>"><?= e($p['other_name']) ?></a><span>Mentee</span></div></li><?php endforeach; ?>
          </ul>
        </section>
        <?php endif; ?>

        <section class="card hero-in" style="--d: 380ms">
          <div class="card-head"><h2>Events</h2><?php if ($is_self): ?><a class="card-link" href="events.php?view=mine">All my events</a><?php endif; ?></div>
          <?php if ($upcoming || $attended): ?>
            <ul class="mini-list">
              <?php foreach (array_slice(array_merge($upcoming, $attended), 0, 5) as $ev): ?>
                <li><?= date_block($ev['starts_at']) ?><div class="mini-body"><a href="event.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a><span><?= $ev['status'] === 'attended' ? 'Attended' : 'Registered' ?> &middot; <?= e(EVENT_TYPES[$ev['type']]) ?></span></div></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?><p class="muted" style="margin:0">No events yet.</p><?php endif; ?>
        </section>
      </aside>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
