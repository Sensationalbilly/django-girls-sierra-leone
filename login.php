<?php
require_once __DIR__ . '/includes/config.php';
if (signed_in()) redirect('dashboard.php');
$page_title = 'Sign in'; $error = '';
$email = strtolower(trim((string)($_POST['email'] ?? $_GET['email'] ?? '')));
$remember = $_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['remember']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'forget') {
    // "Remove from this device" on the account chooser.
    if (csrf_ok()) {
        try { device_forget_account((int)($_POST['user_id'] ?? 0)); } catch (PDOException $ex) { /* nothing to remove */ }
        flash('success', 'The account was removed from this device.');
    }
    redirect('login.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');
    if (!csrf_ok()) $error = 'Your form expired. Please refresh and try again.';
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') $error = 'Enter a valid email and password.';
    else {
        try {
            $stmt = db()->prepare('SELECT id,name,email,email_verified_at,password_hash,avatar,status FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]); $user = $stmt->fetch();
            if (!$user || !password_verify($password, $user['password_hash'])) $error = 'Incorrect email or password.';
            elseif ($user['status'] !== 'active') $error = 'This account has been suspended. Contact the organisers if you think this is a mistake.';
            elseif ($user['email_verified_at'] === null) {
                // Right password, but the email has not been confirmed yet.
                $_SESSION['verify_uid'] = (int)$user['id'];
                unset($_SESSION['verify_result']);
                flash('error', 'Please confirm your email address first. We sent a link to ' . $user['email'] . '.');
                redirect('check_email.php');
            }
            else {
                sign_in_user($user);
                if ($remember) {
                    remember_issue((int)$user['id']);
                    device_remember_account((int)$user['id']);
                } else {
                    // Shared computer: leave nothing behind on this browser.
                    device_forget_account((int)$user['id']);
                }
                redirect('dashboard.php');
            }
        } catch (PDOException $ex) { $error = 'Sign-in is temporarily unavailable. Check your database connection.'; }
    }
}

// Decide which view to show: pick an account, enter a password for one, or the full form.
$accounts = device_accounts();
$picked = null;
foreach ($accounts as $account) if ($email !== '' && $account['email'] === $email) $picked = $account;
$mode = $picked ? 'password' : (($accounts && $email === '' && !isset($_GET['other'])) ? 'choose' : 'form');
$first_name = $picked ? explode(' ', trim($picked['name']))[0] : '';

$remember_box = function () use ($remember): void { ?>
  <label class="check-row hero-in" style="--d: 220ms">
    <input type="checkbox" name="remember" value="1"<?= $remember ? ' checked' : '' ?>>
    <span class="check-box" aria-hidden="true"></span>
    <span><span class="check-label">Keep me signed in on this device</span><span class="check-hint">Untick this on a shared or public computer.</span></span>
  </label>
<?php };

include __DIR__ . '/includes/header.php'; ?>
<section class="auth-split">
  <div class="auth-pane">
    <div class="auth-form-wrap">
    <?php if ($mode === 'choose'): ?>
      <h1 class="hero-in" style="--d: 0ms">Welcome back</h1>
      <p class="auth-sub hero-in" style="--d: 60ms">Choose an account to continue.</p>
      <?php display_flash(); ?>
      <ul class="account-list">
        <?php foreach ($accounts as $i => $account): ?>
          <li class="account-row hero-in" style="--d: <?= 120 + $i * 60 ?>ms">
            <a class="account-pick" href="login.php?email=<?= e(urlencode($account['email'])) ?>">
              <?= avatar_html($account['avatar'], $account['name'], 'avatar avatar-md') ?>
              <span class="account-info">
                <strong><?= e($account['name']) ?></strong>
                <span><?= e($account['email']) ?></span>
              </span>
              <span class="account-meta">Last used <?= e(fmt_date($account['last_used_at'], 'j M')) ?></span>
              <span class="account-chevron" aria-hidden="true"></span>
            </a>
            <form method="post" action="login.php" class="account-forget">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="action" value="forget">
              <input type="hidden" name="user_id" value="<?= (int)$account['id'] ?>">
              <button type="submit" class="icon-btn" aria-label="Remove <?= e($account['name']) ?> from this device" title="Remove from this device"></button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
      <a class="account-other hero-in" style="--d: <?= 120 + count($accounts) * 60 ?>ms" href="login.php?other=1">
        <span class="account-other-icon" aria-hidden="true"></span>Use another account
      </a>
      <p class="auth-switch">New here? <a href="register.php">Create an account</a></p>

    <?php elseif ($mode === 'password'): ?>
      <h1 class="hero-in" style="--d: 0ms">Hi, <?= e($first_name) ?></h1>
      <p class="auth-sub hero-in" style="--d: 60ms">Enter your password to continue.</p>
      <?php display_flash(); ?>
      <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <div class="account-chip hero-in" style="--d: 100ms">
        <?= avatar_html($picked['avatar'], $picked['name'], 'avatar avatar-md') ?>
        <span class="account-info"><strong><?= e($picked['name']) ?></strong><span><?= e($picked['email']) ?></span></span>
        <a class="link" href="login.php">Switch</a>
      </div>
      <form method="post" action="login.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <label class="sr-only" for="email">Email address</label>
        <input class="sr-only" id="email" name="email" type="email" autocomplete="username" value="<?= e($picked['email']) ?>" readonly tabindex="-1">
        <div class="field hero-in" style="--d: 160ms">
          <label for="password">Password</label>
          <div class="password-wrap"><input id="password" name="password" type="password" autocomplete="current-password" required autofocus><button class="show-password" type="button" data-toggle-password="password" aria-label="Show password">Show</button></div>
        </div>
        <?php $remember_box(); ?>
        <button class="btn btn-primary btn-wide btn-submit hero-in" style="--d: 280ms" type="submit" data-loading-text="Signing in">
          <span class="spinner" aria-hidden="true"></span><span class="btn-label">Sign in</span>
        </button>
      </form>
      <p class="auth-switch">Not you? <a href="login.php?other=1">Use another account</a></p>

    <?php else: ?>
      <h1 class="hero-in" style="--d: 0ms">Sign in</h1>
      <p class="auth-sub hero-in" style="--d: 60ms">Pick up where you left off.</p>
      <?php display_flash(); ?>
      <?php if ($error): ?><div class="alert alert-error" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="login.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <div class="field hero-in" style="--d: 120ms">
          <label for="email">Email address</label>
          <input id="email" name="email" type="email" autocomplete="username" placeholder="you@example.com" value="<?= e($email) ?>" required<?= $email === '' ? ' autofocus' : '' ?>>
        </div>
        <div class="field hero-in" style="--d: 160ms">
          <label for="password">Password</label>
          <div class="password-wrap"><input id="password" name="password" type="password" autocomplete="current-password" required<?= $email !== '' ? ' autofocus' : '' ?>><button class="show-password" type="button" data-toggle-password="password" aria-label="Show password">Show</button></div>
        </div>
        <?php $remember_box(); ?>
        <button class="btn btn-primary btn-wide btn-submit hero-in" style="--d: 280ms" type="submit" data-loading-text="Signing in">
          <span class="spinner" aria-hidden="true"></span><span class="btn-label">Sign in</span>
        </button>
      </form>
      <?php if ($accounts): ?>
        <p class="auth-switch"><a href="login.php">Back to saved accounts</a></p>
      <?php else: ?>
        <p class="auth-switch">New here? <a href="register.php">Create an account</a></p>
      <?php endif; ?>
    <?php endif; ?>
    </div>
  </div>
  <?php $aside_title = 'Every chapter you finish is saved.'; include __DIR__ . '/includes/auth_aside.php'; ?>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
