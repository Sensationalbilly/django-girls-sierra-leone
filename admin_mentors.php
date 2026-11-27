<?php
require_once __DIR__ . '/includes/admin.php';
require_once __DIR__ . '/includes/mentor_quiz.php';
$admin_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    $id = (int)($_POST['application_id'] ?? 0);
    $decision = (string)($_POST['decision'] ?? '');
    $note = trim(str_replace("\r\n", "\n", (string)($_POST['note'] ?? '')));
    try {
        $stmt = db()->prepare("SELECT a.*, u.name, u.email FROM mentor_applications a JOIN users u ON u.id = a.user_id WHERE a.id = :id");
        $stmt->execute(['id' => $id]); $app = $stmt->fetch();
        if (!$app || $app['status'] !== 'pending') { flash('error', 'That application has already been decided.'); redirect('admin_mentors.php'); }
        if (!in_array($decision, ['approve', 'reject'], true)) { flash('error', 'Choose approve or reject.'); redirect('admin_mentors.php?id=' . $id); }
        if ($decision === 'reject' && mb_strlen($note) < 10) { flash('error', 'Add a short note (10 characters or more) so the applicant knows what to work on.'); redirect('admin_mentors.php?id=' . $id); }
        if (mb_strlen($note) > 500) { flash('error', 'Keep the note to 500 characters or fewer.'); redirect('admin_mentors.php?id=' . $id); }

        db()->beginTransaction();
        db()->prepare('UPDATE mentor_applications SET status = :s, admin_note = :n, reviewed_by = :by, reviewed_at = CURRENT_TIMESTAMP WHERE id = :id')
            ->execute(['s' => $decision === 'approve' ? 'approved' : 'rejected', 'n' => $note !== '' ? $note : null, 'by' => $admin_id, 'id' => $id]);
        if ($decision === 'approve') db()->prepare('UPDATE users SET is_mentor = 1, mentor_intent = 0 WHERE id = :u')->execute(['u' => $app['user_id']]);
        db()->commit();

        // Tell the applicant: in-app and by email.
        require_once __DIR__ . '/includes/mail.php';
        $first = first_name($app['name']);
        $h = fn(string $s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        if ($decision === 'approve') {
            notify((int)$app['user_id'], 'star', 'Congratulations! You are now a mentor. Members can send you requests.', 'mentorship.php');
            [$html, $text] = simple_email('Congratulations, ' . $first . '! You are now a mentor', array_filter([
                'Your application to mentor at Django Girls Sierra Leone has been approved. You scored ' . (int)$app['score'] . ' out of ' . (int)$app['total'] . ' on the technical test.',
                $note !== '' ? '<strong>A note from the organisers:</strong> ' . nl2br($h($note), false) : null,
                'Members who are learning the topics you know can now find you in the mentor list and send you a request. You choose who to accept.',
            ]), 'Open Mentorship', app_url() . '/mentorship.php', 'You can change how many people you mentor, or pause mentoring, in Settings.');
            $subject = 'You are now a mentor at Django Girls Sierra Leone';
        } else {
            notify((int)$app['user_id'], 'star', 'Your mentor application was not approved this time. See the note from the organisers.', 'mentor_apply.php');
            [$html, $text] = simple_email('Your mentor application', [
                'Thank you for applying to mentor at Django Girls Sierra Leone, ' . $h($first) . '. This time the organisers did not approve your application.',
                '<strong>Their note:</strong> ' . nl2br($h($note), false),
                'You are welcome to apply again from ' . date('l j F', time() + MENTOR_RETRY_DAYS_REJECTED * 86400) . '. In the meantime, keep learning and helping others in the forum.',
            ], 'Open your application', app_url() . '/mentor_apply.php');
            $subject = 'Your mentor application at Django Girls Sierra Leone';
        }
        $sent = send_mail($app['email'], $app['name'], $subject, $html, $text);
        flash('success', ($decision === 'approve' ? $app['name'] . ' is now a mentor.' : 'Application rejected.') . ($sent ? ' We emailed them.' : ' They were notified on the site.'));
    } catch (PDOException $ex) {
        if (db()->inTransaction()) db()->rollBack();
        flash('error', 'Something went wrong. Please try again.');
    }
    redirect('admin_mentors.php' . ($id ? '?id=' . $id : ''));
}

