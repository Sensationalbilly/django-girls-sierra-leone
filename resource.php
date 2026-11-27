<?php
// One resource. Guides written on the platform are read here; links and PDFs open from here too.
require_once __DIR__ . '/includes/config.php'; require_auth();
require_once __DIR__ . '/includes/resources.php';
$id = (int)($_GET['id'] ?? 0);
try {
    $stmt = db()->prepare('SELECT r.*, u.name AS author FROM resources r LEFT JOIN users u ON u.id = r.created_by WHERE r.id = :id');
    $stmt->execute(['id' => $id]); $r = $stmt->fetch();
    if (!$r || (!$r['is_published'] && !is_admin())) { http_response_code(404); flash('error', 'That resource could not be found.'); redirect('resources.php'); }
    $state = my_resource_states([$id])[$id] ?? null;
    $stmt = db()->prepare('SELECT COUNT(*) FROM user_resources WHERE resource_id = :id AND completed_at IS NOT NULL');
    $stmt->execute(['id' => $id]); $finished_by = (int)$stmt->fetchColumn();
    $stmt = db()->prepare('SELECT * FROM resources WHERE is_published = 1 AND id <> :id AND interest_id <=> :t ORDER BY created_at DESC LIMIT 4');
    $stmt->execute(['id' => $id, 't' => $r['interest_id']]); $related = $stmt->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$back = 'resource.php?id=' . $id;
$page_title = $r['title'];
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <a class="back-link" href="resources.php">Learning library</a>
    <?php display_flash(); ?>
    <div class="split">
      <article class="card hero-in">
        <div class="res-head" style="margin-bottom: 18px">
          <span class="res-icon"><?= icon(RESOURCE_ICONS[$r['type']] ?? 'book', 19) ?></span>
          <div>
            <div class="chips"><span class="pill pill-accent"><?= e(RESOURCE_TYPES[$r['type']]) ?></span><span class="pill"><?= e(interest_name($r['interest_id'] ? (int)$r['interest_id'] : null)) ?></span><span class="pill"><?= e(LEVELS[$r['level']]) ?></span><?php if (!$r['is_published']): ?><span class="pill pill-warn">Hidden</span><?php endif; ?></div>
            <h1 style="font-size: clamp(22px, 3vw, 30px); margin: 8px 0 6px"><?= e($r['title']) ?></h1>
            <p class="muted" style="margin:0"><?= e($r['summary']) ?></p>
          </div>
        </div>
        <?php if ($yt = youtube_id($r['url'])): ?>
          <div class="video-frame">
            <iframe src="https://www.youtube-nocookie.com/embed/<?= e($yt) ?>?rel=0" title="<?= e($r['title']) ?>" loading="lazy"
              allow="accelerometer; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
          </div>
          <p class="video-note"><?= icon('video', 15) ?>Streams from YouTube, so you need internet. Videos use mobile data: on a small data bundle, watch on Wi-Fi or lower the quality in the player settings.</p>
        <?php endif; ?>
        <?php if ($r['body']): ?>
          <?php if ($r['type'] === 'cheatsheet'): ?><pre class="prose mono"><?= e(trim($r['body'])) ?></pre>
          <?php else: ?><div class="prose"><?= format_text($r['body']) ?></div><?php endif; ?>
        <?php endif; ?>
        <?php if ($r['url'] || $r['file_name']): ?>
          <div class="form-actions" style="margin-top: 20px">
            <?php if ($r['url']): ?><a class="btn btn-trail btn-<?= $yt ? 'secondary' : 'primary' ?>" href="<?= e($r['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $yt ? 'Watch on YouTube' : 'Open resource' ?><?= icon('external', 15) ?></a><span class="muted small"><?= e(parse_url($r['url'], PHP_URL_HOST) ?: '') ?></span><?php endif; ?>
            <?php if ($file = resource_file_url($r['file_name'])): ?><a class="btn btn-<?= $r['url'] ? 'secondary' : 'primary' ?>" href="<?= e($file) ?>" target="_blank" rel="noopener"><?= icon('download', 15) ?>Download PDF</a><?php endif; ?>
          </div>
        <?php endif; ?>
      </article>

      <aside class="stack">
        <section class="card hero-in" style="--d: 60ms">
          <ul class="facts">
            <li><?= icon('clock', 18) ?><div><strong>About <?= e(duration_label((int)$r['minutes'])) ?></strong><span><?= $yt ? 'Video length' : 'Estimated time' ?></span></div></li>
            <li><?= icon('users', 18) ?><div><strong><?= plural($finished_by, 'member') ?></strong><span>finished this</span></div></li>
            <?php if ($r['author']): ?><li><?= icon('user', 18) ?><div><strong><?= e($r['author']) ?></strong><span>Added <?= e(fmt_date($r['created_at'])) ?></span></div></li><?php endif; ?>
          </ul>
          <div class="res-actions" style="margin-top:16px">
            <?= resource_toggle($id, 'save', (bool)($state['saved'] ?? false), $back) ?>
            <?= resource_toggle($id, 'complete', (bool)($state['completed_at'] ?? false), $back) ?>
          </div>
          <?php if (is_admin()): ?><a class="btn btn-secondary btn-sm btn-wide" style="margin-top:12px" href="admin_resources.php?id=<?= $id ?>"><?= icon('settings', 14) ?>Edit resource</a><?php endif; ?>
        </section>
        <?php if ($related): ?>
        <section class="card hero-in" style="--d: 100ms">
          <div class="card-head"><h2>Related</h2></div>
          <ul class="mini-list">
            <?php foreach ($related as $x): ?><li><span class="res-icon" style="width:34px;height:34px"><?= icon(RESOURCE_ICONS[$x['type']] ?? 'book', 16) ?></span><div class="mini-body"><a href="resource.php?id=<?= (int)$x['id'] ?>"><?= e($x['title']) ?></a><span><?= e(RESOURCE_TYPES[$x['type']]) ?> &middot; <?= e(LEVELS[$x['level']]) ?></span></div></li><?php endforeach; ?>
          </ul>
        </section>
        <?php endif; ?>
      </aside>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
