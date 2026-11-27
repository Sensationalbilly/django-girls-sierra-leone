<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
require_once __DIR__ . '/includes/resources.php';
$uid = (int)$_SESSION['user_id'];
$view = (string)($_GET['view'] ?? 'all');
if (!in_array($view, ['all', 'videos', 'foryou', 'saved', 'completed'], true)) $view = 'all';
$q = trim((string)($_GET['q'] ?? ''));
$topic = (string)($_GET['topic'] ?? '');
$type = (string)($_GET['type'] ?? '');
$level = (string)($_GET['level'] ?? '');

try {
    $slugs = array_column(all_interests(), 'id', 'slug');
    $my_interests = user_interest_ids($uid);
    $where = ['r.is_published = 1']; $args = [];
    if ($q !== '') { $where[] = '(r.title LIKE :q1 OR r.summary LIKE :q2)'; $args['q1'] = $args['q2'] = '%' . $q . '%'; }
    if (isset($slugs[$topic])) { $where[] = 'r.interest_id = :topic'; $args['topic'] = $slugs[$topic]; }
    if (isset(RESOURCE_TYPES[$type])) { $where[] = 'r.type = :type'; $args['type'] = $type; }
    if (isset(LEVELS[$level])) { $where[] = 'r.level = :lvl'; $args['lvl'] = $level; }
    if ($view === 'videos') $where[] = "r.type = 'video'";
    if ($view === 'foryou') $where[] = $my_interests ? 'r.interest_id IN (' . implode(',', $my_interests) . ')' : '0';
    if ($view === 'saved') $where[] = 'EXISTS (SELECT 1 FROM user_resources x WHERE x.resource_id = r.id AND x.user_id = ' . $uid . ' AND x.saved = 1)';
    if ($view === 'completed') $where[] = 'EXISTS (SELECT 1 FROM user_resources x WHERE x.resource_id = r.id AND x.user_id = ' . $uid . ' AND x.completed_at IS NOT NULL)';
    $stmt = db()->prepare('SELECT r.* FROM resources r WHERE ' . implode(' AND ', $where) . ' ORDER BY r.created_at DESC');
    $stmt->execute($args); $resources = $stmt->fetchAll();
    $states = my_resource_states(array_column($resources, 'id'));

    $stmt = db()->prepare('SELECT COUNT(*) total, SUM(saved) saved, SUM(completed_at IS NOT NULL) completed FROM user_resources WHERE user_id = :u');
    $stmt->execute(['u' => $uid]); $mine = $stmt->fetch();
    $total = (int)db()->query('SELECT COUNT(*) FROM resources WHERE is_published = 1')->fetchColumn();
    $video_count = (int)db()->query("SELECT COUNT(*) FROM resources WHERE is_published = 1 AND type = 'video'")->fetchColumn();
    $foryou = $my_interests ? (int)db()->query('SELECT COUNT(*) FROM resources WHERE is_published = 1 AND interest_id IN (' . implode(',', $my_interests) . ')')->fetchColumn() : 0;
} catch (PDOException $ex) { db_fail(); }

$params = array_filter(['view' => $view, 'q' => $q, 'topic' => $topic, 'type' => $type, 'level' => $level], fn($v) => $v !== '' && $v !== 'all');
$back = 'resources.php' . ($params ? '?' . http_build_query($params) : '');
$tab = fn(string $v) => 'resources.php?' . http_build_query(array_merge($params, ['view' => $v]));
$done_count = (int)$mine['completed']; $pct = $total ? (int)round($done_count / $total * 100) : 0;
$page_title = 'Resources';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <?php display_flash(); ?>
    <div class="page-head row">
      <div>
        <p class="kicker">Resources and learning materials</p>
        <h1>Learning library</h1>
        <p>Tutorials, video lessons, guides and cheat sheets chosen by our coaches. Save what you want to come back to and mark it complete when you finish.</p>
      </div>
      <div class="page-actions">
        <?php if (is_admin()): ?><a class="btn btn-primary" href="admin_resources.php?action=new"><?= icon('plus', 15) ?>Add resource</a><?php endif; ?>
      </div>
    </div>

    <div class="card" style="margin-bottom: 20px; display:flex; align-items:center; gap:20px; flex-wrap:wrap">
      <div style="flex:1; min-width:220px">
        <p class="card-kicker">Your library progress</p>
        <strong style="font-size:20px"><?= $done_count ?> of <?= $total ?> resources completed</strong>
        <div class="st-bar" style="margin-top:10px"><span style="width: <?= $pct ?>%"></span></div>
      </div>
      <p class="muted" style="margin:0"><?= plural((int)$mine['saved'], 'saved item') ?> waiting for you</p>
    </div>

    <nav class="tabs" aria-label="Resource lists">
      <?php foreach (['all' => ['All', $total], 'videos' => ['Videos', $video_count], 'foryou' => ['For you', $foryou], 'saved' => ['Saved', (int)$mine['saved']], 'completed' => ['Completed', $done_count]] as $k => [$label, $n]): ?>
        <a href="<?= e($tab($k)) ?>" class="<?= $view === $k ? 'is-active' : '' ?>"<?= $view === $k ? ' aria-current="page"' : '' ?>><?= e($label) ?> <span class="count"><?= $n ?></span></a>
      <?php endforeach; ?>
    </nav>

    <form class="filters" method="get" action="resources.php" role="search">
      <input type="hidden" name="view" value="<?= e($view) ?>">
      <label class="search-box"><span class="sr-only">Search resources</span><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search tutorials, videos, guides and cheat sheets"></label>
      <label><span class="sr-only">Topic</span><select name="topic"><option value="">All topics</option><?php foreach (all_interests() as $i): ?><option value="<?= e($i['slug']) ?>"<?= $topic === $i['slug'] ? ' selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
      <label><span class="sr-only">Type</span><select name="type"><option value="">All types</option><?php foreach (RESOURCE_TYPES as $k => $l): ?><option value="<?= e($k) ?>"<?= $type === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <label><span class="sr-only">Level</span><select name="level"><option value="">All levels</option><?php foreach (LEVELS as $k => $l): ?><option value="<?= e($k) ?>"<?= $level === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <button class="btn btn-primary" type="submit">Filter</button>
      <?php if ($q || $topic || $type || $level): ?><a class="btn btn-ghost" href="resources.php?view=<?= e($view) ?>">Clear</a><?php endif; ?>
    </form>

    <?php if ($resources): ?>
      <div class="card-grid">
        <?php foreach ($resources as $i => $r) echo resource_card($r, $states[(int)$r['id']] ?? null, $back, min($i, 8) * 40); ?>
      </div>
    <?php elseif ($view === 'foryou' && !$my_interests): ?>
      <div class="empty"><?= icon('target', 28) ?><h3>Choose your interests</h3><p>Pick the topics you want to learn and we will show matching resources here.</p><a class="btn btn-primary btn-sm" href="settings.php#profile">Choose interests</a></div>
    <?php else: ?>
      <div class="empty"><?= icon('book', 28) ?><h3><?= $view === 'videos' ? 'No videos yet' : ($view === 'saved' ? 'Nothing saved yet' : ($view === 'completed' ? 'Nothing completed yet' : 'No resources found')) ?></h3><p><?= $view === 'saved' ? 'Use the Save button on any resource to keep it here.' : 'Try a different filter.' ?></p></div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
