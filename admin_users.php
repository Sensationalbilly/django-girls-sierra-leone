<?php
require_once __DIR__ . '/includes/admin.php';
$self = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    $id = (int)($_POST['user_id'] ?? 0);
    $back = safe_back('admin_users.php');
    $action = (string)($_POST['action'] ?? '');
    try {
        $stmt = db()->prepare('SELECT id, name, role, status, is_mentor, avatar FROM users WHERE id = :id');
        $stmt->execute(['id' => $id]); $u = $stmt->fetch();
        if (!$u) { flash('error', 'That member could not be found.'); redirect($back); }
        if ($id === $self && in_array($action, ['role', 'status', 'delete'], true)) { flash('error', 'You cannot change your own role, status or account from the admin panel.'); redirect($back); }
        switch ($action) {
            case 'role':
                $role = $_POST['role'] === 'admin' ? 'admin' : 'member';
                db()->prepare('UPDATE users SET role = :r WHERE id = :id')->execute(['r' => $role, 'id' => $id]);
                notify($id, 'shield', $role === 'admin' ? 'You are now an administrator of the platform.' : 'Your administrator access has been removed.', 'dashboard.php');
                flash('success', $u['name'] . ' is now ' . ($role === 'admin' ? 'an administrator.' : 'a member.'));
                break;
            case 'mentor':
                db()->prepare('UPDATE users SET is_mentor = 1 - is_mentor WHERE id = :id')->execute(['id' => $id]);
                flash('success', $u['is_mentor'] ? $u['name'] . ' is no longer listed as a mentor.' : $u['name'] . ' is now listed as a mentor.');
                break;
            case 'status':
                $suspend = $u['status'] === 'active';
                db()->prepare('UPDATE users SET status = :s WHERE id = :id')->execute(['s' => $suspend ? 'suspended' : 'active', 'id' => $id]);
                if ($suspend) db()->prepare('DELETE FROM remember_tokens WHERE user_id = :id')->execute(['id' => $id]); // signs them out everywhere
                flash('success', $suspend ? $u['name'] . ' has been suspended and signed out.' : $u['name'] . ' can sign in again.');
                break;
            case 'verify':
                db()->prepare('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP, verify_token = NULL WHERE id = :id AND email_verified_at IS NULL')->execute(['id' => $id]);
                flash('success', $u['name'] . "'s email has been marked as confirmed. They can sign in now.");
                break;
            case 'delete':
                db()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
                delete_avatar($u['avatar']);
                flash('success', $u['name'] . "'s account has been deleted.");
                break;
            default: flash('error', 'Unknown action.');
        }
    } catch (PDOException $ex) { flash('error', 'Something went wrong. Please try again.'); }
    redirect($back);
}

