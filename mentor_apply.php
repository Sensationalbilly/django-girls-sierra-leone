<?php
// Apply to become a mentor: a timed technical test plus two written answers, then an organiser reviews it.
require_once __DIR__ . '/includes/config.php'; require_auth();
require_once __DIR__ . '/includes/mentor_quiz.php';
$me = me(); $uid = (int)$me['id'];
$bank = mentor_question_bank();
$errors = []; $posted = [];

try {
    // A test left open past its time limit counts as a failed attempt, so nobody can restart to get easier questions.
    $open = $_SESSION['mentor_quiz'] ?? null;
    if ($open && time() > $open['started'] + MENTOR_QUIZ_MINUTES * 60 + 60 && ($_POST['action'] ?? '') !== 'submit') {
        [$score, $answers] = mentor_quiz_grade($open['questions'], []);
        db()->prepare("INSERT INTO mentor_applications (user_id, score, total, answers, status) VALUES (:u, :s, :t, :a, 'failed')")
            ->execute(['u' => $uid, 's' => $score, 't' => count($open['questions']), 'a' => json_encode($answers)]);
        unset($_SESSION['mentor_quiz']);
        flash('error', 'Your last test ran out of time without being submitted, so it counted as not passed.');
    }
    [$state, $app, $until] = mentor_application_state($me);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        require_post();
        $action = (string)($_POST['action'] ?? '');

        if ($action === 'start') {
            if ($state !== 'can_apply') { flash('error', 'You cannot start a new application right now.'); redirect('mentor_apply.php'); }
            if ($me['skill_level'] === 'beginner') { flash('error', 'Mentors need intermediate or advanced experience. Update your experience in Settings first.'); redirect('mentor_apply.php'); }
            if (!empty($_SESSION['mentor_quiz'])) redirect('mentor_apply.php?step=test'); // already started: continue it
            $_SESSION['mentor_quiz'] = ['questions' => mentor_quiz_new_attempt(), 'started' => time(), 'nonce' => bin2hex(random_bytes(8))];
            redirect('mentor_apply.php?step=test');
        }

        if ($action === 'resume' && $state === 'can_apply' && $app && $app['status'] === 'approved') {
            db()->prepare('UPDATE users SET is_mentor = 1, mentor_intent = 0 WHERE id = :id')->execute(['id' => $uid]);
            flash('success', 'Welcome back! You are listed as a mentor again.'); redirect('mentorship.php');
        }

        if ($action === 'submit') {
            $quiz = $_SESSION['mentor_quiz'] ?? null;
            if (!$quiz || !hash_equals($quiz['nonce'], (string)($_POST['nonce'] ?? ''))) { flash('error', 'That test is no longer open. Start again.'); redirect('mentor_apply.php'); }
            $posted = (array)($_POST['answer'] ?? []);
            $experience = trim(str_replace("\r\n", "\n", (string)($_POST['experience'] ?? '')));
            $approach = trim(str_replace("\r\n", "\n", (string)($_POST['approach'] ?? '')));
            $link = trim((string)($_POST['project_link'] ?? ''));
            $late = time() > $quiz['started'] + MENTOR_QUIZ_MINUTES * 60 + 60; // one minute of grace for slow connections
            $timed_out = !empty($_POST['timed_out']); // the page submitted itself when the timer reached zero
            if (!$late && !$timed_out) {
                if (mb_strlen($experience) < 60 || mb_strlen($experience) > 1500) $errors['experience'] = 'Write at least 60 characters (up to 1,500) about a project you built.';
                if (mb_strlen($approach) < 60 || mb_strlen($approach) > 1500) $errors['approach'] = 'Write at least 60 characters (up to 1,500) about how you would help.';
                if ($link !== '' && (!filter_var($link, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $link) || strlen($link) > 255)) $errors['project_link'] = 'Enter a full link starting with https://, or leave it empty.';
            }
            if ($timed_out) { $experience = mb_substr($experience, 0, 1500); $approach = mb_substr($approach, 0, 1500); if (!filter_var($link, FILTER_VALIDATE_URL)) $link = ''; }
            if (!$errors) {
                [$score, $answers] = mentor_quiz_grade($quiz['questions'], $posted);
                $passed = !$late && $score >= MENTOR_QUIZ_PASS;
                db()->prepare('INSERT INTO mentor_applications (user_id, score, total, answers, experience, approach, project_link, status)
                    VALUES (:u, :s, :t, :a, :e, :ap, :l, :st)')->execute(['u' => $uid, 's' => $score, 't' => count($quiz['questions']),
                    'a' => json_encode($answers), 'e' => $experience ?: null, 'ap' => $approach ?: null, 'l' => $link ?: null, 'st' => $passed ? 'pending' : 'failed']);
                $app_id = (int)db()->lastInsertId();
                db()->prepare('UPDATE users SET mentor_intent = 0 WHERE id = :id')->execute(['id' => $uid]);
                unset($_SESSION['mentor_quiz']);
                if ($passed) {
                    foreach (db()->query("SELECT id FROM users WHERE role = 'admin' AND status = 'active'")->fetchAll(PDO::FETCH_COLUMN) as $admin_id) {
                        notify((int)$admin_id, 'star', $me['name'] . ' applied to be a mentor (scored ' . $score . '/' . count($quiz['questions']) . ').', 'admin_mentors.php?id=' . $app_id);
                    }
                }
                if ($late) flash('error', 'Time ran out before you submitted, so this attempt did not pass.');
                redirect('mentor_apply.php?result=' . $app_id);
            }
        }
        if (!$errors) redirect('mentor_apply.php');
    }

    // Result of an attempt (own applications only).
    $result = null;
    if (isset($_GET['result'])) {
        $stmt = db()->prepare('SELECT * FROM mentor_applications WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => (int)$_GET['result'], 'u' => $uid]); $result = $stmt->fetch() ?: null;
    }
} catch (PDOException $ex) { db_fail(); }

