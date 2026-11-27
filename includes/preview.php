<?php
// A preview of the member dashboard for the homepage and sign-in pages, built from real data:
// the next published event and the latest forum discussion. Decorative, so hidden from screen readers.
try {
    $pv_event = db()->query("SELECT e.id, e.title, e.venue, e.is_online, e.starts_at, e.capacity,
            (SELECT COUNT(*) FROM event_registrations r WHERE r.event_id = e.id AND r.status IN ('registered','attended')) AS taken
        FROM events e WHERE e.status = 'published' AND e.starts_at >= NOW() ORDER BY e.starts_at LIMIT 1")->fetch() ?: null;
    $pv_thread = db()->query("SELECT t.title, u.name, (SELECT COUNT(*) FROM forum_posts p WHERE p.thread_id = t.id) AS replies
        FROM forum_threads t LEFT JOIN users u ON u.id = t.user_id ORDER BY t.last_post_at DESC LIMIT 1")->fetch() ?: null;
} catch (PDOException $ex) { $pv_event = $pv_thread = null; }

$pv_event ??= ['title' => 'Build Your First Blog workshop', 'venue' => 'Freetown', 'is_online' => 0, 'starts_at' => date('Y-m-d 09:00:00', strtotime('+12 days')), 'capacity' => 40, 'taken' => 23];
$pv_thread ??= ['title' => 'My first Django error: TemplateDoesNotExist', 'name' => 'Fatmata Koroma', 'replies' => 4];
$pv_fill = $pv_event['capacity'] ? min(100, round(100 * $pv_event['taken'] / $pv_event['capacity'])) : 0;
$pv_steps = [['Django models', 'done'], ['Django admin', 'done'], ['Deploy!', 'next'], ['Django URLs', '']];
?>
<div class="preview" data-parallax aria-hidden="true">
  <div class="pv-window" style="--d: 120ms">
    <div class="pv-chrome"><i></i><i></i><i></i><span>Dashboard</span></div>
    <div class="pv-body">
      <div class="pv-head">
        <div><small>Welcome back</small><strong>Your learning</strong></div>
        <div class="pv-ring" style="--p: .55"><svg viewBox="0 0 44 44"><circle cx="22" cy="22" r="18"/><circle class="pv-ring-v" cx="22" cy="22" r="18"/></svg><b>55%</b></div>
      </div>
      <div class="pv-meter"><span style="--w: 55%"></span></div>
      <p class="pv-note">11 of 20 chapters complete</p>
      <ul class="pv-steps">
        <?php foreach ($pv_steps as $i => [$label, $state]): ?>
          <li class="<?= $state ? 'is-' . $state : '' ?>" style="--i: <?= $i ?>"><i></i><?= e($label) ?><?php if ($state === 'next'): ?><em>Up next</em><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="pv-card pv-event" style="--d: 420ms">
    <?= date_block($pv_event['starts_at']) ?>
    <div class="pv-card-body">
      <small><?= $pv_event['is_online'] ? 'Online' : e(explode(',', $pv_event['venue'])[0]) ?> &middot; <?= date('H:i', strtotime($pv_event['starts_at'])) ?></small>
      <strong><?= e($pv_event['title']) ?></strong>
      <span class="pv-seats"><span class="mini-bar"><span style="width: <?= $pv_fill ?>%"></span></span><?= (int)$pv_event['taken'] ?> of <?= (int)$pv_event['capacity'] ?> places</span>
    </div>
  </div>

  <div class="pv-card pv-thread" style="--d: 640ms">
    <span class="avatar avatar-sm avatar-initials"><?= e(initials((string)($pv_thread['name'] ?? 'Member'))) ?></span>
    <div class="pv-card-body">
      <small>Forum &middot; <?= (int)$pv_thread['replies'] ?> <?= (int)$pv_thread['replies'] === 1 ? 'reply' : 'replies' ?></small>
      <strong><?= e($pv_thread['title']) ?></strong>
    </div>
  </div>
</div>
