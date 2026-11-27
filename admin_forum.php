<?php
require_once __DIR__ . '/includes/admin.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    $action = (string)($_POST['action'] ?? '');
    try {
        if (in_array($action, ['pin', 'lock'], true)) {
            $col = $action === 'pin' ? 'is_pinned' : 'is_locked';
            db()->prepare("UPDATE forum_threads SET $col = 1 - $col WHERE id = :id")->execute(['id' => (int)$_POST['thread_id']]);
            flash('success', 'Discussion updated.');
        } elseif ($action === 'delete_thread') {
            db()->prepare('DELETE FROM forum_threads WHERE id = :id')->execute(['id' => (int)$_POST['thread_id']]);
            flash('success', 'Discussion deleted.');
        } elseif ($action === 'delete_post') {
            db()->prepare('DELETE FROM forum_posts WHERE id = :id')->execute(['id' => (int)$_POST['post_id']]);
            flash('success', 'Reply deleted.');
        } elseif ($action === 'save_category') {
            $name = trim((string)($_POST['name'] ?? '')); $desc = trim((string)($_POST['description'] ?? ''));
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
            if (mb_strlen($name) < 3 || mb_strlen($name) > 60 || mb_strlen($desc) < 5 || mb_strlen($desc) > 160 || $slug === '') flash('error', 'Give the category a name (3 to 60 characters) and a short description (5 to 160).');
            else {
                $cid = (int)($_POST['category_id'] ?? 0);
                if ($cid) db()->prepare('UPDATE forum_categories SET name = :n, description = :d WHERE id = :id')->execute(['n' => $name, 'd' => $desc, 'id' => $cid]);
                else db()->prepare('INSERT INTO forum_categories (slug, name, description, sort_order) VALUES (:s, :n, :d, (SELECT next_sort FROM (SELECT COALESCE(MAX(sort_order), 0) + 1 AS next_sort FROM forum_categories) AS x))')->execute(['s' => $slug, 'n' => $name, 'd' => $desc]);
                flash('success', $cid ? 'Category updated.' : 'Category added.');
            }
        } elseif ($action === 'delete_category') {
            $stmt = db()->prepare('SELECT COUNT(*) FROM forum_threads WHERE category_id = :id'); $stmt->execute(['id' => (int)$_POST['category_id']]);
            if ((int)$stmt->fetchColumn()) flash('error', 'Move or delete the discussions in this category first.');
            else { db()->prepare('DELETE FROM forum_categories WHERE id = :id')->execute(['id' => (int)$_POST['category_id']]); flash('success', 'Category deleted.'); }
        }
    } catch (PDOException $ex) { flash('error', $ex->getCode() === '23000' ? 'A category with that name already exists.' : 'Something went wrong. Please try again.'); }
    redirect(safe_back('admin_forum.php'));
}