$quiz = $_SESSION['mentor_quiz'] ?? null;
$taking = $quiz && !isset($_GET['result']);
if ($quiz && $state !== 'can_apply') { unset($_SESSION['mentor_quiz']); $quiz = null; $taking = false; }
$deadline = $quiz ? $quiz['started'] + MENTOR_QUIZ_MINUTES * 60 : 0;
$err = function (string $f) use ($errors): void { if (isset($errors[$f])) echo '<p class="field-error">' . e($errors[$f]) . '</p>'; };
$page_title = 'Become a mentor';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container narrow">
    <?php display_flash(); ?>
    <a class="back-link" href="mentorship.php">Mentorship</a>

<?php if ($result): ?>
    <div class="card verify-card hero-in">
      <?php if ($result['status'] === 'failed'): ?>
        <span class="verify-icon is-warn"><?= icon('x', 30) ?></span>
        <h1>Not this time</h1>
        <p class="lead-sm">You scored <strong><?= (int)$result['score'] ?> out of <?= (int)$result['total'] ?></strong>. You need <?= MENTOR_QUIZ_PASS ?> to pass.</p>
        <p class="muted">Keep learning and try again from <strong><?= e(date('l j F', strtotime($result['created_at']) + MENTOR_RETRY_DAYS_FAILED * 86400)) ?></strong>. The Resources page and the forum are good places to brush up.</p>
        <div class="form-actions" style="justify-content:center"><a class="btn btn-primary" href="resources.php">Go to Resources</a><a class="btn btn-secondary" href="dashboard.php">Dashboard</a></div>
      <?php else: ?>
        <span class="verify-icon"><?= icon('check', 30) ?></span>
        <h1>You passed the test</h1>
        <p class="lead-sm">You scored <strong><?= (int)$result['score'] ?> out of <?= (int)$result['total'] ?></strong>.</p>
        <p class="muted">An organiser will now read your answers. You will get an email and a notification when they decide, usually within a few days.</p>
        <div class="form-actions" style="justify-content:center"><a class="btn btn-primary" href="dashboard.php">Back to dashboard</a></div>
      <?php endif; ?>
    </div>

<?php elseif ($taking): $bank = mentor_question_bank(); ?>
    <div class="quiz-timer" data-quiz-deadline="<?= $deadline ?>"><?= icon('clock', 17) ?><span>Time left: <strong data-quiz-left><?= e(gmdate('i:s', max(0, $deadline - time()))) ?></strong></span></div>
    <div class="page-head"><h1>Mentor test</h1><p>Answer all <?= count($quiz['questions']) ?> questions and the two written questions, then submit. You need <?= MENTOR_QUIZ_PASS ?> correct answers to pass. When the time runs out, your answers are submitted automatically.</p></div>
    <?php if ($errors): ?><div class="alert alert-error">Please finish the written answers below. Your test answers are kept.</div><?php endif; ?>
    <form method="post" action="mentor_apply.php" class="quiz-form" data-quiz-form>
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="submit"><input type="hidden" name="nonce" value="<?= e($quiz['nonce']) ?>"><input type="hidden" name="timed_out" value="" data-quiz-timeout>
      <?php foreach ($quiz['questions'] as $i => $q): [$topic, $text, $options] = $bank[$q['id']]; ?>
        <fieldset class="card quiz-q">
          <legend><span class="quiz-num"><?= $i + 1 ?></span><span class="pill"><?= e($topic) ?></span></legend>
          <p class="quiz-text"><?= e($text) ?></p>
          <?php foreach ($q['order'] as $pos => $orig): ?>
            <label class="quiz-opt"><input type="radio" name="answer[<?= $i ?>]" value="<?= $pos ?>"<?= isset($posted[$i]) && (string)$posted[$i] === (string)$pos ? ' checked' : '' ?>><span><?= e($options[$orig]) ?></span></label>
          <?php endforeach; ?>
        </fieldset>
      <?php endforeach; ?>
      <div class="card">
        <h2 style="font-size:18px">About you</h2>
        <div class="field"><label for="experience">Describe a project you have built. What did you use and what was hard?</label>
          <textarea id="experience" name="experience" rows="5" maxlength="1500" minlength="60" required data-counter="#exp-count"><?= e($_POST['experience'] ?? '') ?></textarea><p class="hint" id="exp-count"></p><?php $err('experience'); ?></div>
        <div class="field"><label for="project_link">Link to the project or your GitHub <span class="optional">Optional</span></label>
          <input id="project_link" name="project_link" type="url" maxlength="255" placeholder="https://github.com/..." value="<?= e($_POST['project_link'] ?? '') ?>"><?php $err('project_link'); ?></div>
        <div class="field"><label for="approach">A beginner has been stuck on the same error for two days and wants to give up. How would you help?</label>
          <textarea id="approach" name="approach" rows="5" maxlength="1500" minlength="60" required data-counter="#app-count"><?= e($_POST['approach'] ?? '') ?></textarea><p class="hint" id="app-count"></p><?php $err('approach'); ?></div>
        <button class="btn btn-primary" type="submit" data-confirm-unanswered><?= icon('check', 15) ?>Submit my application</button>
      </div>
    </form>

