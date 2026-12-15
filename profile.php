<?php
declare(strict_types=1);

$errors = [];
$forced = !empty($user['must_change']);

if (is_post()) {
    csrf_verify();
    $uid = $user['id'];

    if (p('action') === 'prefs') {
        $on = p('email_notify') === '1';
        db_mutate('users', function (array &$rows) use ($uid, $on) {
            foreach ($rows as &$r) {
                if ($r['id'] === $uid) $r['email_notify'] = $on;
            }
        });
        flash('success', $on ? 'Email notifications are on.' : 'Email notifications are off. You will still see notifications in the system.');
        redirect('profile');
    }

    $current = (string)($_POST['current'] ?? '');
    $new = (string)($_POST['new'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
    if (!password_verify($current, $user['password_hash'])) {
        $errors['current'] = 'Your current password is incorrect.';
    }
    if (strlen($new) < 8) {
        $errors['new'] = 'Use at least 8 characters.';
    } elseif ($new === $current) {
        $errors['new'] = 'Choose a password different from your current one.';
    }
    if ($new !== $confirm) {
        $errors['confirm'] = 'The passwords do not match.';
    }
    if (!$errors) {
        db_mutate('users', function (array &$rows) use ($uid, $new) {
            foreach ($rows as &$r) {
                if ($r['id'] === $uid) {
                    $r['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
                    $r['must_change'] = false;
                }
            }
        });
        audit('Changed own password', '');
        flash('success', $forced ? 'Thank you. Your new password is saved.' : 'Your password was changed.');
        redirect($forced ? 'dashboard' : 'profile');
    }
}

$emailOn = ($user['email_notify'] ?? true) !== false;
layout_start('My Profile', 'Your account details and password.');
if ($forced) {
    echo '<div class="alert alert-warn" role="alert">' . icon('alert') . '<span><strong>Please choose a new password to continue.</strong> Your account is using a temporary password.</span></div>';
}
?>
<div class="split split-even">
  <div class="stack-lg">
    <section class="card">
      <h2>Account</h2>
      <dl class="details single">
        <div><dt>Name</dt><dd><?= e($user['name']) ?></dd></div>
        <div><dt>Email</dt><dd><?= e($user['email']) ?></dd></div>
        <div><dt>Role</dt><dd><?= e(ROLE_LABELS[$user['role']]) ?></dd></div>
        <?php if (!empty($user['student_no'])): ?><div><dt>Student number</dt><dd><?= e($user['student_no']) ?></dd></div><?php endif; ?>
        <?php if (!empty($user['department'])): ?><div><dt>Department</dt><dd><?= e($user['department']) ?></dd></div><?php endif; ?>
      </dl>
      <p class="muted small">To change your name, email or role, contact the administrator.</p>
    </section>
    <?php if ($user['role'] !== 'admin'): ?>
    <section class="card">
      <h2>Email notifications</h2>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="prefs">
        <label class="check"><input type="checkbox" name="email_notify" value="1" <?= $emailOn ? 'checked' : '' ?>> Email me when something happens to my reports</label>
        <?php if (!mail_enabled()): ?><p class="hint">Email is not set up by the administrator yet, so no emails are sent for now.</p><?php endif; ?>
        <div class="form-actions"><button type="submit" class="btn btn-outline">Save preference</button></div>
      </form>
    </section>
    <?php endif; ?>
  </div>
  <section class="card">
    <h2>Change password</h2>
    <form method="post" class="form" novalidate>
      <?= csrf_field() ?>
      <div class="field">
        <label for="current"><?= $forced ? 'Temporary password' : 'Current password' ?></label>
        <input type="password" id="current" name="current" autocomplete="current-password" required>
        <?= field_error($errors, 'current') ?>
      </div>
      <div class="field">
        <label for="new">New password</label>
        <input type="password" id="new" name="new" autocomplete="new-password" required>
        <p class="hint">At least 8 characters.</p>
        <?= field_error($errors, 'new') ?>
      </div>
      <div class="field">
        <label for="confirm">Confirm new password</label>
        <input type="password" id="confirm" name="confirm" autocomplete="new-password" data-match="new" required>
        <?= field_error($errors, 'confirm') ?>
      </div>
      <div class="form-actions"><button type="submit" class="btn btn-primary">Change password</button></div>
    </form>
  </section>
</div>
<?php layout_end();