try {
    $threads = db()->query('SELECT t.*, c.name AS cat_name, u.name AS author, (SELECT COUNT(*) FROM forum_posts p WHERE p.thread_id = t.id) AS replies
        FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id LEFT JOIN users u ON u.id = t.user_id ORDER BY t.last_post_at DESC LIMIT 50')->fetchAll();
    $replies = db()->query('SELECT p.id, p.body, p.created_at, p.thread_id, t.title, u.name FROM forum_posts p JOIN forum_threads t ON t.id = p.thread_id LEFT JOIN users u ON u.id = p.user_id ORDER BY p.created_at DESC LIMIT 10')->fetchAll();
    $cats = db()->query('SELECT c.*, (SELECT COUNT(*) FROM forum_threads t WHERE t.category_id = c.id) AS threads FROM forum_categories c ORDER BY sort_order, name')->fetchAll();
} catch (PDOException $ex) { db_fail(); }

admin_start('Forum', 'Moderate discussions and organise forum categories.', '<a class="btn btn-secondary" href="community.php">' . icon('eye', 15) . 'Open forum</a>');
$back = 'admin_forum.php';
?>
<section style="margin-bottom: 20px">
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Discussion</th><th>Category</th><th class="num">Replies</th><th class="num">Views</th><th>Last activity</th><th class="num">Moderate</th></tr></thead>
      <tbody>
        <?php foreach ($threads as $t): ?>
          <tr>
            <td><strong><a href="thread.php?id=<?= (int)$t['id'] ?>" style="text-decoration:none"><?= e($t['title']) ?></a></strong>
              <?php if ($t['is_pinned']): ?><span class="pill pill-accent">Pinned</span><?php endif; ?><?php if ($t['is_locked']): ?><span class="pill">Locked</span><?php endif; ?><?php if ($t['is_solved']): ?><span class="pill pill-success">Solved</span><?php endif; ?>
              <br><span class="muted small">by <?= e($t['author'] ?? 'Former member') ?></span></td>
            <td class="small"><?= e($t['cat_name']) ?></td>
            <td class="num"><?= (int)$t['replies'] ?><?= (int)$t['replies'] === 0 ? ' <span class="pill pill-warn">Unanswered</span>' : '' ?></td>
            <td class="num"><?= (int)$t['views'] ?></td>
            <td class="small muted"><?= e(time_ago($t['last_post_at'])) ?></td>
            <td><div class="actions">
              <form method="post" action="admin_forum.php"><?= admin_hidden('pin', ['thread_id' => $t['id'], 'back' => $back]) ?><button class="btn btn-secondary btn-xs" type="submit"><?= $t['is_pinned'] ? 'Unpin' : 'Pin' ?></button></form>
              <form method="post" action="admin_forum.php"><?= admin_hidden('lock', ['thread_id' => $t['id'], 'back' => $back]) ?><button class="btn btn-secondary btn-xs" type="submit"><?= $t['is_locked'] ? 'Unlock' : 'Lock' ?></button></form>
              <form method="post" action="admin_forum.php" data-confirm="Delete this discussion and its replies?"><?= admin_hidden('delete_thread', ['thread_id' => $t['id'], 'back' => $back]) ?><button class="btn btn-danger btn-xs" type="submit" aria-label="Delete discussion"><?= icon('trash', 14) ?></button></form>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$threads): ?><tr><td colspan="6" class="muted" style="text-align:center; padding:32px">No discussions yet.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>

<div class="split" style="grid-template-columns: minmax(0, 1fr) minmax(0, 1fr)">
  <section class="card">
    <div class="card-head"><h2>Latest replies</h2></div>
    <ul class="activity-feed">
      <?php foreach ($replies as $r): ?>
        <li><span class="feed-icon"><?= icon('chat', 15) ?></span><div style="flex:1; min-width:0"><strong><?= e($r['name'] ?? 'Former member') ?></strong> in <a href="thread.php?id=<?= (int)$r['thread_id'] ?>#post-<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a>
          <p class="small" style="margin:4px 0 0; color: var(--text-2)"><?= e(mb_strimwidth($r['body'], 0, 140, '...')) ?></p><time><?= e(time_ago($r['created_at'])) ?></time></div>
          <form method="post" action="admin_forum.php" data-confirm="Delete this reply?"><?= admin_hidden('delete_post', ['post_id' => $r['id'], 'back' => $back]) ?><button class="btn btn-danger btn-xs" type="submit" aria-label="Delete reply"><?= icon('trash', 14) ?></button></form></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <section class="card">
    <div class="card-head"><h2>Categories</h2></div>
    <ul class="mini-list">
      <?php foreach ($cats as $c): ?>
        <li><div class="mini-body"><a href="community.php?cat=<?= e($c['slug']) ?>"><?= e($c['name']) ?></a><span><?= e($c['description']) ?> &middot; <?= plural((int)$c['threads'], 'discussion') ?></span></div>
          <?php if (!(int)$c['threads']): ?><form method="post" action="admin_forum.php" data-confirm="Delete this category?"><?= admin_hidden('delete_category', ['category_id' => $c['id'], 'back' => $back]) ?><button class="btn btn-danger btn-xs" type="submit" aria-label="Delete category"><?= icon('trash', 14) ?></button></form><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
    <form method="post" action="admin_forum.php" style="margin-top:18px; padding-top:16px; border-top:1px solid var(--border)">
      <?= admin_hidden('save_category', ['back' => $back]) ?>
      <h3 style="font-size:15px">Add a category</h3>
      <div class="field"><label for="cat-name">Name</label><input id="cat-name" name="name" maxlength="60" required></div>
      <div class="field"><label for="cat-desc">Description</label><input id="cat-desc" name="description" maxlength="160" required></div>
      <button class="btn btn-primary btn-sm" type="submit"><?= icon('plus', 14) ?>Add category</button>
    </form>
  </section>
</div>
<?php admin_end(); ?>
