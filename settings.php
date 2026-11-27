<?php
require_once __DIR__ . '/includes/config.php'; require_auth();
$uid = $_SESSION['user_id'];
$errors = ['profile' => [], 'password' => [], 'delete' => []];

function load_user(int $id): array|false {
    $stmt = db()->prepare('SELECT id,name,email,password_hash,avatar,bio,location,skill_level,is_mentor,mentor_capacity,email_reminders FROM users WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    return $stmt->fetch();
}

try { $user = load_user($uid); }
catch (PDOException $ex) { http_response_code(503); exit('Database unavailable. Please try again later.'); }
if (!$user) { unset($_SESSION['user_id'],$_SESSION['user_name']); redirect('login.php'); }
$name = $user['name']; $email = $user['email'];
$bio = (string)$user['bio']; $location = (string)$user['location']; $level = $user['skill_level'];
require_once __DIR__ . '/includes/mentor_quiz.php';
try { $was_approved = (int)$user['is_mentor'] === 1 || (($a = latest_mentor_application($uid)) && $a['status'] === 'approved'); } catch (PDOException $ex) { $was_approved = (int)$user['is_mentor'] === 1; }
$is_mentor = (int)$user['is_mentor']; $capacity = (int)$user['mentor_capacity']; $email_reminders = (int)$user['email_reminders'];
try { $picked = user_interest_ids($uid); } catch (PDOException $ex) { db_fail(); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form = (string)($_POST['form'] ?? '');
    if (!isset($errors[$form])) { http_response_code(400); exit('Unknown form.'); }
    if (!csrf_ok()) $errors[$form][] = 'Your form expired. Please refresh and try again.';

    elseif ($form === 'profile') {
        $name = trim((string)($_POST['name'] ?? '')); $email = strtolower(trim((string)($_POST['email'] ?? '')));
        $bio = trim(str_replace("\r\n", "\n", (string)($_POST['bio'] ?? ''))); $location = trim((string)($_POST['location'] ?? ''));
        $level = (string)($_POST['skill_level'] ?? ''); $is_mentor = empty($_POST['is_mentor']) ? 0 : 1;
        $capacity = (int)($_POST['mentor_capacity'] ?? 3); $email_reminders = empty($_POST['email_reminders']) ? 0 : 1; $picked = array_map('intval', (array)($_POST['interests'] ?? []));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['profile'][] = 'Name must contain 2 to 100 characters.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) $errors['profile'][] = 'Enter a valid email address.';
        if (mb_strlen($bio) > 500) $errors['profile'][] = 'Your bio can be up to 500 characters.';
        if (mb_strlen($location) > 100) $errors['profile'][] = 'Location can be up to 100 characters.';
        if (!isset(LEVELS[$level])) $errors['profile'][] = 'Choose your experience level.';
        if ($capacity < 1 || $capacity > 10) $errors['profile'][] = 'Mentees at a time must be between 1 and 10.';
        if ($is_mentor && !$was_approved) { $is_mentor = 0; $errors['profile'][] = 'To become a mentor, take the mentor test first (Mentorship, then Become a mentor).'; }
        if ($is_mentor && $level === 'beginner') $errors['profile'][] = 'Mentors need intermediate or advanced experience. Update your level or untick the mentor option.';
        if (!$errors['profile']) {
            try {
                db()->beginTransaction();
                db()->prepare('UPDATE users SET name = :name, email = :email, bio = :bio, location = :loc, skill_level = :lvl, is_mentor = :m, mentor_capacity = :cap, email_reminders = :rem WHERE id = :id')
                    ->execute(['name' => $name, 'email' => $email, 'bio' => $bio !== '' ? $bio : null, 'loc' => $location !== '' ? $location : null, 'lvl' => $level, 'm' => $is_mentor, 'cap' => $capacity, 'rem' => $email_reminders, 'id' => $uid]);
                save_interests($uid, $picked);
                db()->commit();
                $_SESSION['user_name'] = $name;
                $_SESSION['user_email'] = $email;
                flash('success', 'Your profile has been updated.'); redirect('settings.php');
            } catch (PDOException $ex) {
                if (db()->inTransaction()) db()->rollBack();
                $errors['profile'][] = $ex->getCode() === '23000' ? 'This email address is already registered.' : 'Your profile could not be saved. Please try again.';
            }
        }
    }

    elseif ($form === 'password') {
        $current = (string)($_POST['current_password'] ?? ''); $new = (string)($_POST['new_password'] ?? ''); $confirm = (string)($_POST['confirm_password'] ?? '');
        if (!password_verify($current, $user['password_hash'])) $errors['password'][] = 'Your current password is incorrect.';
        if (strlen($new) < 8) $errors['password'][] = 'Your new password must be at least 8 characters.';
        if ($new !== $confirm) $errors['password'][] = 'New passwords do not match.';
        if (!$errors['password']) {
            try {
                db()->prepare('UPDATE users SET password_hash = :hash WHERE id = :id')->execute(['hash' => password_hash($new, PASSWORD_DEFAULT), 'id' => $uid]);
                session_regenerate_id(true);
                // Sign out every other device that was kept signed in; keep this one if it was.
                $kept = remember_cookie_parts() !== null;
                remember_revoke_all($uid);
                if ($kept) remember_issue($uid);
                flash('success', 'Your password has been changed. Other devices have been signed out.'); redirect('settings.php');
            } catch (PDOException $ex) { $errors['password'][] = 'Your password could not be changed. Please try again.'; }
        }
    }

    elseif ($form === 'delete') {
        if (!password_verify((string)($_POST['delete_password'] ?? ''), $user['password_hash'])) $errors['delete'][] = 'Password is incorrect. Your account was not deleted.';
        else {
            try {
                db()->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $uid]);
                delete_avatar($user['avatar']);
                remember_forget();
                $_SESSION = [];
                session_regenerate_id(true);
                flash('success', 'Your account and all of its data have been deleted.'); redirect('login.php');
            } catch (PDOException $ex) { $errors['delete'][] = 'Your account could not be deleted. Please try again.'; }
        }
    }
}