<?php elseif ($state === 'mentor'): ?>
    <div class="card verify-card hero-in"><span class="verify-icon"><?= icon('star', 30) ?></span><h1>You are a mentor</h1>
      <p class="muted">Members can find you in the mentor list and send you requests.</p><a class="btn btn-primary" href="mentorship.php">Go to Mentorship</a></div>

<?php elseif ($state === 'pending'): ?>
    <div class="card verify-card hero-in"><span class="verify-icon"><?= icon('clock', 30) ?></span><h1>Your application is being reviewed</h1>
      <p class="lead-sm">You scored <strong><?= (int)$app['score'] ?> out of <?= (int)$app['total'] ?></strong> on <?= e(fmt_date($app['created_at'])) ?>.</p>
      <p class="muted">An organiser is reading your answers. You will get an email and a notification when they decide.</p></div>

<?php elseif ($state === 'wait'): ?>
    <div class="card verify-card hero-in"><span class="verify-icon is-warn"><?= icon('clock', 30) ?></span>
      <h1><?= $app['status'] === 'rejected' ? 'Your application was not approved' : 'You did not pass last time' ?></h1>
      <?php if ($app['status'] === 'rejected' && $app['admin_note']): ?><p class="lead-sm">Note from the organisers:</p><blockquote class="review-note"><?= nl2br(e($app['admin_note']), false) ?></blockquote><?php endif; ?>
      <p class="muted">You can apply again from <strong><?= e(date('l j F', $until)) ?></strong>.</p>
      <a class="btn btn-secondary" href="resources.php">Keep learning in Resources</a></div>

<?php elseif ($app && $app['status'] === 'approved'): ?>
    <div class="card verify-card hero-in"><span class="verify-icon"><?= icon('star', 30) ?></span><h1>Mentor again?</h1>
      <p class="muted">You were approved as a mentor before. You can switch mentoring back on without taking the test again.</p>
      <form method="post" action="mentor_apply.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="resume"><button class="btn btn-primary" type="submit">List me as a mentor again</button></form></div>

<?php else: ?>
    <div class="page-head"><p class="kicker">Mentorship</p><h1>Become a mentor</h1><p>Mentors guide newer members one-to-one, so we check that every mentor knows the basics well and explains things kindly.</p></div>
    <div class="card">
      <h2 style="font-size:18px">How it works</h2>
      <ol class="path">
        <li class="path-step is-done"><span class="path-dot">1</span><div class="path-body"><strong>Technical test</strong><p class="muted small" style="margin:4px 0 0"><?= MENTOR_QUIZ_QUESTIONS ?> multiple-choice questions on Python, Django, HTML and CSS, Git, SQL and helping beginners. You have <?= MENTOR_QUIZ_MINUTES ?> minutes and need <?= MENTOR_QUIZ_PASS ?> correct to pass.</p></div></li>
        <li class="path-step is-done"><span class="path-dot">2</span><div class="path-body"><strong>Two written answers</strong><p class="muted small" style="margin:4px 0 0">A project you built, and how you would help a beginner who is stuck.</p></div></li>
        <li class="path-step is-done"><span class="path-dot">3</span><div class="path-body"><strong>Review by an organiser</strong><p class="muted small" style="margin:4px 0 0">If you pass, an organiser reads your answers and approves you. You will get an email either way.</p></div></li>
      </ol>
      <?php if ($me['skill_level'] === 'beginner'): ?>
        <div class="alert alert-error" style="margin-top:16px">Mentors need intermediate or advanced experience. If that is you, update your experience in <a class="link" href="settings.php#profile">Settings</a> first.</div>
      <?php else: ?>
        <div class="dev-box" style="margin-top:18px"><p><strong>Before you start:</strong> set aside <?= MENTOR_QUIZ_MINUTES ?> quiet minutes. The timer starts when you press the button, and leaving the page does not stop it. If you do not pass, you can try again after <?= MENTOR_RETRY_DAYS_FAILED ?> days.</p>
          <form method="post" action="mentor_apply.php"><input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="start"><button class="btn btn-primary" type="submit"><?= icon('clock', 15) ?>Start the <?= MENTOR_QUIZ_MINUTES ?>-minute test</button></form></div>
      <?php endif; ?>
    </div>
<?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
