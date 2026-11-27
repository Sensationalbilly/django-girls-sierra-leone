<?php
require_once __DIR__ . '/includes/admin.php';
$uid = (int)$_SESSION['user_id'];
$id = (int)($_GET['id'] ?? $_POST['resource_id'] ?? 0);
$mode = $id ? 'edit' : ((($_GET['action'] ?? '') === 'new' || ($_POST['action'] ?? '') === 'save') ? 'new' : 'list');
$errors = [];
$form = ['title' => '', 'type' => 'tutorial', 'level' => 'beginner', 'interest_id' => '', 'summary' => '', 'url' => '', 'body' => '', 'minutes' => 30, 'is_published' => 1];

function load_resource(int $id): array|false {
    $stmt = db()->prepare('SELECT * FROM resources WHERE id = :id'); $stmt->execute(['id' => $id]); return $stmt->fetch();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // A PDF bigger than post_max_size arrives with an empty $_POST.
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { flash('error', 'The file is too large to upload.'); redirect('admin_resources.php' . ($id ? '?id=' . $id : '?action=new')); }
    require_post();
    $action = (string)($_POST['action'] ?? '');
    try {
        $existing = $id ? load_resource($id) : null;
        if ($id && !$existing) { flash('error', 'That resource could not be found.'); redirect('admin_resources.php'); }
        if ($action === 'save') {
            foreach (array_keys($form) as $f) if (isset($_POST[$f]) && is_string($_POST[$f])) $form[$f] = trim($_POST[$f]);
            $form['is_published'] = empty($_POST['is_published']) ? 0 : 1;
            $form['body'] = str_replace("\r\n", "\n", $form['body']);
            if (mb_strlen($form['title']) < 3 || mb_strlen($form['title']) > 150) $errors['title'] = 'Title must be 3 to 150 characters.';
            if (!isset(RESOURCE_TYPES[$form['type']])) $errors['type'] = 'Choose a type.';
            if (!isset(LEVELS[$form['level']])) $errors['level'] = 'Choose a level.';
            if (mb_strlen($form['summary']) < 10 || mb_strlen($form['summary']) > 255) $errors['summary'] = 'Summary must be 10 to 255 characters.';
            if ($form['type'] === 'video' && !youtube_id($form['url'])) $errors['url'] = 'For a video, paste a YouTube link (youtube.com/watch?v=... or youtu.be/...).';
            elseif ($form['url'] !== '' && (!filter_var($form['url'], FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $form['url']) || strlen($form['url']) > 255)) $errors['url'] = 'Enter a full web address starting with https://';
            $minutes = (int)$form['minutes'];
            if ($minutes < 1 || $minutes > 6000) $errors['minutes'] = 'Enter a time between 1 and 6000 minutes.';
            $file = null;
            if (!$errors) { $file = store_resource_file($_FILES['file'] ?? [], $file_error); if ($file_error) $errors['file'] = $file_error; }
            $keep_file = $existing && $existing['file_name'] && empty($_POST['remove_file']);
            if (!$errors && $form['url'] === '' && trim($form['body']) === '' && !$file && !$keep_file) $errors['url'] = 'Add a link, upload a PDF or write the content below.';
            if (!$errors) {
                $data = ['t' => $form['title'], 'ty' => $form['type'], 'l' => $form['level'], 'i' => isset(all_interests()[(int)$form['interest_id']]) ? (int)$form['interest_id'] : null,
                         's' => $form['summary'], 'u' => $form['url'] ?: null, 'b' => trim($form['body']) !== '' ? $form['body'] : null, 'm' => $minutes, 'p' => $form['is_published'],
                         'f' => $file ?? ($keep_file ? $existing['file_name'] : null)];
                if ($id) {
                    db()->prepare('UPDATE resources SET title=:t,type=:ty,level=:l,interest_id=:i,summary=:s,url=:u,body=:b,minutes=:m,is_published=:p,file_name=:f WHERE id=:id')->execute($data + ['id' => $id]);
                    if ($existing['file_name'] && $existing['file_name'] !== $data['f']) delete_resource_file($existing['file_name']);
                    flash('success', 'Resource updated.');
                } else {
                    db()->prepare('INSERT INTO resources (title,type,level,interest_id,summary,url,body,minutes,is_published,file_name,created_by) VALUES (:t,:ty,:l,:i,:s,:u,:b,:m,:p,:f,:by)')->execute($data + ['by' => $uid]);
                    $id = (int)db()->lastInsertId();
                    flash('success', 'Resource added to the library.');
                }
                redirect('admin_resources.php?id=' . $id);
            }
            delete_resource_file($file);
        } elseif ($action === 'toggle') {
            db()->prepare('UPDATE resources SET is_published = 1 - is_published WHERE id = :id')->execute(['id' => $id]);
            flash('success', $existing['is_published'] ? 'Resource hidden from members.' : 'Resource published.');
            redirect(safe_back('admin_resources.php'));
        } elseif ($action === 'delete') {
            db()->prepare('DELETE FROM resources WHERE id = :id')->execute(['id' => $id]);
            delete_resource_file($existing['file_name']);
            flash('success', 'Resource deleted.'); redirect('admin_resources.php');
        }
    } catch (PDOException $ex) { $errors['form'] = 'Something went wrong while saving. Please try again.'; }
}

