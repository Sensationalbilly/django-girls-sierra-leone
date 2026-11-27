<?php
// Shown after sign-up (and when an unconfirmed member tries to sign in): "check your inbox", with a resend button.
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/verification.php';
if (signed_in()) redirect('dashboard.php');

$uid = (int)($_SESSION['verify_uid'] ?? 0);
if (!$uid) redirect('login.php');
try {
    $stmt = db()->prepare('SELECT id, name, email, email_verified_at FROM users WHERE id = :id');
    $stmt->execute(['id' => $uid]); $user = $stmt->fetch();
} catch (PDOException $ex) { db_fail(); }
if (!$user) { unset($_SESSION['verify_uid'], $_SESSION['verify_result']); redirect('login.php'); }
if ($user['email_verified_at'] !== null) {
    unset($_SESSION['verify_uid'], $_SESSION['verify_result']);
    flash('success', 'Your email is already confirmed. Sign in to continue.');
    redirect('login.php?email=' . urlencode($user['email']));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_post();
    try {
        $wait = verification_wait($uid);
        if ($wait > 0) flash('error', 'Please wait ' . plural($wait, 'second') . ' before asking for another email.');
        else {
            $r = send_verification_email($uid);
            $_SESSION['verify_result'] = ['sent' => $r['sent'], 'link' => $r['sent'] ? '' : $r['link'], 'error' => $r['error']];
            if ($r['sent']) flash('success', 'We sent a new confirmation link. Earlier links no longer work.');
        }
    } catch (PDOException $ex) { flash('error', 'Something went wrong. Please try again.'); }
    redirect('check_email.php');
}

// In development (email not set up) there is no inbox to check, so make a link to show on screen.
$result = $_SESSION['verify_result'] ?? null;
if ($result === null && !mail_configured() && MAIL_SHOW_LINK_IF_NOT_SENT) {
    $r = send_verification_email($uid);
    $result = $_SESSION['verify_result'] = ['sent' => false, 'link' => $r['link'], 'error' => $r['error']];
}
$show_link = $result && !$result['sent'] && $result['link'] && MAIL_SHOW_LINK_IF_NOT_SENT;
$wait = verification_wait($uid);
$page_title = 'Confirm your email';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container narrow">
    <?php display_flash(); ?>
    <div class="card verify-card hero-in">
      <span class="verify-icon"><?= icon('mail', 30) ?></span>
      <?php $was_sent = !$result || $result['sent']; ?>
      <h1><?= $was_sent ? 'Check your email' : 'Confirm your email' ?></h1>
      <p class="lead-sm"><?= $was_sent ? 'We sent a confirmation link to' : 'Your account needs confirming for' ?><br><strong><?= e($user['email']) ?></strong></p>
      <p class="muted"><?= $was_sent ? 'Open the email and click <strong>Confirm my email</strong> to activate your account. The link works for ' . VERIFY_LINK_HOURS . ' hours.' : 'Your account is created but not active yet.' ?> Until it is confirmed you cannot sign in.</p>

      <?php if ($show_link): ?>
        <div class="dev-box">
          <p><strong><?= mail_configured() ? 'We could not send the email just now.' : 'Email sending is not set up on this copy of the site yet.' ?></strong>
            <?= mail_configured() ? 'Check the email settings in includes/mail_settings.php.' : 'This is normal on XAMPP. Use the button below instead of the email.' ?></p>
          <a class="btn btn-primary" href="<?= e($result['link']) ?>"><?= icon('check', 15) ?>Confirm my email</a>
          <p class="hint">Development mode: turn this off with MAIL_SHOW_LINK_IF_NOT_SENT in includes/mail_settings.php before you launch.</p>
        </div>
      <?php elseif ($result && !$result['sent']): ?>
        <div class="alert alert-error">We could not send the confirmation email. Please try again in a minute, or contact the organisers.</div>
      <?php endif; ?>

      <div class="verify-tips">
        <p class="card-kicker">Did not get it?</p>
        <ul>
          <li>Look in your <strong>Spam</strong>, <strong>Promotions</strong> or <strong>Updates</strong> folder.</li>
          <li>Check the address above is spelled correctly.</li>
          <li>Wait a minute: some email providers are slow.</li>
        </ul>
      </div>

      <form method="post" action="check_email.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <button class="btn btn-secondary" type="submit"<?= $wait > 0 ? ' disabled data-wait="' . $wait . '"' : '' ?> data-resend><?= icon('refresh', 15) ?><span><?= $wait > 0 ? 'Send again in ' . $wait . 's' : 'Send the email again' ?></span></button>
      </form>
      <p class="muted small" style="margin-top:18px">Already confirmed? <a class="link" href="login.php?email=<?= e(urlencode($user['email'])) ?>">Sign in</a></p>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
