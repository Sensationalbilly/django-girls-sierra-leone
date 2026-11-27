<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$uid = (int)$_SESSION['user_id'];
$errors = []; $title = ''; $body = '';
try { $cats = db()->query('SELECT id, slug, name, description FROM forum_categories ORDER BY sort_order, name')->fetchAll(); }
catch (PDOException $ex) { db_fail(); }
$by_slug = array_column($cats, 'id', 'slug');
$category = $by_slug[(string)($_GET['cat'] ?? '')] ?? (int)$cats[0]['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim((string)($_POST['title'] ?? ''));
    $body = trim(str_replace("\r\n", "\n", (string)($_POST['body'] ?? '')));
    $category = (int)($_POST['category_id'] ?? 0);
    if (!csrf_ok()) $errors['form'] = 'Your form expired. Please try again.';
    if (!in_array($category, array_map('intval', array_column($cats, 'id')), true)) $errors['category_id'] = 'Choose a category.';
    if (mb_strlen($title) < 8 || mb_strlen($title) > 150) $errors['title'] = 'Write a title of 8 to 150 characters that sums up your question.';
    if (mb_strlen($body) < 20 || mb_strlen($body) > 10000) $errors['body'] = 'Add some detail: between 20 and 10,000 characters.';
    if (!$errors) {
        try {
            // Simple flood protection: at most 5 new discussions per member per hour.
            $stmt = db()->prepare('SELECT COUNT(*) FROM forum_threads WHERE user_id = :u AND created_at > NOW() - INTERVAL 1 HOUR');
            $stmt->execute(['u' => $uid]);
            if ((int)$stmt->fetchColumn() >= 5) $errors['form'] = 'You have started several discussions in the last hour. Please wait a little before posting again.';
            else {
                db()->prepare('INSERT INTO forum_threads (category_id, user_id, title, body) VALUES (:c, :u, :t, :b)')
                    ->execute(['c' => $category, 'u' => $uid, 't' => $title, 'b' => $body]);
                $id = (int)db()->lastInsertId();
                flash('success', 'Your discussion has been posted.');
                redirect('thread.php?id=' . $id);
            }
        } catch (PDOException $ex) { $errors['form'] = 'Your discussion could not be posted. Please try again.'; }
    }
}
$err = function (string $f) use ($errors): void { if (isset($errors[$f])) echo '<p class="field-error" id="' . e($f) . '-error">' . e($errors[$f]) . '</p>'; };
$page_title = 'New discussion';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container narrow">
    <a class="back-link" href="community.php">Forum</a>
    <div class="page-head"><h1>Start a discussion</h1><p>Questions with the exact error message and what you have already tried get the fastest answers.</p></div>
    <div class="card">
      <?php if (isset($errors['form'])): ?><div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>
      <form method="post" action="thread_new.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="field">
          <label for="category_id">Category</label>
          <select id="category_id" name="category_id"><?php foreach ($cats as $c): ?><option value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === $category ? ' selected' : '' ?>><?= e($c['name']) ?>: <?= e($c['description']) ?></option><?php endforeach; ?></select>
          <?php $err('category_id'); ?>
        </div>
        <div class="field">
          <label for="title">Title</label>
          <input id="title" name="title" maxlength="150" value="<?= e($title) ?>" placeholder="e.g. TemplateDoesNotExist error after adding post_list.html" required<?= isset($errors['title']) ? ' aria-invalid="true" aria-describedby="title-error"' : '' ?>>
          <?php $err('title'); ?>
        </div>
        <div class="field">
          <label for="body">Details</label>
          <textarea id="body" name="body" rows="10" maxlength="10000" data-counter="#body-count" placeholder="What are you trying to do? What happened instead? Paste the error message and the chapter you are on." required<?= isset($errors['body']) ? ' aria-invalid="true" aria-describedby="body-error"' : '' ?>><?= e($body) ?></textarea>
          <p class="hint"><span id="body-count"></span> &middot; Leave a blank line between paragraphs.</p>
          <?php $err('body'); ?>
        </div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('chat', 15) ?>Post discussion</button><a class="btn btn-ghost" href="community.php">Cancel</a></div>
      </form>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
