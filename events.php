<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/events.php';
if (signed_in()) enforce_active_account();

$view = (string)($_GET['view'] ?? 'upcoming');
if (!in_array($view, ['upcoming', 'past', 'mine'], true) || ($view === 'mine' && !signed_in())) $view = 'upcoming';
$type = (string)($_GET['type'] ?? '');
$topic = (string)($_GET['topic'] ?? '');
$q = trim((string)($_GET['q'] ?? ''));

try {
    $slugs = array_column(all_interests(), 'id', 'slug');
    $where = ["e.status = 'published'"]; $args = [];
    if ($view === 'upcoming') $where[] = 'e.ends_at >= NOW()';
    if ($view === 'past') $where[] = 'e.ends_at < NOW()';
    if ($view === 'mine') { $where = ["EXISTS (SELECT 1 FROM event_registrations x WHERE x.event_id = e.id AND x.user_id = :me AND x.status <> 'cancelled')"]; $args['me'] = $_SESSION['user_id']; }
    if (isset(EVENT_TYPES[$type])) { $where[] = 'e.type = :type'; $args['type'] = $type; }
    if (isset($slugs[$topic])) { $where[] = 'e.interest_id = :topic'; $args['topic'] = $slugs[$topic]; }
    if ($q !== '') { $where[] = '(e.title LIKE :q1 OR e.summary LIKE :q2 OR e.venue LIKE :q3)'; $args['q1'] = $args['q2'] = $args['q3'] = '%' . $q . '%'; }
    $order = $view === 'upcoming' ? 'e.starts_at ASC' : 'e.starts_at DESC';
    $stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . ' FROM events e WHERE ' . implode(' AND ', $where) . " ORDER BY $order");
    $stmt->execute($args); $events = $stmt->fetchAll();
    $mine = my_registrations(array_column($events, 'id'));

    $counts = ['upcoming' => (int)db()->query("SELECT COUNT(*) FROM events WHERE status = 'published' AND ends_at >= NOW()")->fetchColumn(),
               'past' => (int)db()->query("SELECT COUNT(*) FROM events WHERE status = 'published' AND ends_at < NOW()")->fetchColumn()];

    // Participation summary for "My events".
    if (signed_in()) {
        $stmt = db()->prepare("SELECT r.status, e.ends_at < NOW() AS past FROM event_registrations r JOIN events e ON e.id = r.event_id
            WHERE r.user_id = :u AND r.status <> 'cancelled' AND e.status = 'published'");
        $stmt->execute(['u' => $_SESSION['user_id']]); $regs = $stmt->fetchAll();
        $counts['mine'] = count($regs);
        $p_upcoming = count(array_filter($regs, fn($r) => !$r['past'] && $r['status'] === 'registered'));
        $p_attended = count(array_filter($regs, fn($r) => $r['status'] === 'attended'));
        $p_missed = count(array_filter($regs, fn($r) => $r['past'] && $r['status'] !== 'attended'));
        $p_rate = ($p_attended + $p_missed) ? (int)round($p_attended / ($p_attended + $p_missed) * 100) : null;
    }
} catch (PDOException $ex) { db_fail(); }

$params = array_filter(['view' => $view, 'type' => $type, 'topic' => $topic, 'q' => $q], fn($v) => $v !== '');
$back = 'events.php' . ($params ? '?' . http_build_query($params) : '');
$tab = fn(string $v) => 'events.php?' . http_build_query(array_merge($params, ['view' => $v]));
$page_title = 'Events and workshops';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <?php display_flash(); ?>
    <div class="page-head row">
      <div>
        <p class="kicker">Events and workshops</p>
        <h1>Learn together</h1>
        <p>Hands-on workshops, training sessions, study circles and talks. Register to save your place and track your participation.</p>
      </div>
      <?php if (is_admin()): ?><div class="page-actions"><a class="btn btn-primary" href="admin_events.php?action=new"><?= icon('plus', 15) ?>New event</a></div><?php endif; ?>
    </div>

    <nav class="tabs" aria-label="Event lists">
      <a href="<?= e($tab('upcoming')) ?>" class="<?= $view === 'upcoming' ? 'is-active' : '' ?>"<?= $view === 'upcoming' ? ' aria-current="page"' : '' ?>>Upcoming <span class="count"><?= $counts['upcoming'] ?></span></a>
      <a href="<?= e($tab('past')) ?>" class="<?= $view === 'past' ? 'is-active' : '' ?>"<?= $view === 'past' ? ' aria-current="page"' : '' ?>>Past <span class="count"><?= $counts['past'] ?></span></a>
      <?php if (signed_in()): ?><a href="<?= e($tab('mine')) ?>" class="<?= $view === 'mine' ? 'is-active' : '' ?>"<?= $view === 'mine' ? ' aria-current="page"' : '' ?>>My events <span class="count"><?= $counts['mine'] ?></span></a><?php endif; ?>
    </nav>

    <?php if ($view === 'mine'): ?>
      <div class="kpi-grid">
        <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('calendar') ?></span>Coming up</div><div class="st-value"><?= $p_upcoming ?></div><p class="st-meta">Registered and not yet started</p></div>
        <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('check') ?></span>Attended</div><div class="st-value"><?= $p_attended ?></div><p class="st-meta">Checked in on the day</p></div>
        <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('x') ?></span>Missed</div><div class="st-value"><?= $p_missed ?></div><p class="st-meta">Registered but not checked in</p></div>
        <div class="stat-tile"><div class="st-head"><span class="st-icon"><?= icon('target') ?></span>Attendance rate</div><div class="st-value"><?= $p_rate === null ? '&ndash;' : $p_rate . '<small>%</small>' ?></div><div class="st-bar<?= ($p_rate ?? 0) >= 80 ? ' is-complete' : '' ?>"><span style="width: <?= (int)$p_rate ?>%"></span></div></div>
      </div>
    <?php endif; ?>

    <form class="filters" method="get" action="events.php" role="search">
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <label class="search-box"><span class="sr-only">Search events</span><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search events"></label>
      <label><span class="sr-only">Type</span><select name="type"><option value="">All types</option><?php foreach (EVENT_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $type === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <label><span class="sr-only">Topic</span><select name="topic"><option value="">All topics</option><?php foreach (all_interests() as $i): ?><option value="<?= e($i['slug']) ?>"<?= $topic === $i['slug'] ? ' selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn-primary" type="submit">Filter</button>
      <?php if ($type || $topic || $q): ?><a class="btn btn-ghost" href="events.php?view=<?= e($view) ?>">Clear</a><?php endif; ?>
    </form>

    <?php if ($events): ?>
      <div class="card-grid two">
        <?php foreach ($events as $i => $ev) echo event_card($ev, $mine[$ev['id']] ?? null, $back, min($i, 8) * 40); ?>
      </div>
    <?php else: ?>
      <div class="empty"><?= icon('calendar', 28) ?>
        <?php if ($view === 'mine'): ?><h3>You have not registered for any events yet</h3><p>Browse upcoming workshops and save your place.</p><a class="btn btn-primary btn-sm" href="events.php">See upcoming events</a>
        <?php else: ?><h3>No events found</h3><p>Try a different filter, or check back soon.</p><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