try {
    if ($mode === 'edit') {
        $existing = load_resource($id);
        if (!$existing) { flash('error', 'That resource could not be found.'); redirect('admin_resources.php'); }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') foreach (array_keys($form) as $f) $form[$f] = (string)($existing[$f] ?? '');
    } elseif ($mode === 'list') {
        $resources = db()->query('SELECT r.*, (SELECT COUNT(*) FROM user_resources x WHERE x.resource_id = r.id AND x.saved = 1) saves,
            (SELECT COUNT(*) FROM user_resources x WHERE x.resource_id = r.id AND x.completed_at IS NOT NULL) completions
            FROM resources r ORDER BY r.created_at DESC')->fetchAll();
    }
} catch (PDOException $ex) { db_fail(); }
$err = function (string $f) use ($errors): void { if (isset($errors[$f])) echo '<p class="field-error">' . e($errors[$f]) . '</p>'; };

if ($mode === 'list'):
    admin_start('Resources', 'Curate the learning library: links, uploaded PDFs and guides written here.', '<a class="btn btn-primary" href="admin_resources.php?action=new">' . icon('plus', 15) . 'Add resource</a>'); ?>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Resource</th><th>Topic</th><th>Level</th><th class="num">Saved</th><th class="num">Completed</th><th>Status</th><th class="num"></th></tr></thead>
      <tbody>
        <?php foreach ($resources as $r): ?>
          <tr>
            <td><strong><a href="admin_resources.php?id=<?= (int)$r['id'] ?>" style="text-decoration:none"><?= e($r['title']) ?></a></strong><br><span class="muted small"><?= e(RESOURCE_TYPES[$r['type']]) ?> &middot; <?= youtube_id($r['url']) ? 'YouTube video' : ($r['url'] ? e(parse_url($r['url'], PHP_URL_HOST) ?: 'link') : ($r['file_name'] ? 'PDF' : 'Written here')) ?></span></td>
            <td><span class="pill"><?= e(interest_name($r['interest_id'] ? (int)$r['interest_id'] : null)) ?></span></td>
            <td class="small"><?= e(LEVELS[$r['level']]) ?></td>
            <td class="num"><?= (int)$r['saves'] ?></td>
            <td class="num"><?= (int)$r['completions'] ?></td>
            <td><?= $r['is_published'] ? '<span class="pill pill-success">Published</span>' : '<span class="pill pill-warn">Hidden</span>' ?></td>
            <td><div class="actions">
              <form method="post" action="admin_resources.php"><?= admin_hidden('toggle', ['resource_id' => $r['id'], 'back' => 'admin_resources.php']) ?><button class="btn btn-secondary btn-xs" type="submit"><?= $r['is_published'] ? 'Hide' : 'Publish' ?></button></form>
              <a class="btn btn-primary btn-xs" href="admin_resources.php?id=<?= (int)$r['id'] ?>">Edit</a>
            </div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$resources): ?><tr><td colspan="7" class="muted" style="text-align:center; padding:32px">The library is empty.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php admin_end(); exit; endif;

