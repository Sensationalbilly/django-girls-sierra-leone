<?php
require_once __DIR__ . '/includes/config.php';
if (signed_in()) redirect('dashboard.php');
$page_title = 'Create an account'; $errors = []; $name = ''; $email = ''; $picked = []; $join = 'learner'; $capacity = 3; $bio = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // A file bigger than post_max_size empties $_POST entirely, so report that instead of a CSRF error.
    if (!$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $errors['avatar'] = 'Your photo must be 2 MB or smaller.';
    } else {
        $name = trim((string)($_POST['name'] ?? '')); $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $password = (string)($_POST['password'] ?? ''); $confirm = (string)($_POST['confirm_password'] ?? '');
        $picked = array_map('intval', (array)($_POST['interests'] ?? []));
        $level = (string)($_POST['skill_level'] ?? 'beginner');
        if (!isset(LEVELS[$level])) $level = 'beginner';
        $join = ($_POST['join_as'] ?? '') === 'mentor' ? 'mentor' : 'learner';
        $capacity = min(5, max(1, (int)($_POST['mentor_capacity'] ?? 3)));
        $bio = trim(str_replace("\r\n", "\n", (string)($_POST['bio'] ?? '')));
        if ($join === 'mentor') {
            if ($level === 'beginner') $errors['skill_level'] = 'Mentors need intermediate or advanced experience. Choose your level, or join as a learner.';
            if (!array_intersect($picked, array_keys(all_interests()))) $errors['interests'] = 'Choose at least one topic you can help with, so learners can find you.';
            if (mb_strlen($bio) > 500) $errors['bio'] = 'Keep your introduction to 500 characters or fewer.';
        } else { $bio = ''; }
        if (!csrf_ok()) $errors['form'] = 'Your form expired. Please refresh and try again.';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['name'] = 'Enter your full name (2 to 100 characters).';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors['email'] = 'Enter a valid email address.';
        if (strlen($password) < 8) $errors['password'] = 'Use at least 8 characters.';
        if ($password !== $confirm) $errors['confirm_password'] = 'Passwords do not match.';

        $photo_sent = ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        $avatar = null;
        if (!$errors) {
            $avatar = store_avatar($_FILES['avatar'] ?? [], $avatar_error);
            if ($avatar_error) $errors['avatar'] = $avatar_error;
        } elseif ($photo_sent) {
            $errors['avatar'] = 'Please choose your photo again. Files are not kept when the form has errors.';
        }

        if (!$errors) {
            try {
                db()->prepare('INSERT INTO users (name,email,password_hash,avatar,skill_level,mentor_intent,mentor_capacity,bio) VALUES (:name,:email,:hash,:avatar,:level,:mentor,:cap,:bio)')
                    ->execute(['name' => $name, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'avatar' => $avatar, 'level' => $level,
                               'mentor' => $join === 'mentor' ? 1 : 0, 'cap' => $capacity, 'bio' => $bio !== '' ? $bio : null]);
                $new_id = (int)db()->lastInsertId();
                save_interests($new_id, $picked);
                // The account stays locked until the member clicks the link in the email.
                require_once __DIR__ . '/includes/verification.php';
                $result = send_verification_email($new_id);
                $_SESSION['verify_uid'] = $new_id;
                $_SESSION['verify_result'] = ['sent' => $result['sent'], 'link' => $result['sent'] ? '' : $result['link'], 'error' => $result['error']];
                redirect('check_email.php');
            } catch (PDOException $ex) {
                delete_avatar($avatar);
                if ($ex->getCode() === '23000') $errors['email'] = 'This email address is already registered. Try signing in instead.';
                else $errors['form'] = 'Registration is temporarily unavailable. Check your database connection.';
            }
        }
    }
}

$field_error = function (string $field) use ($errors): void {
    if (isset($errors[$field])) echo '<p class="field-error" id="' . e($field) . '-error">' . e($errors[$field]) . '</p>';
};
$invalid = fn(string $field) => isset($errors[$field]) ? ' aria-invalid="true" aria-describedby="' . e($field) . '-error"' : '';

