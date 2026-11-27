<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
const PER_PAGE = 15;
$uid = (int)$_SESSION['user_id'];
$cat = (string)($_GET['cat'] ?? '');
$view = (string)($_GET['view'] ?? 'latest');
if (!in_array($view, ['latest', 'unanswered', 'mine'], true)) $view = 'latest';
$q = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));

try {
    $cats = db()->query('SELECT c.*, (SELECT COUNT(*) FROM forum_threads t WHERE t.category_id = c.id) AS threads FROM forum_categories c ORDER BY sort_order, name')->fetchAll();
    $cat_by_slug = array_column($cats, null, 'slug');
    $current = $cat_by_slug[$cat] ?? null;

    $where = ['1 = 1']; $args = [];
    if ($current) { $where[] = 't.category_id = :c'; $args['c'] = $current['id']; }
    if ($view === 'unanswered') $where[] = 'NOT EXISTS (SELECT 1 FROM forum_posts p WHERE p.thread_id = t.id)';
    if ($view === 'mine') { $where[] = '(t.user_id = :me1 OR EXISTS (SELECT 1 FROM forum_posts p WHERE p.thread_id = t.id AND p.user_id = :me2))'; $args['me1'] = $args['me2'] = $uid; }
    if ($q !== '') { $where[] = '(t.title LIKE :q1 OR t.body LIKE :q2 OR EXISTS (SELECT 1 FROM forum_posts p WHERE p.thread_id = t.id AND p.body LIKE :q3))'; $args['q1'] = $args['q2'] = $args['q3'] = '%' . $q . '%'; }
    $sql_where = implode(' AND ', $where);

    $stmt = db()->prepare("SELECT COUNT(*) FROM forum_threads t WHERE $sql_where"); $stmt->execute($args);
    $total = (int)$stmt->fetchColumn(); $pages = max(1, (int)ceil($total / PER_PAGE)); $page = min($page, $pages);

    $stmt = db()->prepare("SELECT t.*, c.name AS cat_name, c.slug AS cat_slug, u.name AS author, u.avatar AS author_avatar,
            (SELECT COUNT(*) FROM forum_posts p WHERE p.thread_id = t.id) AS replies,
            (SELECT u2.name FROM forum_posts p2 LEFT JOIN users u2 ON u2.id = p2.user_id WHERE p2.thread_id = t.id ORDER BY p2.created_at DESC, p2.id DESC LIMIT 1) AS last_by
        FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id LEFT JOIN users u ON u.id = t.user_id
        WHERE $sql_where ORDER BY t.is_pinned DESC, t.last_post_at DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
    $stmt->execute($args); $threads = $stmt->fetchAll();

    $stats = db()->query("SELECT (SELECT COUNT(*) FROM forum_threads) threads, (SELECT COUNT(*) FROM forum_posts) posts,
        (SELECT COUNT(*) FROM users WHERE status = 'active') members, (SELECT COUNT(*) FROM users WHERE status = 'active' AND is_mentor = 1) mentors")->fetch();
    $new_members = db()->query("SELECT id,name,avatar,created_at FROM users WHERE status = 'active' ORDER BY created_at DESC LIMIT 5")->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$params = array_filter(['cat' => $current ? $cat : '', 'view' => $view === 'latest' ? '' : $view, 'q' => $q], fn($v) => $v !== '');
$tab = fn(string $v) => 'community.php?' . http_build_query(array_merge($params, ['view' => $v, 'page' => null]));
$page_title = 'Community';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <?php display_flash(); ?>
    <div class="page-head row">
      <div>
        <p class="kicker">Community</p>
        <h1><?= $current ? e($current['name']) : 'Discussion forum' ?></h1>
        <p><?= $current ? e($current['description']) : 'Ask questions, share what you built and help each other. Coaches and mentors read every thread.' ?></p>
      </div>
      <div class="page-actions">
        <a class="btn btn-secondary" href="members.php"><?= icon('users', 15) ?>Members</a>
        <a class="btn btn-primary" href="thread_new.php<?= $current ? '?cat=' . e($current['slug']) : '' ?>"><?= icon('plus', 15) ?>New discussion</a>
      </div>
    </div>

    <div class="split" style="grid-template-columns: 240px minmax(0, 1fr) 280px">
      <aside class="card" style="padding: 12px">
        <ul class="cat-list">
          <li><a href="community.php" class="<?= $current ? '' : 'is-active' ?>">All discussions <span class="muted"><?= (int)$stats['threads'] ?></span></a></li>
          <?php foreach ($cats as $c): ?>
            <li><a href="community.php?cat=<?= e($c['slug']) ?>" class="<?= $current && $current['id'] === $c['id'] ? 'is-active' : '' ?>"><?= e($c['name']) ?> <span class="muted"><?= (int)$c['threads'] ?></span></a></li>
          <?php endforeach; ?>
        </ul>
      </aside>

      <div>
        <nav class="tabs" aria-label="Thread lists">
          <a href="<?= e($tab('latest')) ?>" class="<?= $view === 'latest' ? 'is-active' : '' ?>">Latest</a>
          <a href="<?= e($tab('unanswered')) ?>" class="<?= $view === 'unanswered' ? 'is-active' : '' ?>">Unanswered</a>
          <a href="<?= e($tab('mine')) ?>" class="<?= $view === 'mine' ? 'is-active' : '' ?>">My discussions</a>
        </nav>
        <form class="filters" method="get" action="community.php" role="search">
          <?php if ($current): ?><input type="hidden" name="cat" value="<?= e($current['slug']) ?>"><?php endif; ?>
          <?php if ($view !== 'latest'): ?><input type="hidden" name="view" value="<?= e($view) ?>"><?php endif; ?>
          <label class="search-box"><span class="sr-only">Search discussions</span><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search questions and answers"></label>
          <button class="btn btn-primary" type="submit">Search</button>
        </form>

        <?php if ($threads): ?>
          <div class="card">
            <ul class="threads">
              <?php foreach ($threads as $t): ?>
                <li class="thread-row">
                  <?= avatar_html($t['author_avatar'], $t['author'] ?? 'Former member', 'avatar') ?>
                  <div class="thread-main">
                    <a class="thread-title" href="thread.php?id=<?= (int)$t['id'] ?>"><?= e($t['title']) ?></a>
                    <?php if ($t['is_pinned']): ?><span class="pill pill-accent"><?= icon('pin', 12) ?>Pinned</span><?php endif; ?>
                    <?php if ($t['is_solved']): ?><span class="pill pill-success"><?= icon('check', 12) ?>Solved</span><?php endif; ?>
                    <?php if ($t['is_locked']): ?><span class="pill"><?= icon('lock', 12) ?>Locked</span><?php endif; ?>
                    <p class="thread-meta">
                      <a href="community.php?cat=<?= e($t['cat_slug']) ?>"><?= e($t['cat_name']) ?></a> &middot;
                      <?= e($t['author'] ?? 'Former member') ?> &middot; <?= e(time_ago($t['created_at'])) ?>
                      <?php if ($t['last_by']): ?> &middot; last reply by <?= e($t['last_by']) ?> <?= e(time_ago($t['last_post_at'])) ?><?php endif; ?>
                    </p>
                  </div>
                  <div class="thread-stats"><div><strong><?= (int)$t['replies'] ?></strong><?= (int)$t['replies'] === 1 ? 'reply' : 'replies' ?></div><div><strong><?= (int)$t['views'] ?></strong>views</div></div>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
          <?= pager($page, $pages, $params + ($view !== 'latest' ? ['view' => $view] : [])) ?>
        <?php else: ?>
          <div class="empty"><?= icon('chat', 28) ?><h3><?= $q ? 'No discussions match your search' : 'No discussions here yet' ?></h3><p>Start one and the community will help.</p><a class="btn btn-primary btn-sm" href="thread_new.php<?= $current ? '?cat=' . e($current['slug']) : '' ?>">New discussion</a></div>
        <?php endif; ?>
      </div>

      <aside class="stack">
        <section class="card">
          <div class="card-head"><h2>Community</h2></div>
          <dl class="training-stats" style="grid-template-columns: 1fr 1fr">
            <div><dt>Members</dt><dd><?= (int)$stats['members'] ?></dd></div>
            <div><dt>Mentors</dt><dd><?= (int)$stats['mentors'] ?></dd></div>
            <div><dt>Discussions</dt><dd><?= (int)$stats['threads'] ?></dd></div>
            <div><dt>Replies</dt><dd><?= (int)$stats['posts'] ?></dd></div>
          </dl>
        </section>
        <section class="card">
          <div class="card-head"><h2>New members</h2><a class="card-link" href="members.php">See all</a></div>
          <ul class="mini-list">
            <?php foreach ($new_members as $m): ?><li><?= avatar_html($m['avatar'], $m['name'], 'avatar avatar-sm') ?><div class="mini-body"><a href="profile.php?id=<?= (int)$m['id'] ?>"><?= e($m['name']) ?></a><span>Joined <?= e(time_ago($m['created_at'])) ?></span></div></li><?php endforeach; ?>
          </ul>
        </section>
        <section class="card" style="background: var(--accent-soft); border-color: var(--accent-border)">
          <h2 style="font-size:17px">Want one-to-one help?</h2>
          <p class="muted small">Experienced members volunteer as mentors. Send a request and they will get back to you.</p>
          <a class="btn btn-primary btn-sm" href="mentorship.php">Find a mentor</a>
        </section>
      </aside>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
