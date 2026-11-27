<?php
// The page the confirmation email links to. A valid link confirms the account and signs the member in.
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/verification.php';

$token = (string)($_GET['token'] ?? '');
$state = 'invalid';
$user = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    try {
        $stmt = db()->prepare('SELECT id, name, email, avatar, status, email_verified_at, verify_sent_at, mentor_intent,
                verify_sent_at < NOW() - INTERVAL ' . VERIFY_LINK_HOURS . ' HOUR AS expired
            FROM users WHERE verify_token = :t LIMIT 1');
        $stmt->execute(['t' => hash('sha256', $token)]); $user = $stmt->fetch();
        if ($user) {
            if ($user['expired']) {
                $state = 'expired';
                $_SESSION['verify_uid'] = (int)$user['id'];
                unset($_SESSION['verify_result']);
            } else {
                db()->prepare('UPDATE users SET email_verified_at = CURRENT_TIMESTAMP, verify_token = NULL WHERE id = :id')->execute(['id' => $user['id']]);
                unset($_SESSION['verify_uid'], $_SESSION['verify_result']);
                if ($user['status'] !== 'active') {
                    flash('error', 'Your email is confirmed, but this account is suspended. Contact the organisers.');
                    redirect('login.php');
                }
                notify((int)$user['id'], 'star', 'Welcome to Django Girls Sierra Leone! Start with an upcoming workshop or say hello in the forum.', 'events.php');
                if (!signed_in() || (int)$_SESSION['user_id'] !== (int)$user['id']) sign_in_user($user);
                if ($user['mentor_intent']) {
                    flash('success', 'Your email is confirmed, ' . first_name($user['name']) . '! Next step for mentors: the technical test.');
                    redirect('mentor_apply.php');
                }
                flash('success', 'Your email is confirmed. Welcome to Django Girls Sierra Leone, ' . first_name($user['name']) . '!');
                redirect('dashboard.php');
            }
        }
    } catch (PDOException $ex) { db_fail(); }
}

$page_title = $state === 'expired' ? 'Link expired' : 'Link not valid';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container narrow">
    <div class="card verify-card hero-in">
      <span class="verify-icon is-warn"><?= icon($state === 'expired' ? 'clock' : 'x', 30) ?></span>
      <?php if ($state === 'expired'): ?>
        <h1>This link has expired</h1>
        <p class="muted">Confirmation links work for <?= VERIFY_LINK_HOURS ?> hours. Ask for a new one and use it within that time.</p>
        <a class="btn btn-primary" href="check_email.php"><?= icon('refresh', 15) ?>Get a new link</a>
      <?php else: ?>
        <h1>This link is not valid</h1>
        <p class="muted">It may have been used already, or a newer link was sent after it. If you already confirmed your email, just sign in.</p>
        <?php if (signed_in()): ?><a class="btn btn-primary" href="dashboard.php">Go to your dashboard</a>
        <?php else: ?><a class="btn btn-primary" href="login.php">Sign in</a><?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