const PER_PAGE = 20;
$q = trim((string)($_GET['q'] ?? ''));
$role = (string)($_GET['role'] ?? '');
$status = (string)($_GET['status'] ?? '');
$sort = (string)($_GET['sort'] ?? 'newest');
$page = max(1, (int)($_GET['page'] ?? 1));
$sorts = ['newest' => 'u.created_at DESC', 'oldest' => 'u.created_at ASC', 'name' => 'u.name ASC', 'active' => 'last_login IS NULL, last_login DESC', 'progress' => 'chapters DESC, u.name'];
try {
    $where = ['1 = 1']; $args = [];
    if ($q !== '') { $where[] = '(u.name LIKE :q1 OR u.email LIKE :q2)'; $args['q1'] = $args['q2'] = '%' . $q . '%'; }
    if (in_array($role, ['admin', 'member'], true)) { $where[] = 'u.role = :role'; $args['role'] = $role; }
    if ($role === 'mentor') $where[] = 'u.is_mentor = 1';
    if (in_array($status, ['active', 'suspended'], true)) { $where[] = 'u.status = :st'; $args['st'] = $status; }
    if ($status === 'unconfirmed') $where[] = 'u.email_verified_at IS NULL';
    $w = implode(' AND ', $where);
    $stmt = db()->prepare("SELECT COUNT(*) FROM users u WHERE $w"); $stmt->execute($args);
    $total = (int)$stmt->fetchColumn(); $pages = max(1, (int)ceil($total / PER_PAGE)); $page = min($page, $pages);
    $stmt = db()->prepare("SELECT u.id,u.name,u.email,u.email_verified_at,u.avatar,u.role,u.status,u.is_mentor,u.skill_level,u.created_at,
            (SELECT MAX(created_at) FROM login_events l WHERE l.user_id = u.id) AS last_login,
            (SELECT COUNT(*) FROM chapter_progress c WHERE c.user_id = u.id) AS chapters,
            (SELECT COUNT(*) FROM event_registrations r WHERE r.user_id = u.id AND r.status = 'attended') AS attended,
            (SELECT COUNT(*) FROM forum_threads t WHERE t.user_id = u.id) + (SELECT COUNT(*) FROM forum_posts p WHERE p.user_id = u.id) AS posts
        FROM users u WHERE $w ORDER BY " . ($sorts[$sort] ?? $sorts['newest']) . ' LIMIT ' . PER_PAGE . ' OFFSET ' . (($page - 1) * PER_PAGE));
    $stmt->execute($args); $users = $stmt->fetchAll();
} catch (PDOException $ex) { db_fail(); }

$params = array_filter(['q' => $q, 'role' => $role, 'status' => $status, 'sort' => $sort === 'newest' ? '' : $sort, 'page' => $page > 1 ? $page : ''], fn($v) => $v !== '');
$back = 'admin_users.php' . ($params ? '?' . http_build_query($params) : '');
admin_start('Members', 'Search members, manage roles and mentors, and suspend or remove accounts.',
    '<a class="btn btn-secondary" href="admin_reports.php?export=members">' . icon('download', 15) . 'Export CSV</a>');
?>
<form class="filters" method="get" action="admin_users.php" role="search">
  <label class="search-box"><span class="sr-only">Search</span><?= icon('search') ?><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name or email"></label>
  <label><span class="sr-only">Role</span><select name="role"><option value="">All roles</option><option value="member"<?= $role === 'member' ? ' selected' : '' ?>>Members</option><option value="mentor"<?= $role === 'mentor' ? ' selected' : '' ?>>Mentors</option><option value="admin"<?= $role === 'admin' ? ' selected' : '' ?>>Administrators</option></select></label>
  <label><span class="sr-only">Status</span><select name="status"><option value="">Any status</option><option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Active</option><option value="suspended"<?= $status === 'suspended' ? ' selected' : '' ?>>Suspended</option><option value="unconfirmed"<?= $status === 'unconfirmed' ? ' selected' : '' ?>>Email not confirmed</option></select></label>
  <label><span class="sr-only">Sort</span><select name="sort"><?php foreach (['newest' => 'Newest first', 'oldest' => 'Oldest first', 'name' => 'Name A to Z', 'active' => 'Recently active', 'progress' => 'Most chapters'] as $k => $l): ?><option value="<?= $k ?>"<?= $sort === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
  <button class="btn btn-primary" type="submit">Apply</button>
  <?php if ($q || $role || $status || $sort !== 'newest'): ?><a class="btn btn-ghost" href="admin_users.php">Clear</a><?php endif; ?>
</form>
<p class="result-note"><?= plural($total, 'account') ?></p>

<div class="table-wrap">
  <table class="table">
    <thead><tr><th>Member</th><th>Role</th><th>Status</th><th>Activity</th><th>Last sign-in</th><th class="num">Actions</th></tr></thead>
    <tbody>
      <?php foreach ($users as $u): $is_self = (int)$u['id'] === $self; ?>
        <tr>
          <td><div class="who"><?= avatar_html($u['avatar'], $u['name'], 'avatar avatar-sm') ?><div><strong><a href="profile.php?id=<?= (int)$u['id'] ?>" style="text-decoration:none"><?= e($u['name']) ?></a><?= $is_self ? ' <span class="muted">(you)</span>' : '' ?></strong><span><?= e($u['email']) ?> &middot; joined <?= e(fmt_date($u['created_at'])) ?></span></div></div></td>
          <td>
            <?php if ($is_self): ?><span class="pill pill-accent">Admin</span>
            <?php else: ?>
              <form method="post" action="admin_users.php"><?= admin_hidden('role', ['user_id' => $u['id'], 'back' => $back]) ?>
                <label class="sr-only" for="role-<?= (int)$u['id'] ?>">Role for <?= e($u['name']) ?></label>
                <select class="select" id="role-<?= (int)$u['id'] ?>" name="role" onchange="this.form.requestSubmit()"><option value="member"<?= $u['role'] === 'member' ? ' selected' : '' ?>>Member</option><option value="admin"<?= $u['role'] === 'admin' ? ' selected' : '' ?>>Admin</option></select>
                <noscript><button class="btn btn-secondary btn-xs" type="submit">Save</button></noscript>
              </form>
            <?php endif; ?>
            <?php if ($u['is_mentor']): ?><span class="pill pill-success" style="margin-top:4px">Mentor</span><?php endif; ?>
          </td>
          <td><?= $u['status'] === 'active' ? '<span class="pill pill-success">Active</span>' : '<span class="pill pill-danger">Suspended</span>' ?>
            <?php if ($u['email_verified_at'] === null): ?><br><span class="pill pill-warn" title="Has not clicked the link in the confirmation email">Email not confirmed</span><?php endif; ?></td>
          <td class="small" style="white-space:nowrap"><?= (int)$u['chapters'] ?>/<?= count(chapters()) ?> chapters<br><span class="muted"><?= plural((int)$u['attended'], 'event') ?> &middot; <?= plural((int)$u['posts'], 'post') ?></span></td>
          <td class="muted small"><?= $u['last_login'] ? e(time_ago($u['last_login'])) : 'Never' ?></td>
          <td>
            <div class="actions">
              <?php if ($u['email_verified_at'] === null): ?><form method="post" action="admin_users.php"><?= admin_hidden('verify', ['user_id' => $u['id'], 'back' => $back]) ?><button class="btn btn-secondary btn-xs" type="submit" title="Use this if their email never arrived">Confirm email</button></form><?php endif; ?>
              <form method="post" action="admin_users.php"><?= admin_hidden('mentor', ['user_id' => $u['id'], 'back' => $back]) ?><button class="btn btn-secondary btn-xs" type="submit" title="<?= $u['is_mentor'] ? 'Remove from mentor list' : 'List as a mentor' ?>"><?= $u['is_mentor'] ? 'Remove mentor' : 'Make mentor (skip test)' ?></button></form>
              <?php if (!$is_self): ?>
                <form method="post" action="admin_users.php"<?= $u['status'] === 'active' ? ' data-confirm="Suspend ' . e($u['name']) . '? They will be signed out and cannot sign in until you reactivate them."' : '' ?>><?= admin_hidden('status', ['user_id' => $u['id'], 'back' => $back]) ?><button class="btn btn-secondary btn-xs" type="submit"><?= $u['status'] === 'active' ? 'Suspend' : 'Reactivate' ?></button></form>
                <form method="post" action="admin_users.php" data-confirm="Permanently delete <?= e($u['name']) ?> and all their data? This cannot be undone."><?= admin_hidden('delete', ['user_id' => $u['id'], 'back' => $back]) ?><button class="btn btn-danger btn-xs" type="submit" aria-label="Delete <?= e($u['name']) ?>"><?= icon('trash', 14) ?></button></form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$users): ?><tr><td colspan="6" class="muted" style="text-align:center; padding:32px">No accounts match these filters.</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
<?= pager($page, $pages, array_diff_key($params, ['page' => 1])) ?>
<?php admin_end(); ?>