admin_start($mode === 'new' ? 'Add resource' : 'Edit resource', 'Give each resource a link, a PDF, or written content (or a mix).',
    $mode === 'edit' ? '<a class="btn btn-secondary" href="resource.php?id=' . $id . '">' . icon('eye', 15) . 'View</a>' : ''); ?>
<a class="back-link" href="admin_resources.php">All resources</a>
<section class="card admin-form">
  <?php if (isset($errors['form'])): ?><div class="alert alert-error"><?= e($errors['form']) ?></div><?php endif; ?>
  <form method="post" action="admin_resources.php" enctype="multipart/form-data" novalidate>
    <?= admin_hidden('save', $id ? ['resource_id' => $id] : []) ?>
    <input type="hidden" name="MAX_FILE_SIZE" value="<?= RESOURCE_MAX_BYTES ?>">
    <div class="field"><label for="title">Title</label><input id="title" name="title" maxlength="150" value="<?= e($form['title']) ?>"><?php $err('title'); ?></div>
    <div class="field-row three">
      <div class="field"><label for="type">Type</label><select id="type" name="type"><?php foreach (RESOURCE_TYPES as $k => $l): ?><option value="<?= $k ?>"<?= $form['type'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="level">Level</label><select id="level" name="level"><?php foreach (LEVELS as $k => $l): ?><option value="<?= $k ?>"<?= $form['level'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="interest_id">Topic</label><select id="interest_id" name="interest_id"><option value="">General</option><?php foreach (all_interests() as $i): ?><option value="<?= (int)$i['id'] ?>"<?= (string)$form['interest_id'] === (string)$i['id'] ? ' selected' : '' ?>><?= e($i['name']) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field"><label for="summary">Summary</label><input id="summary" name="summary" maxlength="255" value="<?= e($form['summary']) ?>" placeholder="One or two sentences shown in the library"><?php $err('summary'); ?></div>
    <div class="field-row">
      <div class="field"><label for="url">Link <span class="optional">Optional</span></label><input id="url" name="url" type="url" maxlength="255" value="<?= e($form['url']) ?>" placeholder="https://"><p class="hint">For videos, paste a YouTube link: it plays on the site.</p><?php $err('url'); ?></div>
      <div class="field"><label for="minutes">Time to complete or video length (minutes)</label><input id="minutes" name="minutes" type="number" min="1" max="6000" value="<?= (int)$form['minutes'] ?>"><?php $err('minutes'); ?></div>
    </div>
    <div class="field"><label for="file">PDF file <span class="optional">Optional</span></label><input id="file" name="file" type="file" accept="application/pdf">
      <p class="hint">Up to 10 MB.<?php if ($mode === 'edit' && $existing['file_name']): ?> Current file: <a class="link" href="<?= e(resource_file_url($existing['file_name'])) ?>" target="_blank" rel="noopener">open PDF</a>. Uploading a new one replaces it.<?php endif; ?></p>
      <?php if ($mode === 'edit' && $existing['file_name']): ?><label class="check-row" style="margin-top:8px"><input type="checkbox" name="remove_file" value="1"><span class="check-box"></span><span class="check-label">Remove the current PDF</span></label><?php endif; ?>
      <?php $err('file'); ?></div>
    <div class="field"><label for="body">Content written here <span class="optional">Optional</span></label><textarea id="body" name="body" rows="10"><?= e($form['body']) ?></textarea><p class="hint">For guides and cheat sheets. Leave a blank line between paragraphs.</p></div>
    <label class="toggle-row"><input type="checkbox" name="is_published" value="1"<?= $form['is_published'] ? ' checked' : '' ?>><span><span class="check-label">Published</span><span class="check-hint">Untick to hide it from members while you work on it.</span></span></label>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><?= $mode === 'new' ? 'Add to library' : 'Save changes' ?></button><a class="btn btn-ghost" href="admin_resources.php">Cancel</a></div>
  </form>
  <?php if ($mode === 'edit'): ?>
    <form method="post" action="admin_resources.php" data-confirm="Delete this resource? Members' saved and completed records for it will be removed." style="margin-top:20px; padding-top:18px; border-top:1px solid var(--border)"><?= admin_hidden('delete', ['resource_id' => $id]) ?><button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 14) ?>Delete resource</button></form>
  <?php endif; ?>
</section>
<?php admin_end(); ?>