$id = (int)($_GET['id'] ?? 0);
$show = (string)($_GET['show'] ?? 'pending');
if (!in_array($show, ['pending', 'approved', 'rejected', 'failed'], true)) $show = 'pending';
try {
    $counts = db()->query('SELECT status, COUNT(*) FROM mentor_applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($id) {
        $stmt = db()->prepare("SELECT a.*, u.name, u.email, u.avatar, u.skill_level, u.location, u.bio, u.created_at AS joined, u.is_mentor, r.name AS reviewer,
                (SELECT COUNT(*) FROM chapter_progress c WHERE c.user_id = u.id) AS chapters,
                (SELECT COUNT(*) FROM event_registrations x WHERE x.user_id = u.id AND x.status = 'attended') AS attended,
                (SELECT COUNT(*) FROM forum_posts p WHERE p.user_id = u.id) + (SELECT COUNT(*) FROM forum_threads t WHERE t.user_id = u.id) AS posts
            FROM mentor_applications a JOIN users u ON u.id = a.user_id LEFT JOIN users r ON r.id = a.reviewed_by WHERE a.id = :id");
        $stmt->execute(['id' => $id]); $app = $stmt->fetch();
        if (!$app) { flash('error', 'That application could not be found.'); redirect('admin_mentors.php'); }
        $stmt = db()->prepare('SELECT id, score, total, status, created_at FROM mentor_applications WHERE user_id = :u AND id <> :id ORDER BY created_at DESC');
        $stmt->execute(['u' => $app['user_id'], 'id' => $id]); $history = $stmt->fetchAll();
    } else {
        $stmt = db()->prepare('SELECT a.id, a.score, a.total, a.status, a.created_at, a.reviewed_at, u.id AS uid, u.name, u.email, u.avatar, u.skill_level
            FROM mentor_applications a JOIN users u ON u.id = a.user_id WHERE a.status = :s ORDER BY a.created_at ' . ($show === 'pending' ? 'ASC' : 'DESC') . ' LIMIT 100');
        $stmt->execute(['s' => $show]); $apps = $stmt->fetchAll();
    }
} catch (PDOException $ex) { db_fail(); }

$status_pill = fn(string $s) => match ($s) {
    'pending' => '<span class="pill pill-warn">Waiting for review</span>', 'approved' => '<span class="pill pill-success">Approved</span>',
    'rejected' => '<span class="pill pill-danger">Rejected</span>', default => '<span class="pill">Did not pass test</span>' };

if (!$id):
    admin_start('Mentor applications', 'Review members who passed the mentor test. Approve them to list them as mentors.'); ?>
  <nav class="tabs">
    <?php foreach (['pending' => 'Waiting for review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'failed' => 'Did not pass'] as $k => $l): ?>
      <a href="admin_mentors.php?show=<?= $k ?>" class="<?= $show === $k ? 'is-active' : '' ?>"><?= $l ?> <span class="count"><?= (int)($counts[$k] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <div class="table-wrap">
    <table class="table">
      <thead><tr><th>Applicant</th><th>Experience</th><th class="num">Test score</th><th>Submitted</th><th>Status</th><th class="num"></th></tr></thead>
      <tbody>
        <?php foreach ($apps as $a): ?>
          <tr>
            <td><div class="who"><?= avatar_html($a['avatar'], $a['name'], 'avatar avatar-sm') ?><div><strong><?= e($a['name']) ?></strong><span><?= e($a['email']) ?></span></div></div></td>
            <td class="small"><?= e(LEVELS[$a['skill_level']]) ?></td>
            <td class="num"><strong><?= (int)$a['score'] ?></strong>/<?= (int)$a['total'] ?></td>
            <td class="small muted"><?= e(time_ago($a['created_at'])) ?></td>
            <td><?= $status_pill($a['status']) ?></td>
            <td><div class="actions"><a class="btn btn-<?= $a['status'] === 'pending' ? 'primary' : 'secondary' ?> btn-xs" href="admin_mentors.php?id=<?= (int)$a['id'] ?>"><?= $a['status'] === 'pending' ? 'Review' : 'View' ?></a></div></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$apps): ?><tr><td colspan="6" class="muted" style="text-align:center; padding:32px"><?= $show === 'pending' ? 'No applications are waiting. Nice work.' : 'Nothing here yet.' ?></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
<?php admin_end(); exit; endif;

$bank = mentor_question_bank();
$answers = json_decode((string)$app['answers'], true) ?: [];
admin_start('Review application', 'Read the test results and written answers, then decide.'); ?>
<a class="back-link" href="admin_mentors.php?show=<?= e($app['status']) ?>">All applications</a>
<div class="split">
  <div class="stack">
    <section class="card">
      <div class="member-top" style="margin-bottom:14px"><?= avatar_html($app['avatar'], $app['name'], 'avatar avatar-lg') ?>
        <div><h2 style="margin:0; font-size:20px"><a href="profile.php?id=<?= (int)$app['user_id'] ?>" style="text-decoration:none"><?= e($app['name']) ?></a></h2>
          <p class="muted small" style="margin:2px 0 0"><?= e($app['email']) ?> &middot; <?= e(LEVELS[$app['skill_level']]) ?><?= $app['location'] ? ' &middot; ' . e($app['location']) : '' ?> &middot; joined <?= e(fmt_date($app['joined'])) ?></p></div></div>
      <dl class="training-stats">
        <div><dt>Test score</dt><dd><?= (int)$app['score'] ?><small style="font-size:14px; color:var(--text-3)">/<?= (int)$app['total'] ?></small></dd></div>
        <div><dt>Chapters done</dt><dd><?= (int)$app['chapters'] ?></dd></div>
        <div><dt>Forum posts</dt><dd><?= (int)$app['posts'] ?></dd></div>
      </dl>
    </section>
    <section class="card">
      <div class="card-head"><h2>Written answers</h2></div>
      <p class="card-kicker">A project they built</p>
      <div class="prose"><?= $app['experience'] ? format_text($app['experience']) : '<p class="muted">Not answered.</p>' ?></div>
      <?php if ($app['project_link']): ?><p style="margin:10px 0 0"><a class="link" href="<?= e($app['project_link']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($app['project_link']) ?></a></p><?php endif; ?>
      <p class="card-kicker" style="margin-top:20px">How they would help a stuck beginner</p>
      <div class="prose"><?= $app['approach'] ? format_text($app['approach']) : '<p class="muted">Not answered.</p>' ?></div>
    </section>
    <section class="card">
      <div class="card-head"><h2>Test answers</h2><span class="muted small"><?= (int)$app['score'] ?> of <?= (int)$app['total'] ?> correct</span></div>
      <ol class="answer-list">
        <?php foreach ($answers as $i => $a): $q = $bank[$a['q']] ?? null; if (!$q) continue; ?>
          <li><p class="q"><?= $i + 1 ?>. <?= e($q[1]) ?> <span class="pill"><?= e($q[0]) ?></span></p>
            <p class="a <?= $a['ok'] ? 'ok' : 'no' ?>"><?= icon($a['ok'] ? 'check' : 'x', 14) ?><?= $a['a'] === null ? '<em>No answer</em>' : e($q[2][$a['a']]) ?></p>
            <?php if (!$a['ok']): ?><p class="right">Correct answer: <?= e($q[2][$q[3]]) ?></p><?php endif; ?></li>
        <?php endforeach; ?>
      </ol>
    </section>
  </div>
  <aside class="stack">
    <section class="card">
      <div class="card-head"><h2>Decision</h2><?= $status_pill($app['status']) ?></div>
      <?php if ($app['status'] === 'pending'): ?>
        <form method="post" action="admin_mentors.php">
          <?= admin_hidden('decide', ['application_id' => $app['id']]) ?>
          <div class="field"><label for="note">Note to the applicant <span class="optional">needed to reject</span></label>
            <textarea id="note" name="note" rows="4" maxlength="500" placeholder="For example: Great answers! Or: Please finish the Django chapters and apply again."></textarea></div>
          <div class="form-actions">
            <button class="btn btn-success" type="submit" name="decision" value="approve"><?= icon('check', 15) ?>Approve</button>
            <button class="btn btn-danger" type="submit" name="decision" value="reject"><?= icon('x', 15) ?>Reject</button>
          </div>
          <p class="hint">They get an email and a notification either way.</p>
        </form>
      <?php else: ?>
        <ul class="facts">
          <li><?= icon('user', 18) ?><div><strong><?= e($app['reviewer'] ?? ($app['status'] === 'failed' ? 'Marked automatically' : 'Unknown')) ?></strong><span><?= $app['reviewed_at'] ? 'Decided ' . e(fmt_date($app['reviewed_at'])) : 'Scored below ' . MENTOR_QUIZ_PASS . ' on the test' ?></span></div></li>
          <?php if ($app['admin_note']): ?><li><?= icon('chat', 18) ?><div><strong>Note</strong><span><?= nl2br(e($app['admin_note']), false) ?></span></div></li><?php endif; ?>
        </ul>
      <?php endif; ?>
    </section>
    <?php if ($history): ?>
      <section class="card"><div class="card-head"><h2>Earlier attempts</h2></div>
        <ul class="mini-list"><?php foreach ($history as $hst): ?><li><div class="mini-body"><a href="admin_mentors.php?id=<?= (int)$hst['id'] ?>"><?= (int)$hst['score'] ?>/<?= (int)$hst['total'] ?> &middot; <?= e(fmt_date($hst['created_at'])) ?></a></div><?= $status_pill($hst['status']) ?></li><?php endforeach; ?></ul>
      </section>
    <?php endif; ?>
  </aside>
</div>
<?php admin_end(); ?>
