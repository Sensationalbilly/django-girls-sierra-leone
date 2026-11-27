<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$uid = (int)$_SESSION['user_id'];
$id = (int)($_GET['id'] ?? 0);
try {
    $stmt = db()->prepare('SELECT t.*, c.name AS cat_name, c.slug AS cat_slug, u.id AS author_id, u.name AS author, u.avatar AS author_avatar, u.role AS author_role, u.is_mentor AS author_mentor
        FROM forum_threads t JOIN forum_categories c ON c.id = t.category_id LEFT JOIN users u ON u.id = t.user_id WHERE t.id = :id');
    $stmt->execute(['id' => $id]); $t = $stmt->fetch();
    if (!$t) { http_response_code(404); flash('error', 'That discussion could not be found.'); redirect('community.php'); }
    if ((int)$t['author_id'] !== $uid) {
        // Count one view per member per session.
        $seen = $_SESSION['seen_threads'] ?? [];
        if (!in_array($id, $seen, true)) { db()->prepare('UPDATE forum_threads SET views = views + 1 WHERE id = :id')->execute(['id' => $id]); $_SESSION['seen_threads'] = array_slice(array_merge($seen, [$id]), -200); $t['views']++; }
    }
    $stmt = db()->prepare('SELECT p.*, u.id AS author_id, u.name AS author, u.avatar AS author_avatar, u.role AS author_role, u.is_mentor AS author_mentor
        FROM forum_posts p LEFT JOIN users u ON u.id = p.user_id WHERE p.thread_id = :id ORDER BY p.created_at, p.id');
    $stmt->execute(['id' => $id]); $posts = $stmt->fetchAll();
    $stmt = db()->prepare('SELECT id, title FROM forum_threads WHERE category_id = :c AND id <> :id ORDER BY last_post_at DESC LIMIT 5');
    $stmt->execute(['c' => $t['category_id'], 'id' => $id]); $related = $stmt->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$is_owner = (int)$t['author_id'] === $uid;
$admin = is_admin();
$back = 'thread.php?id=' . $id;
$hidden = fn(string $action, array $extra = []) => '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '"><input type="hidden" name="thread_id" value="' . $id . '"><input type="hidden" name="action" value="' . $action . '">'
    . implode('', array_map(fn($k, $v) => '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">', array_keys($extra), $extra));
$badges = function (array $row): string {
    $out = '';
    if (($row['author_role'] ?? '') === 'admin') $out .= '<span class="pill pill-accent">Organiser</span>';
    if (!empty($row['author_mentor'])) $out .= '<span class="pill pill-success">Mentor</span>';
    return $out;
};
$page_title = $t['title'];
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <a class="back-link" href="community.php?cat=<?= e($t['cat_slug']) ?>"><?= e($t['cat_name']) ?></a>
    <?php display_flash(); ?>
    <div class="split">
      <div class="stack">
        <article class="card hero-in">
          <div class="chips" style="margin-bottom:8px">
            <?php if ($t['is_pinned']): ?><span class="pill pill-accent"><?= icon('pin', 12) ?>Pinned</span><?php endif; ?>
            <?php if ($t['is_solved']): ?><span class="pill pill-success"><?= icon('check', 12) ?>Solved</span><?php endif; ?>
            <?php if ($t['is_locked']): ?><span class="pill"><?= icon('lock', 12) ?>Locked</span><?php endif; ?>
          </div>
          <h1 style="font-size: clamp(22px, 3vw, 28px); margin-bottom: 18px"><?= e($t['title']) ?></h1>

          <?php if ($admin): ?>
            <div class="mod-bar">
              <strong style="margin-right:4px"><?= icon('shield', 14) ?></strong>Moderation:
              <form method="post" action="forum_action.php"><?= $hidden('pin') ?><button class="btn btn-secondary btn-xs" type="submit"><?= $t['is_pinned'] ? 'Unpin' : 'Pin' ?></button></form>
              <form method="post" action="forum_action.php"><?= $hidden('lock') ?><button class="btn btn-secondary btn-xs" type="submit"><?= $t['is_locked'] ? 'Unlock' : 'Lock' ?></button></form>
              <form method="post" action="forum_action.php" data-confirm="Delete this whole discussion and all its replies?"><?= $hidden('delete_thread') ?><button class="btn btn-danger btn-xs" type="submit">Delete discussion</button></form>
            </div>
          <?php endif; ?>

          <div class="post is-op">
            <?= avatar_html($t['author_avatar'], $t['author'] ?? 'Former member', 'avatar avatar-lg') ?>
            <div>
              <div class="post-head"><?php if ($t['author_id']): ?><a href="profile.php?id=<?= (int)$t['author_id'] ?>"><?= e($t['author']) ?></a><?php else: ?><strong>Former member</strong><?php endif; ?><?= $badges($t) ?><time datetime="<?= e(date('c', strtotime($t['created_at']))) ?>"><?= e(time_ago($t['created_at'])) ?></time></div>
              <div class="post-body"><?= format_text($t['body']) ?></div>
              <?php if ($is_owner && !$admin): ?>
                <div class="post-tools"><form method="post" action="forum_action.php" data-confirm="Delete your discussion and all its replies?"><?= $hidden('delete_thread') ?><button type="submit">Delete</button></form></div>
              <?php endif; ?>
            </div>
          </div>

          <h2 style="font-size:16px; margin: 6px 0 0; padding-top: 18px; border-top: 1px solid var(--border)"><?= plural(count($posts), 'reply', 'replies') ?></h2>
          <?php foreach ($posts as $p): ?>
            <div class="post" id="post-<?= (int)$p['id'] ?>">
              <?= avatar_html($p['author_avatar'], $p['author'] ?? 'Former member', 'avatar avatar-lg') ?>
              <div>
                <div class="post-head"><?php if ($p['author_id']): ?><a href="profile.php?id=<?= (int)$p['author_id'] ?>"><?= e($p['author']) ?></a><?php else: ?><strong>Former member</strong><?php endif; ?><?= $badges($p) ?><time datetime="<?= e(date('c', strtotime($p['created_at']))) ?>"><?= e(time_ago($p['created_at'])) ?></time></div>
                <div class="post-body"><?= format_text($p['body']) ?></div>
                <?php if ($admin || (int)$p['author_id'] === $uid): ?>
                  <div class="post-tools"><form method="post" action="forum_action.php" data-confirm="Delete this reply?"><?= $hidden('delete_post', ['post_id' => (int)$p['id']]) ?><button type="submit">Delete</button></form></div>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </article>

        <?php if ($t['is_locked'] && !$admin): ?>
          <div class="locked-note"><?= icon('lock', 16) ?>This discussion is locked, so new replies are closed.</div>
        <?php else: ?>
          <section class="card hero-in" id="reply" style="--d: 80ms">
            <div class="card-head"><h2>Your reply</h2></div>
            <form method="post" action="forum_action.php">
              <?= $hidden('reply') ?>
              <div class="field"><label class="sr-only" for="body">Reply</label><textarea id="body" name="body" rows="5" maxlength="5000" data-counter="#reply-count" placeholder="Share an answer, a tip or a follow-up question" required></textarea><p class="hint" id="reply-count"></p></div>
              <button class="btn btn-primary" type="submit"><?= icon('chat', 15) ?>Post reply</button>
            </form>
          </section>
        <?php endif; ?>
      </div>

      <aside class="stack">
        <section class="card">
          <ul class="facts">
            <li><?= icon('chat', 18) ?><div><strong><?= plural(count($posts), 'reply', 'replies') ?></strong><span>Last activity <?= e(time_ago($t['last_post_at'])) ?></span></div></li>
            <li><?= icon('eye', 18) ?><div><strong><?= plural((int)$t['views'], 'view') ?></strong><span>Started <?= e(fmt_date($t['created_at'])) ?></span></div></li>
          </ul>
          <?php if ($is_owner || $admin): ?>
            <form method="post" action="forum_action.php" style="margin-top:16px"><?= $hidden('solve') ?><button class="btn <?= $t['is_solved'] ? 'btn-secondary' : 'btn-success' ?> btn-sm btn-wide" type="submit"><?= icon('check', 15) ?><?= $t['is_solved'] ? 'Mark as not solved' : 'Mark as solved' ?></button></form>
            <p class="hint">Marking a question solved helps others find answers.</p>
          <?php endif; ?>
        </section>
        <?php if ($related): ?>
          <section class="card"><div class="card-head"><h2>More in <?= e($t['cat_name']) ?></h2></div>
            <ul class="mini-list"><?php foreach ($related as $r): ?><li><span class="feed-icon"><?= icon('chat', 15) ?></span><div class="mini-body"><a href="thread.php?id=<?= (int)$r['id'] ?>"><?= e($r['title']) ?></a></div></li><?php endforeach; ?></ul>
          </section>
        <?php endif; ?>
      </aside>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