function form_errors(array $list): void {
    if (!$list) return;
    echo '<div class="alert alert-error" role="alert"><ul>';
    foreach ($list as $msg) echo '<li>' . e($msg) . '</li>';
    echo '</ul></div>';
}

$page_title = 'Settings';
include __DIR__ . '/includes/header.php'; ?>
<section class="page">
  <div class="container narrow">
    <div class="page-head">
      <div>
        <h1>Settings</h1>
        <p>Manage your profile, interests, password and account.</p>
      </div>
    </div>
    <?php display_flash(); ?>

    <div class="panel settings-block" id="profile">
      <div class="settings-intro">
        <h2>Profile</h2>
        <p class="muted">Your photo, name, bio and interests appear on your public profile. You sign in with this email.</p>
      </div>
      <div>
        <form class="photo-editor pe-row" method="post" action="avatar.php" enctype="multipart/form-data" data-photo-editor>
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="redirect" value="settings.php">
          <label class="pe-target" for="settings-photo">
            <?= avatar_html($user['avatar'], $user['name'], 'avatar avatar-xl') ?>
            <span class="pe-overlay"><?= icon('camera', 20) ?></span>
            <span class="pe-uploading" aria-hidden="true"><span class="spinner"></span></span>
          </label>
          <div class="pe-actions">
            <div class="pe-buttons">
              <label class="btn btn-secondary btn-sm" for="settings-photo"><?= icon('camera', 15) ?><span data-photo-label><?= $user['avatar'] ? 'Change photo' : 'Upload photo' ?></span></label>
              <button class="text-btn" type="submit" name="action" value="remove" data-photo-remove<?= $user['avatar'] ? '' : ' hidden' ?>>Remove</button>
            </div>
            <p class="hint" data-photo-status>JPG, PNG or WebP, up to 2 MB.</p>
          </div>
          <input class="sr-only" type="file" id="settings-photo" name="avatar" accept="image/jpeg,image/png,image/webp" data-photo-input>
          <noscript><button class="btn btn-primary btn-sm" type="submit" name="action" value="upload">Save photo</button></noscript>
        </form>
        <?php form_errors($errors['profile']); ?>
        <form method="post" action="settings.php#profile" novalidate>
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="form" value="profile">
          <div class="field"><label for="name">Full name</label><input id="name" name="name" type="text" autocomplete="name" maxlength="100" value="<?= e($name) ?>" required></div>
          <div class="field"><label for="email">Email address</label><input id="email" name="email" type="email" autocomplete="email" maxlength="190" value="<?= e($email) ?>" required></div>
          <div class="field"><label for="bio">About you</label><textarea id="bio" name="bio" rows="4" maxlength="500" placeholder="What are you learning or building? What can you help others with?"><?= e($bio) ?></textarea><p class="hint">Shown on your public profile. Up to 500 characters.</p></div>
          <div class="field-row">
            <div class="field"><label for="location">Town or city</label><input id="location" name="location" type="text" maxlength="100" placeholder="Freetown" value="<?= e($location) ?>"></div>
            <div class="field"><label for="skill_level">Experience</label>
              <select id="skill_level" name="skill_level"><?php foreach (LEVELS as $key => $label): ?><option value="<?= e($key) ?>"<?= $level === $key ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select>
            </div>
          </div>
          <fieldset class="field interests-field">
            <legend>Interests</legend>
            <p class="hint">Your dashboard recommends events, resources and mentors that match these.</p>
            <?= interest_picker($picked) ?>
          </fieldset>
          <label class="toggle-row" for="email_reminders">
            <input type="checkbox" id="email_reminders" name="email_reminders" value="1"<?= $email_reminders ? ' checked' : '' ?>>
            <span><span class="check-label">Email me event reminders</span><span class="check-hint">Emails the day before, about an hour before, and when each event you registered for starts. You always get them as notifications on the site too.</span></span>
          </label>
          <?php if ($was_approved): ?>
          <label class="toggle-row" for="is_mentor">
            <input type="checkbox" id="is_mentor" name="is_mentor" value="1"<?= $is_mentor ? ' checked' : '' ?>>
            <span><span class="check-label">List me as a mentor</span><span class="check-hint">You are an approved mentor. Untick to pause: you stop appearing in the mentor list, and you can switch back on any time.</span></span>
          </label>
          <div class="field"><label for="mentor_capacity">Mentees at a time</label>
            <select id="mentor_capacity" name="mentor_capacity" style="max-width: 140px"><?php for ($c = 1; $c <= 10; $c++): ?><option value="<?= $c ?>"<?= $capacity === $c ? ' selected' : '' ?>><?= $c ?></option><?php endfor; ?></select>
          </div>
          <?php else: ?>
          <input type="hidden" name="mentor_capacity" value="<?= $capacity ?>">
          <div class="toggle-row" style="cursor:default"><span class="st-icon" style="flex:none"><?= icon('star') ?></span>
            <span><span class="check-label">Want to mentor?</span><span class="check-hint">Mentors pass a short technical test and are approved by an organiser. <a class="link" href="mentor_apply.php">Apply to become a mentor</a></span></span></div>
          <?php endif; ?>
          <div class="form-actions"><button class="btn btn-primary" type="submit">Save changes</button><a class="btn btn-ghost" href="profile.php">View public profile</a></div>
        </form>
      </div>
    </div>

    <div class="panel settings-block" id="password">
      <div class="settings-intro">
        <h2>Password</h2>
        <p class="muted">Use at least 8 characters. You will stay signed in on this device.</p>
      </div>
      <div>
        <?php form_errors($errors['password']); ?>
        <form method="post" action="settings.php#password" novalidate>
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="form" value="password">
          <div class="field"><label for="current_password">Current password</label><div class="password-wrap"><input id="current_password" name="current_password" type="password" autocomplete="current-password" required><button class="show-password" type="button" data-toggle-password="current_password" aria-label="Show password">Show</button></div></div>
          <div class="field"><label for="new_password">New password</label><div class="password-wrap"><input id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="8" required><button class="show-password" type="button" data-toggle-password="new_password" aria-label="Show password">Show</button></div></div>
          <div class="field"><label for="confirm_password">Confirm new password</label><div class="password-wrap"><input id="confirm_password" name="confirm_password" type="password" autocomplete="new-password" required><button class="show-password" type="button" data-toggle-password="confirm_password" aria-label="Show password">Show</button></div></div>
          <button class="btn btn-primary" type="submit">Change password</button>
        </form>
      </div>
    </div>

    <div class="panel settings-block danger" id="delete">
      <div class="settings-intro">
        <h2>Delete account</h2>
        <p class="muted">Permanently removes your account, tutorial progress, event registrations, mentorships and sign-in history. Your forum posts stay, shown as a former member. This cannot be undone.</p>
      </div>
      <div>
        <?php form_errors($errors['delete']); ?>
        <form method="post" action="settings.php#delete" novalidate>
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="form" value="delete">
          <div class="field"><label for="delete_password">Enter your password to confirm</label><input id="delete_password" name="delete_password" type="password" autocomplete="current-password" required></div>
          <button class="btn btn-danger" type="submit">Delete my account</button>
        </form>
      </div>
    </div>
  </div>
</section>
<?php include __DIR__ . '/includes/footer.php'; ?>
