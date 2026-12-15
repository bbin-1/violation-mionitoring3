<?php
declare(strict_types=1);

// Public page: choose a new password using the link from the email.
if ($user) {
    redirect('dashboard');
}

$token = (string)($_POST['token'] ?? $_GET['token'] ?? '');
$hash = hash('sha256', $token);
$target = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    foreach (db_read('resets') as $r) {
        if ($r['expires'] > time() && hash_equals($r['hash'], $hash)) {
            $target = user_by_id($r['user_id']);
        }
    }
}
if ($target && !$target['active']) {
    $target = null;
}

$errors = [];
if ($target && is_post()) {
    csrf_verify();
    $new = (string)($_POST['new'] ?? '');
    $confirm = (string)($_POST['confirm'] ?? '');
    if (strlen($new) < 8) {
        $errors['new'] = 'Use at least 8 characters.';
    }
    if ($new !== $confirm) {
        $errors['confirm'] = 'The passwords do not match.';
    }
    if (!$errors) {
        $uid = $target['id'];
        db_mutate('users', function (array &$rows) use ($uid, $new) {
            foreach ($rows as &$r) {
                if ($r['id'] === $uid) {
                    $r['password_hash'] = password_hash($new, PASSWORD_DEFAULT);
                    $r['must_change'] = false;
                }
            }
        });
        db_mutate('resets', function (array &$rows) use ($uid) { // the link and any other links for this account stop working
            $rows = array_values(array_filter($rows, fn($r) => $r['user_id'] !== $uid));
        });
        audit('Password reset completed', 'Via email link', null, $target);
        flash('success', 'Your password was changed. Please sign in.');
        redirect('login');
    }
}

if (!$target) {
    auth_start('Reset password', 'Link not valid', 'This reset link is invalid or has expired.');
    echo '<a class="btn btn-primary btn-block" href="' . e(url('forgot')) . '">Request a new link</a>';
    auth_end();
    exit;
}

auth_start('Reset password', 'Choose a new password', 'Account: ' . $target['email']);
?>
<form method="post" class="stack" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="token" value="<?= e($token) ?>">
  <div class="field">
    <label for="new">New password</label>
    <input type="password" id="new" name="new" autocomplete="new-password" required autofocus>
    <p class="hint">At least 8 characters.</p>
    <?= field_error($errors, 'new') ?>
  </div>
  <div class="field">
    <label for="confirm">Confirm new password</label>
    <input type="password" id="confirm" name="confirm" autocomplete="new-password" data-match="new" required>
    <?= field_error($errors, 'confirm') ?>
  </div>
  <button type="submit" class="btn btn-primary btn-block">Change password</button>
</form>
<?php auth_end();