include __DIR__ . '/includes/header.php'; ?>
<section class="auth-split">
  <div class="auth-pane">
    <div class="auth-form-wrap">
      <h1 class="hero-in" style="--d: 0ms">Create your account</h1>
      <p class="auth-sub hero-in" style="--d: 60ms">Free for everyone. It takes less than a minute.</p>
      <?php if (isset($errors['form'])): ?><div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div><?php endif; ?>

      <form method="post" action="register.php" enctype="multipart/form-data" novalidate data-register>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="MAX_FILE_SIZE" value="<?= AVATAR_MAX_BYTES ?>">

        <div class="avatar-field hero-in" style="--d: 120ms" data-avatar-field>
          <label class="avatar-drop" for="avatar" data-avatar-drop>
            <span class="avatar-preview">
              <span class="avatar-initials-live" data-initials><?= $name !== '' ? e(initials($name)) : '' ?></span>
              <span class="avatar-placeholder" aria-hidden="true"></span>
              <img alt="" hidden data-avatar-img>
            </span>
            <span class="avatar-badge" aria-hidden="true"></span>
            <span class="sr-only">Choose a profile photo</span>
          </label>
          <div class="avatar-copy">
            <p class="avatar-title">Profile photo <span class="optional">Optional</span></p>
            <p class="hint" data-avatar-hint>Drag a photo here or <label for="avatar" class="link">browse</label>. JPG, PNG or WebP, up to 2 MB.</p>
            <button type="button" class="text-btn" data-avatar-remove hidden>Remove photo</button>
          </div>
          <input class="sr-only" type="file" id="avatar" name="avatar" accept="image/jpeg,image/png,image/webp"<?= $invalid('avatar') ?>>
        </div>
        <p class="field-error" id="avatar-error" data-error-for="avatar"<?= isset($errors['avatar']) ? '' : ' hidden' ?>><?= e($errors['avatar'] ?? '') ?></p>

        <div class="field hero-in" style="--d: 180ms">
          <label for="name">Full name</label>
          <input id="name" name="name" type="text" autocomplete="name" placeholder="Mariama Kamara" maxlength="100" value="<?= e($name) ?>" required<?= $invalid('name') ?>>
          <?php $field_error('name'); ?>
        </div>
        <div class="field hero-in" style="--d: 240ms">
          <label for="email">Email address</label>
          <input id="email" name="email" type="email" autocomplete="email" placeholder="you@example.com" maxlength="190" value="<?= e($email) ?>" required<?= $invalid('email') ?>>
          <?php $field_error('email'); ?>
        </div>
        <div class="field hero-in" style="--d: 300ms">
          <label for="password">Password</label>
          <div class="password-wrap"><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required aria-describedby="password-strength<?= isset($errors['password']) ? ' password-error' : '' ?>"<?= isset($errors['password']) ? ' aria-invalid="true"' : '' ?>><button class="show-password" type="button" aria-label="Show password" data-toggle-password="password">Show</button></div>
          <div class="strength" data-strength="0" aria-live="polite">
            <div class="strength-bars" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
            <p class="hint" id="password-strength"><span data-strength-label>At least 8 characters.</span></p>
          </div>
          <?php $field_error('password'); ?>
        </div>
        <div class="field hero-in" style="--d: 360ms">
          <label for="confirm_password">Confirm password</label>
          <div class="password-wrap"><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required<?= $invalid('confirm_password') ?>><button class="show-password" type="button" aria-label="Show password" data-toggle-password="confirm_password">Show</button></div>
          <p class="match-status hint" data-match aria-live="polite"></p>
          <?php $field_error('confirm_password'); ?>
        </div>

        <fieldset class="field join-field hero-in" style="--d: 380ms" data-join>
          <legend>I am joining as</legend>
          <div class="join-options">
            <label class="join-option"><input type="radio" name="join_as" value="learner"<?= $join === 'learner' ? ' checked' : '' ?>>
              <span><span class="join-icon"><?= icon('book', 18) ?></span><strong>Learner</strong><small>Learn to code, join workshops and get help from a mentor.</small></span></label>
            <label class="join-option"><input type="radio" name="join_as" value="mentor"<?= $join === 'mentor' ? ' checked' : '' ?>>
              <span><span class="join-icon"><?= icon('star', 18) ?></span><strong>Mentor</strong><small>I have coding experience and want to apply to guide newer members.</small></span></label>
          </div>
        </fieldset>

        <div class="field hero-in" style="--d: 390ms">
          <label for="skill_level">Your coding experience</label>
          <select id="skill_level" name="skill_level"<?= $invalid('skill_level') ?>>
            <?php foreach (LEVELS as $key => $label): ?><option value="<?= e($key) ?>"<?= ($level ?? 'beginner') === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
          </select>
          <p class="hint" data-mentor-only<?= $join === 'mentor' ? '' : ' hidden' ?>>Mentors need intermediate or advanced experience. After you confirm your email you take a <?= 15 ?>-minute technical test, and an organiser reviews your answers before you appear as a mentor.</p>
          <?php $field_error('skill_level'); ?>
        </div>

        <div class="mentor-extra" data-mentor-only<?= $join === 'mentor' ? '' : ' hidden' ?>>
          <div class="field">
            <label for="mentor_capacity">How many people can you mentor at once?</label>
            <select id="mentor_capacity" name="mentor_capacity"><?php for ($c = 1; $c <= 5; $c++): ?><option value="<?= $c ?>"<?= $capacity === $c ? ' selected' : '' ?>><?= $c ?></option><?php endfor; ?></select>
          </div>
          <div class="field">
            <label for="bio">Introduce yourself <span class="optional">Optional</span></label>
            <textarea id="bio" name="bio" rows="3" maxlength="500" placeholder="What do you work on, and what can you help learners with?"<?= $invalid('bio') ?>><?= e($bio) ?></textarea>
            <p class="hint">Shown on your profile and in the mentor list.</p>
            <?php $field_error('bio'); ?>
          </div>
        </div>

        <fieldset class="field interests-field hero-in" style="--d: 410ms">
          <legend><span data-learner-only<?= $join === 'mentor' ? ' hidden' : '' ?>>What would you like to learn? <span class="optional">Optional</span></span><span data-mentor-only<?= $join === 'mentor' ? '' : ' hidden' ?>>Which topics can you help with?</span></legend>
          <p class="hint" data-learner-only<?= $join === 'mentor' ? ' hidden' : '' ?>>We use these to recommend events, resources and mentors on your dashboard.</p>
          <p class="hint" data-mentor-only<?= $join === 'mentor' ? '' : ' hidden' ?>>Learners who follow these topics will see you first in the mentor list.</p>
          <?php try { echo interest_picker($picked); } catch (PDOException $ex) { /* shown without interests if the database is down */ } ?>
          <?php $field_error('interests'); ?>
        </fieldset>

        <button class="btn btn-primary btn-wide btn-submit hero-in" style="--d: 420ms" type="submit" data-loading-text="Creating your account">
          <span class="spinner" aria-hidden="true"></span><span class="btn-label">Create account</span>
        </button>
        <p class="fine-print hero-in" style="--d: 460ms">Your password is stored as a secure hash. You can delete your account and all of its data at any time.</p>
      </form>
      <p class="auth-switch">Already have an account? <a href="login.php">Sign in</a></p>
    </div>
  </div>
  <?php include __DIR__ . '/includes/auth_aside.php'; ?>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
