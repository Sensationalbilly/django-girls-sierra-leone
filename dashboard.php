<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$uid = $_SESSION['user_id'];
try {
    $stmt = db()->prepare('SELECT name,email,avatar,weekly_goal,created_at FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $uid]); $user = $stmt->fetch();
    $stmt = db()->prepare('SELECT chapter,completed_at FROM chapter_progress WHERE user_id = :id');
    $stmt->execute(['id' => $uid]); $done = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $stmt = db()->prepare('SELECT ip_address,user_agent,created_at FROM login_events WHERE user_id = :id ORDER BY created_at DESC, id DESC LIMIT 5');
    $stmt->execute(['id' => $uid]); $logins = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT body,updated_at FROM user_notes WHERE user_id = :id');
    $stmt->execute(['id' => $uid]); $notes = $stmt->fetch() ?: ['body' => '', 'updated_at' => null];
    require __DIR__ . '/includes/dashboard_data.php';
}
catch (PDOException $ex) { http_response_code(503); exit('Database unavailable. Please try again later.'); }
if (!$user) { unset($_SESSION['user_id'],$_SESSION['user_name']); redirect('login.php'); }

// ---- Progress --------------------------------------------------------------
$all = chapters();
$done = array_intersect_key($done, $all);
$total = count($all); $completed = count($done);
$percent = (int)round($completed / $total * 100);
$next = null;
foreach ($all as $slug => $ch) { if (!isset($done[$slug])) { $next = $slug; break; } }

$stages = [];
foreach (CURRICULUM as $section => $items) {
    $n = count(array_intersect_key($done, $items));
    $stages[$section] = ['done' => $n, 'total' => count($items), 'pct' => (int)round($n / count($items) * 100)];
}
$current_stage = $next ? $all[$next]['section'] : array_key_last(CURRICULUM);

// ---- Activity: chapters completed per day ----------------------------------
$by_day = [];
foreach ($done as $ts) { $d = date('Y-m-d', strtotime($ts)); $by_day[$d] = ($by_day[$d] ?? 0) + 1; }
$today = date('Y-m-d');
$streak = 0;
for ($d = isset($by_day[$today]) ? $today : date('Y-m-d', strtotime('-1 day')); isset($by_day[$d]); $d = date('Y-m-d', strtotime("$d -1 day"))) $streak++;
$best_streak = 0; $run = 0; $prev = null;
$days = array_keys($by_day); sort($days);
foreach ($days as $d) {
    $run = ($prev !== null && date('Y-m-d', strtotime("$prev +1 day")) === $d) ? $run + 1 : 1;
    $best_streak = max($best_streak, $run); $prev = $d;
}
$week_start = date('Y-m-d', strtotime('monday this week'));
$this_week = 0;
foreach ($by_day as $d => $c) if ($d >= $week_start) $this_week += $c;
$goal = max(1, (int)$user['weekly_goal']);
$goal_pct = min(100, (int)round($this_week / $goal * 100));

// 12-week heatmap, one column per week (Monday first), current week last.
const HEAT_WEEKS = 12;
$grid_start = strtotime($week_start . ' -' . (HEAT_WEEKS - 1) . ' weeks');
$heat = []; $heat_total = 0; $heat_active = 0; $months = [];
for ($w = 0; $w < HEAT_WEEKS; $w++) {
    $monday = strtotime("+" . ($w * 7) . " days", $grid_start);
    $label = date('M', $monday);
    $months[] = ($w === 0 || $label !== date('M', strtotime('-7 days', $monday))) ? $label : '';
    for ($d = 0; $d < 7; $d++) {
        $ts = strtotime("+$d days", $monday); $date = date('Y-m-d', $ts);
        $count = $by_day[$date] ?? 0;
        $heat[] = ['date' => $date, 'ts' => $ts, 'count' => $count, 'future' => $date > $today, 'level' => min(4, $count)];
        if ($date <= $today) { $heat_total += $count; if ($count) $heat_active++; }
    }
}

// Drop the first month label when the next column starts a new month, so labels never overlap.
if (($months[1] ?? '') !== '') $months[0] = '';

// ---- Achievements (all derived from real progress) -------------------------
$gs = $stages['Getting started'];
$achievements = [
    ['id' => 'first',  'icon' => 'flag',   'title' => 'First step',      'desc' => 'Complete your first chapter.',          'got' => $completed >= 1,              'progress' => min($completed, 1) . '/1'],
    ['id' => 'found',  'icon' => 'layers', 'title' => 'Foundations',     'desc' => 'Finish the Getting started stage.',     'got' => $gs['done'] === $gs['total'], 'progress' => $gs['done'] . '/' . $gs['total']],
    ['id' => 'half',   'icon' => 'half',   'title' => 'Halfway there',   'desc' => 'Complete 10 chapters.',                 'got' => $completed >= 10,             'progress' => min($completed, 10) . '/10'],
    ['id' => 'deploy', 'icon' => 'globe',  'title' => 'Live on the web', 'desc' => 'Complete the Deploy chapter.',          'got' => isset($done['deploy']),       'progress' => (isset($done['deploy']) ? 1 : 0) . '/1'],
    ['id' => 'streak', 'icon' => 'bolt',   'title' => 'On a roll',       'desc' => 'Learn on 3 days in a row.',             'got' => $best_streak >= 3,            'progress' => min($best_streak, 3) . '/3'],
    ['id' => 'grad',   'icon' => 'cap',    'title' => 'Graduate',        'desc' => 'Complete all ' . $total . ' chapters.', 'got' => $completed === $total,        'progress' => "$completed/$total"],
];
$unlocked = count(array_filter($achievements, fn($a) => $a['got']));

// ---- Presentation ------------------------------------------------------------
$hour = (int)date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening');
$first_name = mb_convert_case(explode(' ', trim($user['name']))[0], MB_CASE_TITLE);
$ip_label = fn(string $ip) => in_array($ip, ['::1', '127.0.0.1'], true) ? 'This computer' : $ip;
$plural = fn(int $n, string $word) => $n . ' ' . $word . ($n === 1 ? '' : 's');
$page_title = 'Dashboard';
include __DIR__ . '/includes/header.php'; ?>
<section class="dash">
  <div class="container">
    <?php display_flash(); ?>

    <header class="dash-hero hero-in" style="--d: 0ms">
      <form class="photo-editor pe-ring" method="post" action="avatar.php" enctype="multipart/form-data" data-photo-editor>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="redirect" value="dashboard.php">
        <input type="hidden" name="action" value="upload">
        <label class="pe-target" for="dash-photo">
          <svg class="ring" viewBox="0 0 120 120" aria-hidden="true">
            <circle class="ring-track" cx="60" cy="60" r="54"/>
            <circle class="ring-value" cx="60" cy="60" r="54" data-sync-style="ring" style="--p: <?= $percent / 100 ?>"/>
          </svg>
          <?= avatar_html($user['avatar'], $user['name'], 'avatar avatar-xl') ?>
          <span class="pe-overlay"><?= icon('camera', 20) ?><span>Change</span></span>
          <span class="pe-uploading" aria-hidden="true"><span class="spinner"></span></span>
          <span class="sr-only">Change profile photo</span>
        </label>
        <input class="sr-only" type="file" id="dash-photo" name="avatar" accept="image/jpeg,image/png,image/webp" data-photo-input>
        <noscript><button class="btn btn-secondary btn-sm" type="submit">Upload photo</button></noscript>
      </form>

      <div class="dh-text">
        <p class="dh-greet"><?= e($greeting) ?></p>
        <h1><?= e($first_name) ?>, welcome back</h1>
        <p class="dh-sub" data-sync="hero-sub">
          <?php if ($next): ?>
            You have completed <strong><?= $completed ?> of <?= $total ?></strong> chapters (<?= $percent ?>%). Next up: <strong><?= e($all[$next]['title']) ?></strong>.
          <?php else: ?>
            You have completed every chapter of the Django Girls tutorial. Well done.
          <?php endif; ?>
        </p>
        <ul class="dh-meta">
          <li><?= icon('user', 15) ?><?= e($user['email']) ?></li>
          <li><?= icon('calendar', 15) ?>Joined <?= e(fmt_date($user['created_at'])) ?></li>
          <li data-sync="hero-stage"><?= icon('layers', 15) ?><?= e($current_stage) ?></li>
          <li><?= icon('calendar', 15) ?><?= plural($events_attended, 'event') ?> attended</li>
        </ul>
      </div>

      <div class="dh-actions" data-sync="hero-actions">
        <?php if ($next): ?>
          <a class="btn btn-trail btn-primary" href="<?= e(chapter_url($next)) ?>" target="_blank" rel="noopener noreferrer">Continue chapter <?= $all[$next]['number'] ?><?= icon('external', 15) ?></a>
        <?php endif; ?>
        <a class="btn btn-secondary" href="profile.php"><?= icon('user', 15) ?>My profile</a>
        <?php if (is_admin()): ?><a class="btn btn-secondary" href="admin.php"><?= icon('shield', 15) ?>Admin panel</a><?php endif; ?>
      </div>
    </header>

    <div class="stat-grid" data-sync="stats">
      <div class="stat-tile hero-in" style="--d: 80ms">
        <div class="st-head"><span class="st-icon"><?= icon('book') ?></span>Chapters</div>
        <div class="st-value"><span data-count="<?= $completed ?>"><?= $completed ?></span><small>/ <?= $total ?></small></div>
        <div class="st-bar"><span style="width: <?= $percent ?>%"></span></div>
        <p class="st-meta"><?= $percent ?>% of the tutorial</p>
      </div>
      <div class="stat-tile hero-in" style="--d: 140ms">
        <div class="st-head"><span class="st-icon"><?= icon('flame') ?></span>Day streak</div>
        <div class="st-value"><span data-count="<?= $streak ?>"><?= $streak ?></span><small><?= $streak === 1 ? 'day' : 'days' ?></small></div>
        <p class="st-meta"><?= $streak ? 'Best so far: ' . $plural($best_streak, 'day') : ($best_streak ? 'Best so far: ' . $plural($best_streak, 'day') . '. Complete a chapter today to start again.' : 'Complete a chapter today to start a streak.') ?></p>
      </div>
      <div class="stat-tile hero-in" style="--d: 200ms">
        <div class="st-head"><span class="st-icon"><?= icon('target') ?></span>This week
          <details class="goal-edit">
            <summary>Change goal</summary>
            <form class="goal-pop" method="post" action="goal.php" data-goal-form>
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <label for="weekly_goal">Chapters per week</label>
              <div class="goal-row">
                <select id="weekly_goal" name="weekly_goal">
                  <?php for ($g = 1; $g <= 10; $g++): ?><option value="<?= $g ?>"<?= $g === $goal ? ' selected' : '' ?>><?= $g ?></option><?php endfor; ?>
                </select>
                <button class="btn btn-primary btn-sm" type="submit">Save</button>
              </div>
            </form>
          </details>
        </div>
        <div class="st-value"><span data-count="<?= $this_week ?>"><?= $this_week ?></span><small>/ <?= $goal ?> goal</small></div>
        <div class="st-bar<?= $goal_pct >= 100 ? ' is-complete' : '' ?>"><span style="width: <?= $goal_pct ?>%"></span></div>
        <p class="st-meta"><?= $this_week >= $goal ? 'Goal reached this week.' : $plural($goal - $this_week, 'chapter') . ' to reach your goal' ?></p>
      </div>
      <div class="stat-tile hero-in" style="--d: 260ms">
        <div class="st-head"><span class="st-icon"><?= icon('award') ?></span>Achievements</div>
        <div class="st-value"><span data-count="<?= $unlocked ?>"><?= $unlocked ?></span><small>/ <?= count($achievements) ?></small></div>
        <div class="st-dots" aria-hidden="true"><?php foreach ($achievements as $a): ?><span class="<?= $a['got'] ? 'on' : '' ?>"></span><?php endforeach; ?></div>
        <p class="st-meta"><?= $unlocked === count($achievements) ? 'All unlocked.' : 'Unlock more by completing chapters' ?></p>
      </div>
    </div>

    <div class="dash-cols">
      <div class="dash-main">

        <section class="card hero-in" style="--d: 300ms" id="continue" data-sync="continue">
          <?php if ($next): $ch = $all[$next]; ?>
            <div class="next-card">
              <div class="next-num"><span>Chapter</span><strong><?= $ch['number'] ?></strong></div>
              <div class="next-body">
                <p class="card-kicker">Continue learning &middot; <?= e($ch['section']) ?></p>
                <h2><?= e($ch['title']) ?></h2>
                <p class="muted"><?= e(CHAPTER_SUMMARIES[$next]) ?></p>
              </div>
              <div class="next-actions">
                <a class="btn btn-trail btn-secondary" href="<?= e(chapter_url($next)) ?>" target="_blank" rel="noopener noreferrer">Open chapter<?= icon('external', 15) ?></a>
                <form method="post" action="progress.php" data-progress-form>
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="chapter" value="<?= e($next) ?>">
                  <input type="hidden" name="action" value="complete">
                  <button class="btn btn-primary" type="submit"><?= icon('check', 16) ?>Mark as complete</button>
                </form>
              </div>
            </div>
          <?php else: ?>
            <div class="next-card">
              <div class="next-num is-done"><?= icon('cap', 28) ?></div>
              <div class="next-body">
                <p class="card-kicker">Tutorial complete</p>
                <h2>You have finished all <?= $total ?> chapters</h2>
                <p class="muted">Keep building with the Django Girls tutorial extensions: comments, security and more.</p>
              </div>
              <div class="next-actions">
                <a class="btn btn-trail btn-primary" href="https://tutorial-extensions.djangogirls.org/en/" target="_blank" rel="noopener noreferrer">Tutorial extensions<?= icon('external', 15) ?></a>
              </div>
            </div>
          <?php endif; ?>
        </section>

        <section class="card hero-in" style="--d: 330ms" aria-labelledby="rec-title">
          <div class="card-head">
            <div><h2 id="rec-title">Recommended for you</h2><p class="muted"><?= $my_interests ? 'Based on your interests: ' . e(implode(', ', array_map(fn($i) => interest_name($i), array_slice($my_interests, 0, 3)))) . (count($my_interests) > 3 ? ' and more' : '') : 'Popular with members right now' ?></p></div>
            <a class="card-link" href="settings.php#profile"><?= $my_interests ? 'Edit interests' : '' ?></a>
          </div>
          <?php if (!$my_interests): ?>
            <div class="interest-prompt" style="margin-bottom:14px"><span class="st-icon"><?= icon('target') ?></span><p>Tell us what you want to learn and we will recommend matching events, resources and mentors.</p><a class="btn btn-primary btn-sm" href="settings.php#profile">Choose interests</a></div>
          <?php endif; ?>
          <?php if ($recommendations): ?>
            <div class="rec-grid">
              <?php foreach ($recommendations as $r): ?>
                <a class="rec" href="<?= e($r['href']) ?>"><span class="res-icon"><?= icon($r['icon'], 17) ?></span><span><strong><?= e($r['title']) ?></strong><small><?= e($r['meta']) ?></small><span class="rec-why"><?= e($r['why']) ?></span></span></a>
              <?php endforeach; ?>
            </div>
          <?php else: ?><p class="muted" style="margin:0">You have finished everything we would recommend. Impressive!</p><?php endif; ?>
        </section>

        <section class="card hero-in" style="--d: 345ms" aria-labelledby="myevents-title">
          <div class="card-head">
            <div><h2 id="myevents-title">Your upcoming events</h2><p class="muted"><?= $my_events ? plural(count($my_events), 'event') . ' you registered for' : 'You are not registered for anything yet' ?></p></div>
            <a class="card-link" href="events.php?view=mine">My events</a>
          </div>
          <?php if ($my_events): ?>
            <ul class="mini-list">
              <?php foreach ($my_events as $ev): ?>
                <li><?= date_block($ev['starts_at']) ?><div class="mini-body"><a href="event.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a><span><?= countdown_html($ev['starts_at'], $ev['ends_at'], 'countdown-inline') ?> &middot; <?= e(event_when($ev)) ?> &middot; <?= e($ev['venue']) ?></span></div>
                  <?= checkin_open($ev) ? '<a class="btn btn-primary btn-sm" href="event.php?id=' . (int)$ev['id'] . '">Check in</a>' : '<span class="pill pill-success">' . icon('check', 12) . 'Registered</span>' ?></li>
              <?php endforeach; ?>
            </ul>
          <?php elseif ($rec_events): ?>
            <ul class="mini-list">
              <?php foreach (array_slice($rec_events, 0, 3) as $ev): ?>
                <li><?= date_block($ev['starts_at']) ?><div class="mini-body"><a href="event.php?id=<?= (int)$ev['id'] ?>"><?= e($ev['title']) ?></a><span><?= e(EVENT_TYPES[$ev['type']]) ?> &middot; <?= e(event_when($ev)) ?></span></div><?= event_action_button($ev, null, 'dashboard.php') ?></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?><p class="muted" style="margin:0">No upcoming events yet. Check back soon.</p><?php endif; ?>
        </section>

        <section class="card hero-in" style="--d: 360ms" aria-labelledby="activity-title">
          <div class="card-head">
            <div><h2 id="activity-title">Activity</h2><p class="muted">Chapters completed over the last <?= HEAT_WEEKS ?> weeks</p></div>
          </div>
          <div class="activity" data-sync="activity">
            <div class="heatmap-wrap">
              <div class="heat-months" aria-hidden="true"><?php foreach ($months as $m): ?><span><?= e($m) ?></span><?php endforeach; ?></div>
              <div class="heat-body">
                <div class="heat-days" aria-hidden="true"><span>Mon</span><span></span><span>Wed</span><span></span><span>Fri</span><span></span><span></span></div>
                <div class="heatmap" role="img" aria-label="<?= e($plural($heat_total, 'chapter')) ?> completed on <?= e($plural($heat_active, 'day')) ?> in the last <?= HEAT_WEEKS ?> weeks.">
                  <?php foreach ($heat as $i => $c): ?><span class="hc l<?= $c['level'] ?><?= $c['future'] ? ' future' : '' ?><?= $c['date'] === $today ? ' today' : '' ?>" style="--i: <?= intdiv($i, 7) ?>"<?= $c['future'] ? '' : ' data-tip="' . e(($c['count'] ? $plural($c['count'], 'chapter') : 'No chapters') . ' on ' . date('D j M', $c['ts'])) . '"' ?>></span><?php endforeach; ?>
                </div>
              </div>
              <div class="heat-legend" aria-hidden="true">Less <span class="hc l0"></span><span class="hc l1"></span><span class="hc l2"></span><span class="hc l3"></span><span class="hc l4"></span> More</div>
            </div>
            <dl class="activity-stats">
              <div><dt>Chapters</dt><dd><?= $heat_total ?></dd></div>
              <div><dt>Active days</dt><dd><?= $heat_active ?></dd></div>
              <div><dt>Best streak</dt><dd><?= $plural($best_streak, 'day') ?></dd></div>
            </dl>
          </div>
        </section>

        <section class="card hero-in" style="--d: 420ms" id="chapters" data-chapters data-filter="all">
          <div class="card-head">
            <div><h2>Chapters</h2><p class="muted" data-sync="chapters-sub"><?= $completed ?> of <?= $total ?> complete</p></div>
            <div class="segmented" role="group" aria-label="Filter chapters">
              <button type="button" data-filter-btn="all" aria-pressed="true">All <span data-sync="count-all"><?= $total ?></span></button>
              <button type="button" data-filter-btn="todo" aria-pressed="false">To do <span data-sync="count-todo"><?= $total - $completed ?></span></button>
              <button type="button" data-filter-btn="done" aria-pressed="false">Done <span data-sync="count-done"><?= $completed ?></span></button>
            </div>
          </div>
          <?php $si = 0; foreach (CURRICULUM as $section => $items): $si++; $st = $stages[$section]; $open = $section === $current_stage || $st['done'] < $st['total']; ?>
            <div class="stage-group<?= $open ? '' : ' is-collapsed' ?>" data-stage-group>
              <button class="stage-toggle" type="button" aria-expanded="<?= $open ? 'true' : 'false' ?>" aria-controls="stage-body-<?= $si ?>">
                <span class="stage-name"><span class="muted">Stage <?= $si ?></span><?= e($section) ?></span>
                <span class="stage-progress"><span class="stage-count" data-sync="stage-count-<?= $si ?>"><?= $st['done'] ?>/<?= $st['total'] ?></span><span class="mini-bar"><span data-sync-style="stage-bar-<?= $si ?>" style="width: <?= $st['pct'] ?>%"></span></span></span>
                <span class="stage-caret" aria-hidden="true"></span>
              </button>
              <div class="stage-body" id="stage-body-<?= $si ?>">
                <div class="stage-inner">
                  <ul class="chapter-list">
                    <?php foreach ($items as $slug => $title): $is_done = isset($done[$slug]); ?>
                      <li class="chapter<?= $is_done ? ' is-done' : '' ?><?= $slug === $next ? ' is-next' : '' ?>" id="ch-<?= e($slug) ?>" data-chapter="<?= e($slug) ?>">
                        <form method="post" action="progress.php" data-progress-form>
                          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                          <input type="hidden" name="chapter" value="<?= e($slug) ?>">
                          <input type="hidden" name="action" value="<?= $is_done ? 'undo' : 'complete' ?>">
                          <button type="submit" class="check" aria-pressed="<?= $is_done ? 'true' : 'false' ?>" aria-label="Mark as complete: <?= e($title) ?>"></button>
                        </form>
                        <span class="chapter-num"><?= $all[$slug]['number'] ?></span>
                        <span class="chapter-main">
                          <a class="chapter-title" href="<?= e(chapter_url($slug)) ?>" target="_blank" rel="noopener noreferrer"><?= e($title) ?></a>
                          <span class="chapter-summary"><?= e(CHAPTER_SUMMARIES[$slug]) ?></span>
                        </span>
                        <span class="chapter-meta" data-chapter-meta><?= $is_done ? 'Completed ' . e(fmt_date($done[$slug], 'j M')) : ($slug === $next ? 'Up next' : '') ?></span>
                      </li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
          <p class="empty-filter muted" hidden data-empty-filter>Nothing here yet.</p>
        </section>
      </div>

      <aside class="dash-side">
        <section class="card hero-in" style="--d: 300ms" aria-labelledby="path-title">
          <div class="card-head"><h2 id="path-title">Your path</h2></div>
          <ol class="path" data-sync="path">
            <?php $si = 0; foreach ($stages as $section => $st): $si++;
              $state = $st['done'] === $st['total'] ? 'is-done' : ($section === $current_stage ? 'is-current' : ''); ?>
              <li class="path-step <?= $state ?>">
                <span class="path-dot" aria-hidden="true"><?= $state === 'is-done' ? icon('check', 14) : $si ?></span>
                <div class="path-body">
                  <div class="path-row"><strong><?= e($section) ?></strong><span class="muted"><?= $st['done'] ?>/<?= $st['total'] ?></span></div>
                  <div class="mini-bar"><span style="width: <?= $st['pct'] ?>%"></span></div>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        </section>

        <section class="card hero-in" style="--d: 330ms" aria-labelledby="train-title">
          <div class="card-head"><h2 id="train-title">Training progress</h2></div>
          <dl class="training-stats">
            <div><dt>Chapters</dt><dd data-sync="train-chapters"><?= $completed ?></dd></div>
            <div><dt>Events</dt><dd><?= $events_attended ?></dd></div>
            <div><dt>Resources</dt><dd><?= $resources_done ?></dd></div>
          </dl>
          <p class="muted small" style="margin-top:12px">Chapters from the tutorial, events you checked in to, and library resources you finished.</p>
        </section>

        <section class="card hero-in" style="--d: 340ms" aria-labelledby="mentor-title">
          <div class="card-head"><h2 id="mentor-title">Mentorship</h2><a class="card-link" href="mentorship.php">Open</a></div>
          <?php if (me()['mentor_intent'] && !me()['is_mentor']): ?>
            <div class="interest-prompt" style="margin-bottom:12px"><span class="st-icon"><?= icon('star') ?></span><p><strong>Finish your mentor application.</strong> Take the 15-minute test so an organiser can review you.</p><a class="btn btn-primary btn-sm" href="mentor_apply.php">Continue</a></div>
          <?php endif; ?>
          <?php if ($mentor_requests): ?>
            <div class="interest-prompt" style="margin-bottom:12px"><span class="st-icon"><?= icon('users') ?></span><p><strong><?= plural($mentor_requests, 'new request') ?></strong> from members who would like you as a mentor.</p></div>
          <?php endif; ?>
          <?php if ($active_pairs): ?>
            <ul class="mini-list">
              <?php foreach ($active_pairs as $p): $is_mentor = (int)$p['mentor_id'] === $uid; ?>
                <li><?= avatar_html($is_mentor ? $p['mentee_avatar'] : $p['mentor_avatar'], $is_mentor ? $p['mentee_name'] : $p['mentor_name'], 'avatar avatar-sm') ?><div class="mini-body"><a href="profile.php?id=<?= $is_mentor ? (int)$p['mentee_id'] : (int)$p['mentor_id'] ?>"><?= e($is_mentor ? $p['mentee_name'] : $p['mentor_name']) ?></a><span><?= $is_mentor ? 'Your mentee' : 'Your mentor' ?></span></div></li>
              <?php endforeach; ?>
            </ul>
          <?php elseif ($waiting): ?>
            <p class="muted small" style="margin:0">Your request is waiting for a reply. We will notify you.</p>
          <?php elseif ($suggested_mentor): ?>
            <p class="muted small" style="margin:0 0 10px">A mentor who matches your interests:</p>
            <ul class="mini-list"><li><?= avatar_html($suggested_mentor['avatar'], $suggested_mentor['name'], 'avatar avatar-sm') ?><div class="mini-body"><a href="profile.php?id=<?= (int)$suggested_mentor['id'] ?>"><?= e($suggested_mentor['name']) ?></a><span><?= e(LEVELS[$suggested_mentor['skill_level']]) ?> &middot; <?= plural((int)$suggested_mentor['shared'], 'shared interest') ?></span></div><a class="btn btn-secondary btn-sm" href="mentorship.php?mentor=<?= (int)$suggested_mentor['id'] ?>#request">Ask</a></li></ul>
          <?php elseif (!$mentor_requests): ?>
            <p class="muted small" style="margin:0">No active mentorships. <?= me()['is_mentor'] ? 'Members can find you in the mentor list.' : '<a class="link" href="mentorship.php">Find a mentor</a>' ?></p>
          <?php endif; ?>
        </section>

        <section class="card hero-in" style="--d: 350ms" aria-labelledby="forum-title">
          <div class="card-head"><div><h2 id="forum-title">Community</h2><?php if ($unanswered): ?><p class="muted"><?= plural($unanswered, 'question') ?> waiting for an answer</p><?php endif; ?></div><a class="card-link" href="community.php">Forum</a></div>
          <ul class="mini-list">
            <?php foreach ($threads as $t): ?>
              <li><span class="feed-icon"><?= icon($t['is_solved'] ? 'check' : 'chat', 15) ?></span><div class="mini-body"><a href="thread.php?id=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a><span><?= e($t['cat_name']) ?> &middot; <?= plural((int)$t['replies'], 'reply', 'replies') ?> &middot; <?= e(time_ago($t['last_post_at'])) ?></span></div></li>
            <?php endforeach; ?>
          </ul>
        </section>

        <section class="card hero-in" style="--d: 360ms" aria-labelledby="ach-title">
          <div class="card-head"><h2 id="ach-title">Achievements</h2><span class="muted" data-sync="ach-count"><?= $unlocked ?>/<?= count($achievements) ?></span></div>
          <ul class="badges" data-sync="achievements">
            <?php foreach ($achievements as $a): ?>
              <li class="badge<?= $a['got'] ? ' is-unlocked' : '' ?>" data-achievement="<?= e($a['id']) ?>" data-title="<?= e($a['title']) ?>" title="<?= e($a['desc']) ?>">
                <span class="badge-icon"><?= icon($a['icon'], 22) ?></span>
                <strong><?= e($a['title']) ?></strong>
                <span class="badge-desc"><?= $a['got'] ? 'Unlocked' : e($a['progress']) ?></span>
                <span class="sr-only"><?= e($a['desc']) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>

        <section class="card hero-in" style="--d: 420ms" id="notes">
          <div class="card-head"><h2><label for="notes-body">Notes</label></h2><span class="notes-status muted" data-notes-status aria-live="polite"><?= $notes['updated_at'] ? 'Saved ' . e(fmt_date($notes['updated_at'], 'j M, H:i')) : 'Saves automatically' ?></span></div>
          <form method="post" action="notes.php" data-notes-form>
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <textarea id="notes-body" name="body" rows="6" maxlength="5000" placeholder="Commands to remember, questions for your coach, links..." data-notes><?= e($notes['body']) ?></textarea>
            <div class="notes-foot"><span class="muted" data-notes-count><?= mb_strlen($notes['body']) ?>/5000</span><noscript><button class="btn btn-secondary btn-sm" type="submit">Save</button></noscript></div>
          </form>
        </section>

        <section class="card hero-in" style="--d: 480ms" aria-labelledby="signins-title">
          <div class="card-head"><h2 id="signins-title">Recent sign-ins</h2><span class="muted"><?= icon('shield', 18) ?></span></div>
          <ul class="signins">
            <?php foreach ($logins as $i => $l): ?>
              <li>
                <span class="signin-icon"><?= icon('device', 16) ?></span>
                <div class="signin-body">
                  <strong><?= e(device_label($l['user_agent'])) ?></strong><?php if ($i === 0): ?> <span class="tag">This session</span><?php endif; ?>
                  <span class="muted"><?= e($ip_label($l['ip_address'])) ?></span>
                </div>
                <time datetime="<?= e(date('c', strtotime($l['created_at']))) ?>"><?= e(fmt_date($l['created_at'], 'j M, H:i')) ?></time>
              </li>
            <?php endforeach; ?>
          </ul>
          <p class="muted small">Don't recognise a sign-in? <a class="link" href="settings.php#password">Change your password</a>. This also signs out other devices.</p>
        </section>
      </aside>
    </div>
  </div>
</section>
<div class="viz-tip" role="tooltip" hidden data-viz-tip></div>
<?php include __DIR__ . '/includes/footer.php'; ?>
