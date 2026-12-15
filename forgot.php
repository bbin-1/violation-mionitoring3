<?php
declare(strict_types=1);

// Public page: ask for a password reset link by email.
if ($user) {
    redirect('dashboard');
}

$errors = [];
$email = '';
$done = false;
$emailReady = mail_enabled() && trim((string)settings()['mail']['base_url']) !== '';

if (is_post()) {
    csrf_verify();
    $email = strtolower(p('email'));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter the email address of your account.';
    } elseif ($emailReady) {
        $found = null;
        foreach (db_read('users') as $u) {
            if (strtolower($u['email']) === $email && $u['active']) {
                $found = $u;
            }
        }
        if ($found) {
            $token = bin2hex(random_bytes(32));
            $allowed = db_mutate('resets', function (array &$rows) use ($found, $token) {
                $rows = array_values(array_filter($rows, fn($r) => $r['expires'] > time()));
                $recent = count(array_filter($rows, fn($r) => $r['user_id'] === $found['id'] && $r['created'] > time() - 3600));
                if ($recent >= 3) {
                    return false; // at most 3 requests per hour per account
                }
                $rows[] = ['user_id' => $found['id'], 'hash' => hash('sha256', $token), 'expires' => time() + RESET_MINUTES * 60, 'created' => time()];
                return true;
            });
            if ($allowed) {
                email_user($found, '[' . APP_NAME . '] Reset your password',
                    "We received a request to reset your password.\n\nChoose a new password here (the link works for " . RESET_MINUTES . " minutes):\n"
                    . abs_url(url('reset', ['token' => $token])) . "\n\nIf you did not ask for this, you can ignore this email. Your password will not change.");
            }
        }
        audit('Password reset requested', 'Email: ' . mb_substr($email, 0, 80), null, $found);
        $done = true; // same message whether or not the account exists
    }
}

auth_start('Forgot password', 'Forgot your password?', 'Enter your account email and we will send you a link to choose a new one.');
if ($done): ?>
  <div class="alert alert-success" role="status"><?= icon('check') ?><span>If an account exists for that email, a reset link is on its way. It works for <?= RESET_MINUTES ?> minutes.</span></div>
  <a class="btn btn-outline btn-block" href="<?= e(url('login')) ?>">Back to sign in</a>
<?php else: ?>
  <?php if (!$emailReady): ?>
    <div class="alert alert-warn"><?= icon('alert') ?><span>Password reset by email is not set up yet. Please ask the administrator to reset your password.</span></div>
  <?php endif; ?>
  <form method="post" class="stack" novalidate>
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus <?= $emailReady ? '' : 'disabled' ?>>
      <?= field_error($errors, 'email') ?>
    </div>
    <button type="submit" class="btn btn-primary btn-block" <?= $emailReady ? '' : 'disabled' ?>>Send reset link</button>
    <a class="btn btn-outline btn-block" href="<?= e(url('login')) ?>">Back to sign in</a>
  </form>
<?php endif;
auth_end();
