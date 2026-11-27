<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/events.php';
if (signed_in()) enforce_active_account();

$id = (int)($_GET['id'] ?? 0);
try {
    $stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . ' FROM events e WHERE e.id = :id');
    $stmt->execute(['id' => $id]); $ev = $stmt->fetch();
    if (!$ev || ($ev['status'] === 'cancelled' && !is_admin() && !my_registrations([$id]))) { http_response_code(404); flash('error', 'That event could not be found.'); redirect('events.php'); }
    $mine = my_registrations([$id])[$id] ?? null;

    $attendees = [];
    if (signed_in()) {
        $stmt = db()->prepare("SELECT u.id,u.name,u.avatar FROM event_registrations r JOIN users u ON u.id = r.user_id
            WHERE r.event_id = :id AND r.status IN ('registered','attended') AND u.status = 'active' ORDER BY r.registered_at");
        $stmt->execute(['id' => $id]); $attendees = $stmt->fetchAll();
    }
    // Other upcoming events on the same topic.
    $stmt = db()->prepare('SELECT ' . EVENT_COLUMNS . " FROM events e WHERE e.status = 'published' AND e.ends_at >= NOW() AND e.id <> :id
        ORDER BY (e.interest_id <=> :topic) DESC, e.starts_at LIMIT 3");
    $stmt->execute(['id' => $id, 'topic' => $ev['interest_id']]); $more = $stmt->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$past = event_is_past($ev);
$left = max(0, (int)$ev['capacity'] - (int)$ev['taken']);
$back = 'event.php?id=' . $id;
$page_title = $ev['title'];
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <a class="back-link" href="events.php<?= $past ? '?view=past' : '' ?>">All events</a>
    <?php display_flash(); ?>

    <header class="card event-hero hero-in<?= $past ? ' is-past' : '' ?>" style="margin-bottom: 20px">
      <?= date_block($ev['starts_at']) ?>
      <div style="flex:1; min-width:0">
        <div class="chips"><span class="pill pill-accent"><?= e(EVENT_TYPES[$ev['type']]) ?></span><span class="pill"><?= e(interest_name($ev['interest_id'] ? (int)$ev['interest_id'] : null)) ?></span><?= event_state_pill($ev, $mine) ?></div>
        <h1><?= e($ev['title']) ?></h1>
        <p class="event-summary" style="font-size:16px"><?= e($ev['summary']) ?></p>
      </div>
      <div class="page-actions">
        <?= event_action_button($ev, $mine, $back) ?>
        <?php if (is_admin()): ?><a class="btn btn-secondary btn-sm" href="admin_events.php?id=<?= $id ?>"><?= icon('settings', 14) ?>Manage</a><?php endif; ?>
      </div>
    </header>

    <div class="split">
      <div class="stack">
        <?php if ($mine === 'registered' && checkin_open($ev)): ?>
          <section class="card hero-in" style="--d: 60ms; border-color: var(--accent-border)">
            <div class="card-head"><div><h2>Check in</h2><p class="muted">Enter the code the organisers share at the start of the session to record your attendance.</p></div></div>
            <form class="checkin" method="post" action="event_action.php">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="event_id" value="<?= $id ?>"><input type="hidden" name="action" value="checkin"><input type="hidden" name="back" value="<?= e($back) ?>">
              <label class="sr-only" for="code">Check-in code</label>
              <input id="code" name="code" maxlength="6" autocomplete="off" placeholder="CODE" required>
              <button class="btn btn-primary" type="submit"><?= icon('check', 15) ?>Check in</button>
            </form>
          </section>
        <?php elseif ($mine === 'attended'): ?>
          <div class="alert alert-success" style="margin:0">You attended this event. It counts towards your training progress.</div>
        <?php endif; ?>

        <section class="card hero-in" style="--d: 100ms">
          <div class="card-head"><h2>About this <?= e(strtolower(EVENT_TYPES[$ev['type']])) ?></h2></div>
          <div class="prose"><?= format_text($ev['description']) ?></div>
        </section>

        <?php if (signed_in()): ?>
        <section class="card hero-in" style="--d: 140ms">
          <div class="card-head"><h2><?= $past ? 'Who registered' : 'Who is going' ?></h2><span class="muted"><?= plural(count($attendees), 'member') ?></span></div>
          <?php if ($attendees): ?>
            <ul class="attendees">
              <?php foreach ($attendees as $a): ?><li><a href="profile.php?id=<?= (int)$a['id'] ?>" title="<?= e($a['name']) ?>"><?= avatar_html($a['avatar'], $a['name']) ?><span class="sr-only"><?= e($a['name']) ?></span></a></li><?php endforeach; ?>
            </ul>
          <?php else: ?><p class="muted" style="margin:0">Nobody yet. Be the first to register.</p><?php endif; ?>
        </section>
        <?php endif; ?>
      </div>

      <aside class="stack">
        <section class="card hero-in" style="--d: 80ms">
          <ul class="facts">
            <li><?= icon('clock', 18) ?><div><strong><?= e(date('l j F Y', strtotime($ev['starts_at']))) ?></strong><span><?= e(date('H:i', strtotime($ev['starts_at']))) ?> to <?= e(date('H:i', strtotime($ev['ends_at']))) ?> (Freetown time)</span><?php if ($ev['status'] === 'published'): ?><?= countdown_html($ev['starts_at'], $ev['ends_at'], 'countdown-pill') ?><?php endif; ?></div></li>
            <li><?= icon($ev['is_online'] ? 'video' : 'map', 18) ?><div><strong><?= $ev['is_online'] ? 'Online' : 'In person' ?></strong><span><?= e($ev['venue']) ?></span></div></li>
            <li><?= icon('users', 18) ?><div><strong><?= (int)$ev['taken'] ?> of <?= (int)$ev['capacity'] ?> places taken</strong><span><?= $past ? 'This event has ended.' : ($left ? plural($left, 'place') . ' left' : 'This event is full.') ?></span></div></li>
          </ul>
          <?php if ($mine === 'registered' && !$past): ?><p class="reminder-note"><?= icon('bell', 15) ?>We will email you the day before, an hour before, and when it starts.</p><?php endif; ?>
          <?php $btn = event_action_button($ev, $mine, $back, true); if ($btn): ?><div style="margin-top:16px"><?= $btn ?></div><?php endif; ?>
          <?php if (!signed_in()): ?><p class="hint">New here? <a class="link" href="register.php">Create a free account</a> to register.</p><?php endif; ?>
        </section>

        <?php if ($more): ?>
        <section class="card hero-in" style="--d: 120ms">
          <div class="card-head"><h2>More events</h2><a class="card-link" href="events.php">See all</a></div>
          <ul class="mini-list">
            <?php foreach ($more as $m): ?><li><?= date_block($m['starts_at']) ?><div class="mini-body"><a href="event.php?id=<?= (int)$m['id'] ?>"><?= e($m['title']) ?></a><span><?= e(EVENT_TYPES[$m['type']]) ?> &middot; <?= e(date('H:i', strtotime($m['starts_at']))) ?></span></div></li><?php endforeach; ?>
          </ul>
        </section>
        <?php endif; ?>
      </aside>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
