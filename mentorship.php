<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$me = me(); $uid = (int)$me['id'];
$focus = (int)($_GET['mentor'] ?? 0);
$topic = (string)($_GET['topic'] ?? '');

try {
    $mine = user_interest_ids($uid);
    $slugs = array_column(all_interests(), 'id', 'slug');

    // Every mentorship this member is part of, either side.
    $stmt = db()->prepare("SELECT m.*, mentor.name AS mentor_name, mentor.avatar AS mentor_avatar, mentor.email AS mentor_email,
            mentee.name AS mentee_name, mentee.avatar AS mentee_avatar, mentee.email AS mentee_email, mentee.skill_level AS mentee_level
        FROM mentorships m JOIN users mentor ON mentor.id = m.mentor_id JOIN users mentee ON mentee.id = m.mentee_id
        WHERE m.mentor_id = :a OR m.mentee_id = :b ORDER BY FIELD(m.status, 'pending', 'active', 'ended', 'declined'), m.created_at DESC");
    $stmt->execute(['a' => $uid, 'b' => $uid]); $all = $stmt->fetchAll();
    $incoming = array_filter($all, fn($m) => (int)$m['mentor_id'] === $uid && $m['status'] === 'pending');
    $my_mentees = array_filter($all, fn($m) => (int)$m['mentor_id'] === $uid && $m['status'] === 'active');
    $my_mentors = array_filter($all, fn($m) => (int)$m['mentee_id'] === $uid && $m['status'] === 'active');
    $sent = array_filter($all, fn($m) => (int)$m['mentee_id'] === $uid && $m['status'] === 'pending');
    $history = array_filter($all, fn($m) => in_array($m['status'], ['ended', 'declined'], true));
    $busy = [];
    foreach ($all as $m) if ((int)$m['mentee_id'] === $uid && in_array($m['status'], ['pending', 'active'], true)) $busy[(int)$m['mentor_id']] = $m['status'];
    $busy_with = array_keys($busy);

    // Mentors, best match first: shared interests, then free places.
    $args = ['me' => $uid];
    $where = "u.is_mentor = 1 AND u.status = 'active' AND u.id <> :me";
    if (isset($slugs[$topic])) { $where .= ' AND EXISTS (SELECT 1 FROM user_interests t WHERE t.user_id = u.id AND t.interest_id = :topic)'; $args['topic'] = $slugs[$topic]; }
    $shared = $mine ? '(SELECT COUNT(*) FROM user_interests s WHERE s.user_id = u.id AND s.interest_id IN (' . implode(',', $mine) . '))' : '0';
    $stmt = db()->prepare("SELECT u.id,u.name,u.avatar,u.bio,u.location,u.skill_level,u.mentor_capacity,
            (SELECT COUNT(*) FROM mentorships a WHERE a.mentor_id = u.id AND a.status = 'active') AS active_count,
            (SELECT COUNT(*) FROM chapter_progress c WHERE c.user_id = u.id) AS chapters,
            $shared AS shared
        FROM users u WHERE $where ORDER BY shared DESC, (u.mentor_capacity - active_count) DESC, u.name");
    $stmt->execute($args); $mentors = $stmt->fetchAll();
    $mentor_interests = [];
    if ($mentors) foreach (db()->query('SELECT user_id, interest_id FROM user_interests WHERE user_id IN (' . implode(',', array_map('intval', array_column($mentors, 'id'))) . ')') as $r) $mentor_interests[(int)$r['user_id']][] = (int)$r['interest_id'];
} catch (PDOException $ex) { db_fail(); }

$hidden = fn(string $action, int $mid) => '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '"><input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="mentorship_id" value="' . $mid . '">';
$page_title = 'Mentorship';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <?php display_flash(); ?>
    <div class="page-head row">
      <div>
        <p class="kicker">Mentorship</p>
        <h1>Learn with a mentor</h1>
        <p>Experienced members volunteer to guide newer members one-to-one. Send a short request, and once it is accepted you can contact each other directly.</p>
      </div>
      <div class="page-actions">
        <?php if (!$me['is_mentor']): ?><a class="btn btn-secondary" href="mentor_apply.php"><?= icon('star', 15) ?>Become a mentor</a><?php endif; ?>
      </div>
    </div>

    <div class="split">
      <div class="stack">
        <?php if ($incoming): ?>
          <section class="card hero-in" style="border-color: var(--accent-border)">
            <div class="card-head"><div><h2>Requests for you</h2><p class="muted"><?= count($my_mentees) ?> of <?= (int)$me['mentor_capacity'] ?> mentee places in use</p></div><span class="pill pill-accent"><?= count($incoming) ?> new</span></div>
            <?php foreach ($incoming as $m): ?>
              <div class="mentor-row">
                <?= avatar_html($m['mentee_avatar'], $m['mentee_name'], 'avatar avatar-lg') ?>
                <div class="mentor-row-body">
                  <h3><a href="profile.php?id=<?= (int)$m['mentee_id'] ?>"><?= e($m['mentee_name']) ?></a></h3>
                  <p class="muted small" style="margin:0"><?= e(LEVELS[$m['mentee_level']]) ?> &middot; <?= e(interest_name($m['interest_id'] ? (int)$m['interest_id'] : null)) ?> &middot; <?= e(time_ago($m['created_at'])) ?></p>
                  <blockquote><?= nl2br(e($m['message']), false) ?></blockquote>
                </div>
                <div class="mentor-row-actions">
                  <form method="post" action="mentorship_action.php"><?= $hidden('accept', (int)$m['id']) ?><button class="btn btn-primary btn-sm" type="submit">Accept</button></form>
                  <form method="post" action="mentorship_action.php"><?= $hidden('decline', (int)$m['id']) ?><button class="btn btn-secondary btn-sm" type="submit">Decline</button></form>
                </div>
              </div>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>

        <?php if ($my_mentors || $my_mentees || $sent): ?>
          <section class="card hero-in" style="--d: 40ms">
            <div class="card-head"><h2>Your mentorships</h2></div>
            <?php foreach ($my_mentors as $m): ?>
              <div class="mentor-row">
                <?= avatar_html($m['mentor_avatar'], $m['mentor_name'], 'avatar avatar-lg') ?>
                <div class="mentor-row-body">
                  <h3><a href="profile.php?id=<?= (int)$m['mentor_id'] ?>"><?= e($m['mentor_name']) ?></a> <span class="pill pill-success">Your mentor</span></h3>
                  <p class="muted small" style="margin:0"><?= e(interest_name($m['interest_id'] ? (int)$m['interest_id'] : null)) ?> &middot; since <?= e(fmt_date($m['responded_at'] ?? $m['created_at'])) ?></p>
                  <a class="contact-line link" href="mailto:<?= e($m['mentor_email']) ?>"><?= icon('chat', 15) ?><?= e($m['mentor_email']) ?></a>
                </div>
                <div class="mentor-row-actions"><form method="post" action="mentorship_action.php" data-confirm="End this mentorship?"><?= $hidden('end', (int)$m['id']) ?><button class="btn btn-ghost btn-sm" type="submit">End</button></form></div>
              </div>
            <?php endforeach; ?>
            <?php foreach ($my_mentees as $m): ?>
              <div class="mentor-row">
                <?= avatar_html($m['mentee_avatar'], $m['mentee_name'], 'avatar avatar-lg') ?>
                <div class="mentor-row-body">
                  <h3><a href="profile.php?id=<?= (int)$m['mentee_id'] ?>"><?= e($m['mentee_name']) ?></a> <span class="pill pill-info">Your mentee</span></h3>
                  <p class="muted small" style="margin:0"><?= e(interest_name($m['interest_id'] ? (int)$m['interest_id'] : null)) ?> &middot; since <?= e(fmt_date($m['responded_at'] ?? $m['created_at'])) ?></p>
                  <a class="contact-line link" href="mailto:<?= e($m['mentee_email']) ?>"><?= icon('chat', 15) ?><?= e($m['mentee_email']) ?></a>
                </div>
                <div class="mentor-row-actions"><a class="btn btn-secondary btn-sm" href="profile.php?id=<?= (int)$m['mentee_id'] ?>">Progress</a><form method="post" action="mentorship_action.php" data-confirm="End this mentorship?"><?= $hidden('end', (int)$m['id']) ?><button class="btn btn-ghost btn-sm" type="submit">End</button></form></div>
              </div>
            <?php endforeach; ?>
            <?php foreach ($sent as $m): ?>
              <div class="mentor-row">
                <?= avatar_html($m['mentor_avatar'], $m['mentor_name'], 'avatar avatar-lg') ?>
                <div class="mentor-row-body">
                  <h3><a href="profile.php?id=<?= (int)$m['mentor_id'] ?>"><?= e($m['mentor_name']) ?></a> <span class="pill pill-warn">Waiting for reply</span></h3>
                  <p class="muted small" style="margin:0">Sent <?= e(time_ago($m['created_at'])) ?></p>
                  <blockquote><?= nl2br(e($m['message']), false) ?></blockquote>
                </div>
                <div class="mentor-row-actions"><form method="post" action="mentorship_action.php"><?= $hidden('withdraw', (int)$m['id']) ?><button class="btn btn-ghost btn-sm" type="submit">Withdraw</button></form></div>
              </div>
            <?php endforeach; ?>
          </section>
        <?php endif; ?>

        <section class="card hero-in" style="--d: 80ms" id="find">
          <div class="card-head">
            <div><h2>Find a mentor</h2><p class="muted"><?= $mine ? 'Mentors who share your interests are shown first.' : 'Choose your interests in settings to see your best matches first.' ?></p></div>
            <form method="get" action="mentorship.php#find" class="filters" style="margin:0">
              <label><span class="sr-only">Topic</span><select name="topic" onchange="this.form.submit()"><option value="">All topics</option><?php foreach (all_interests() as $i): ?><option value="<?= e($i['slug']) ?>"<?= $topic === $i['slug'] ? ' selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
              <noscript><button class="btn btn-secondary btn-sm" type="submit">Filter</button></noscript>
            </form>
          </div>
          <?php if (!$mentors): ?><p class="muted" style="margin:0">No mentors match this topic yet.</p><?php endif; ?>
          <?php foreach ($mentors as $m): $free = max(0, (int)$m['mentor_capacity'] - (int)$m['active_count']); $taken = in_array((int)$m['id'], $busy_with, true); ?>
            <div class="mentor-row"<?= (int)$m['id'] === $focus ? ' id="request"' : '' ?>>
              <?= avatar_html($m['avatar'], $m['name'], 'avatar avatar-lg') ?>
              <div class="mentor-row-body">
                <h3><a href="profile.php?id=<?= (int)$m['id'] ?>"><?= e($m['name']) ?></a></h3>
                <p class="muted small" style="margin:0 0 6px"><?= e(LEVELS[$m['skill_level']]) ?><?= $m['location'] ? ' &middot; ' . e($m['location']) : '' ?> &middot; <?= (int)$m['chapters'] ?>/<?= count(chapters()) ?> chapters</p>
                <div class="chips">
                  <?php foreach ($mentor_interests[(int)$m['id']] ?? [] as $iid): ?><span class="pill<?= in_array($iid, $mine, true) ? ' pill-accent' : '' ?>"><?= e(interest_name($iid)) ?></span><?php endforeach; ?>
                </div>
                <?php if ($m['bio']): ?><p class="small" style="margin:8px 0 0; color: var(--text-2)"><?= e($m['bio']) ?></p><?php endif; ?>
                <?php if (!$taken && $free): ?>
                  <details class="request-box"<?= (int)$m['id'] === $focus ? ' open' : '' ?>>
                    <summary class="btn btn-primary btn-sm">Request mentorship</summary>
                    <form method="post" action="mentorship_action.php">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="request"><input type="hidden" name="mentor_id" value="<?= (int)$m['id'] ?>">
                      <div class="field"><label for="topic-<?= (int)$m['id'] ?>">What do you want help with?</label>
                        <select id="topic-<?= (int)$m['id'] ?>" name="interest_id"><?php foreach ($mentor_interests[(int)$m['id']] ?? [] as $iid): ?><option value="<?= $iid ?>"<?= in_array($iid, $mine, true) ? ' selected' : '' ?>><?= e(interest_name($iid)) ?></option><?php endforeach; ?></select></div>
                      <div class="field"><label for="msg-<?= (int)$m['id'] ?>">Message</label><textarea id="msg-<?= (int)$m['id'] ?>" name="message" rows="3" maxlength="600" required placeholder="Introduce yourself and say what you would like help with."></textarea></div>
                      <button class="btn btn-primary btn-sm" type="submit">Send request</button>
                    </form>
                  </details>
                <?php endif; ?>
              </div>
              <div class="mentor-row-actions">
                <?php if ($taken): ?><span class="pill <?= $busy[(int)$m['id']] === 'active' ? 'pill-success' : 'pill-warn' ?>"><?= $busy[(int)$m['id']] === 'active' ? 'Your mentor' : 'Requested' ?></span>
                <?php elseif (!$free): ?><span class="pill pill-warn">Fully booked</span>
                <?php else: ?><span class="pill"><?= plural($free, 'place') ?> free</span><?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </section>
      </div>

      <aside class="stack">
        <section class="card">
          <div class="card-head"><h2>How it works</h2></div>
          <ol class="path">
            <li class="path-step is-done"><span class="path-dot">1</span><div class="path-body"><strong>Choose a mentor</strong><p class="muted small" style="margin:4px 0 0">Pick someone who knows the topic you are stuck on.</p></div></li>
            <li class="path-step is-done"><span class="path-dot">2</span><div class="path-body"><strong>Send a short request</strong><p class="muted small" style="margin:4px 0 0">Say who you are and what you want to achieve.</p></div></li>
            <li class="path-step is-done"><span class="path-dot">3</span><div class="path-body"><strong>Meet and learn</strong><p class="muted small" style="margin:4px 0 0">Once accepted, you both see each other's email. Agree how often to meet.</p></div></li>
          </ol>
        </section>
        <?php if ($history): ?>
          <section class="card"><div class="card-head"><h2>Past requests</h2></div>
            <ul class="mini-list">
              <?php foreach ($history as $m): $other = (int)$m['mentor_id'] === $uid ? $m['mentee_name'] : $m['mentor_name']; ?>
                <li><span class="feed-icon"><?= icon('users', 15) ?></span><div class="mini-body"><a href="profile.php?id=<?= (int)$m['mentor_id'] === $uid ? (int)$m['mentee_id'] : (int)$m['mentor_id'] ?>"><?= e($other) ?></a><span><?= $m['status'] === 'ended' ? 'Ended' : 'Declined' ?> &middot; <?= e(fmt_date($m['responded_at'] ?? $m['created_at'])) ?></span></div></li>
              <?php endforeach; ?>
            </ul>
          </section>
        <?php endif; ?>
      </aside>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
