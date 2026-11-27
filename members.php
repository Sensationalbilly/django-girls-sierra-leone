<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
const PER_PAGE = 12;
$q = trim((string)($_GET['q'] ?? ''));
$interest = (string)($_GET['interest'] ?? '');
$level = (string)($_GET['level'] ?? '');
$mentors_only = !empty($_GET['mentors']);
$page = max(1, (int)($_GET['page'] ?? 1));

try {
    $slugs = array_column(all_interests(), 'id', 'slug');
    $where = ["u.status = 'active'"]; $args = [];
    if ($q !== '') { $where[] = '(u.name LIKE :q1 OR u.bio LIKE :q2 OR u.location LIKE :q3)'; $args['q1'] = $args['q2'] = $args['q3'] = '%' . $q . '%'; }
    if (isset($slugs[$interest])) { $where[] = 'EXISTS (SELECT 1 FROM user_interests ui WHERE ui.user_id = u.id AND ui.interest_id = :i)'; $args['i'] = $slugs[$interest]; }
    if (isset(LEVELS[$level])) { $where[] = 'u.skill_level = :lvl'; $args['lvl'] = $level; }
    if ($mentors_only) $where[] = 'u.is_mentor = 1';
    $sql_where = implode(' AND ', $where);

    $stmt = db()->prepare("SELECT COUNT(*) FROM users u WHERE $sql_where"); $stmt->execute($args);
    $total = (int)$stmt->fetchColumn();
    $pages = max(1, (int)ceil($total / PER_PAGE)); $page = min($page, $pages);

    $stmt = db()->prepare("SELECT u.id,u.name,u.avatar,u.role,u.bio,u.location,u.skill_level,u.is_mentor,u.created_at,
            (SELECT COUNT(*) FROM chapter_progress c WHERE c.user_id = u.id) AS chapters,
            (SELECT COUNT(*) FROM event_registrations r WHERE r.user_id = u.id AND r.status = 'attended') AS attended
        FROM users u WHERE $sql_where ORDER BY u.is_mentor DESC, u.created_at DESC LIMIT " . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
    $stmt->execute($args); $members = $stmt->fetchAll();

    $ids = array_map(fn($m) => (int)$m['id'], $members);
    $member_interests = [];
    if ($ids) {
        $rows = db()->query('SELECT user_id, interest_id FROM user_interests WHERE user_id IN (' . implode(',', $ids) . ')')->fetchAll();
        foreach ($rows as $r) $member_interests[(int)$r['user_id']][] = (int)$r['interest_id'];
    }
} catch (PDOException $ex) { db_fail(); }

$params = array_filter(['q' => $q, 'interest' => $interest, 'level' => $level, 'mentors' => $mentors_only ? 1 : null], fn($v) => $v !== null && $v !== '');
$page_title = 'Members';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container">
    <div class="page-head row">
      <div>
        <p class="kicker">Community</p>
        <h1>Members directory</h1>
        <p>Find people learning the same things as you, or an experienced member to mentor you.</p>
      </div>
      <div class="page-actions"><a class="btn btn-secondary" href="community.php"><?= icon('chat', 15) ?>Forum</a><a class="btn btn-primary" href="mentorship.php"><?= icon('users', 15) ?>Find a mentor</a></div>
    </div>

    <form class="filters" method="get" action="members.php" role="search">
      <label class="search-box"><span class="sr-only">Search members</span><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by name, town or bio"></label>
      <label><span class="sr-only">Interest</span><select name="interest"><option value="">All interests</option><?php foreach (all_interests() as $i): ?><option value="<?= e($i['slug']) ?>"<?= $interest === $i['slug'] ? ' selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></label>
      <label><span class="sr-only">Experience</span><select name="level"><option value="">Any experience</option><?php foreach (LEVELS as $k => $l): ?><option value="<?= e($k) ?>"<?= $level === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
      <label class="check-row" style="margin:0 6px"><input type="checkbox" name="mentors" value="1"<?= $mentors_only ? ' checked' : '' ?>><span class="check-box"></span><span class="check-label">Mentors only</span></label>
      <button class="btn btn-primary" type="submit">Filter</button>
      <?php if ($params): ?><a class="btn btn-ghost" href="members.php">Clear</a><?php endif; ?>
    </form>
    <p class="result-note"><?= plural($total, 'member') ?></p>

    <?php if ($members): ?>
      <div class="card-grid">
        <?php foreach ($members as $i => $m): ?>
          <article class="card lift member-card hero-in" style="--d: <?= min($i, 8) * 40 ?>ms">
            <div class="member-top">
              <?= avatar_html($m['avatar'], $m['name'], 'avatar avatar-lg') ?>
              <div>
                <h3><a href="profile.php?id=<?= (int)$m['id'] ?>"><?= e($m['name']) ?></a></h3>
                <p><?= e(LEVELS[$m['skill_level']]) ?><?= $m['location'] ? ' &middot; ' . e($m['location']) : '' ?></p>
              </div>
            </div>
            <div class="chips">
              <?php if ($m['role'] === 'admin'): ?><span class="pill pill-accent"><?= icon('shield', 12) ?>Organiser</span><?php endif; ?>
              <?php if ($m['is_mentor']): ?><span class="pill pill-success"><?= icon('star', 12) ?>Mentor</span><?php endif; ?>
              <?php foreach (array_slice($member_interests[(int)$m['id']] ?? [], 0, 3) as $iid): ?><span class="pill"><?= e(interest_name($iid)) ?></span><?php endforeach; ?>
            </div>
            <?php if ($m['bio']): ?><p class="bio"><?= e($m['bio']) ?></p><?php endif; ?>
            <div class="member-foot">
              <span><?= (int)$m['chapters'] ?>/<?= count(chapters()) ?> chapters &middot; <?= plural((int)$m['attended'], 'event') ?></span>
              <a class="card-link" href="profile.php?id=<?= (int)$m['id'] ?>">View profile</a>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <?= pager($page, $pages, $params) ?>
    <?php else: ?>
      <div class="empty"><?= icon('users', 28) ?><h3>No members found</h3><p>Try a different search or clear the filters.</p><a class="btn btn-secondary btn-sm" href="members.php">Clear filters</a></div>
    <?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
