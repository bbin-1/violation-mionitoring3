<?php
declare(strict_types=1);

$lists = [
    'departments'     => ['title' => 'Departments', 'singular' => 'department', 'hint' => 'Used for students, deans and reports.'],
    'violation_types' => ['title' => 'Violation types', 'singular' => 'violation type', 'hint' => 'Shown in the report form. Set how serious each one is; it guides the suggested sanction.'],
    'sanctions'       => ['title' => 'Sanctions', 'singular' => 'sanction', 'hint' => 'What Guidance picks when resolving a case. “No sanction” is always available.'],
];

/** Counts how many records use a value, so used values cannot be removed. */
function setting_usage(string $list, string $value): int
{
    $n = 0;
    if ($list === 'departments') {
        foreach (db_read('users') as $u) if (($u['department'] ?? '') === $value) $n++;
        foreach (db_read('cases') as $c) if ($c['department'] === $value) $n++;
    } elseif ($list === 'violation_types') {
        foreach (db_read('cases') as $c) if ($c['type'] === $value) $n++;
    } else {
        foreach (db_read('cases') as $c) if (($c['sanction'] ?? '') === $value) $n++;
    }
    return $n;
}

$errors = [];
$old = [];
$mailForm = null;

if (is_post()) {
    csrf_verify();
    $action = p('action');

    if ($action === 'save_mail' || $action === 'test_mail') {
        $cur = settings()['mail'];
        $m = [
            'enabled'    => p('enabled') === '1',
            'from_email' => strtolower(p('from_email')),
            'from_name'  => p('from_name'),
            'host'       => p('host'),
            'port'       => (int)p('port', '587'),
            'encryption' => p('encryption'),
            'username'   => p('username'),
            'password'   => (string)($_POST['password'] ?? '') !== '' ? (string)$_POST['password'] : $cur['password'],
            'base_url'   => p('base_url'),
            'guardian_notice' => p('guardian_notice') === '1',
        ];
        if ($m['from_email'] !== '' && !filter_var($m['from_email'], FILTER_VALIDATE_EMAIL)) $errors['from_email'] = 'Enter a valid email address.';
        if ($m['enabled'] && $m['from_email'] === '') $errors['from_email'] = 'Enter the address emails are sent from.';
        if (mb_strlen($m['from_name']) > 60) $errors['from_name'] = 'Keep the name under 60 characters.';
        if (!in_array($m['encryption'], ['none', 'ssl', 'tls'], true)) $errors['encryption'] = 'Choose an option.';
        if ($m['host'] !== '' && !preg_match('/^[A-Za-z0-9.\-]{1,120}$/', $m['host'])) $errors['host'] = 'Enter the server name only, for example smtp.gmail.com.';
        if ($m['host'] !== '' && ($m['port'] < 1 || $m['port'] > 65535)) $errors['port'] = 'Enter a port between 1 and 65535.';
        if ($m['base_url'] !== '' && !preg_match('#^https?://[^\s]+$#i', $m['base_url'])) $errors['base_url'] = 'Enter a full address starting with http:// or https://';
        $mailForm = $m;

        if (!$errors) {
            db_mutate('settings', function (array &$s) use ($m) {
                $s['mail'] = $m;
            });
            if ($action === 'save_mail') {
                audit('Changed email settings', $m['enabled'] ? 'Email on' : 'Email off');
                flash('success', 'Email settings saved.');
                redirect('settings');
            }
            if (!mail_enabled()) {
                flash('error', 'Turn email on and enter a From address first.');
            } else {
                [$ok, $note] = send_mail($user['email'], '[' . APP_NAME . '] Test email', "This is a test email from " . APP_NAME . ".\nIf you can read this, email notifications are working.");
                audit('Sent test email', $ok ? 'Success' : 'Failed');
                flash($ok ? 'success' : 'error', $ok ? 'Test email sent to ' . $user['email'] . '. Check your inbox.' : 'Test email failed: ' . $note);
            }
            redirect('settings');
        }
    } else {
        $list = p('list');
        $value = p('value');
        if (!isset($lists[$list])) {
            redirect('settings');
        }
        $singular = $lists[$list]['singular'];
        $current = settings()[$list];

        if ($action === 'add') {
            $old[$list] = $value;
            if ($value === '' || mb_strlen($value) > 80) {
                $errors[$list] = 'Enter a name (up to 80 characters).';
            } elseif (in_array(mb_strtolower($value), array_map('mb_strtolower', array_merge($current, $list === 'sanctions' ? ['No sanction'] : [])), true)) {
                $errors[$list] = 'This ' . $singular . ' already exists.';
            } else {
                db_mutate('settings', function (array &$s) use ($list, $value, $current) {
                    $s[$list] = $s[$list] ?? $current;
                    $s[$list][] = $value;
                });
                audit('Changed system settings', 'Added ' . $singular . ': ' . $value);
                flash('success', ucfirst($singular) . ' “' . $value . '” was added.');
                redirect('settings');
            }
        } elseif ($action === 'remove') {
            if (!in_array($value, $current, true)) {
                flash('error', 'That item no longer exists.');
            } elseif (setting_usage($list, $value) > 0) {
                flash('error', '“' . $value . '” is in use and cannot be removed.');
            } else {
                db_mutate('settings', function (array &$s) use ($list, $value, $current) {
                    $s[$list] = array_values(array_filter($s[$list] ?? $current, fn($x) => $x !== $value));
                });
                audit('Changed system settings', 'Removed ' . $singular . ': ' . $value);
                flash('success', ucfirst($singular) . ' “' . $value . '” was removed.');
            }
            redirect('settings');
        } elseif ($action === 'severity' && $list === 'violation_types') {
            $sev = p('severity');
            if (!in_array($value, $current, true) || !isset(SEVERITY_LABELS[$sev])) {
                flash('error', 'Could not save that severity.');
            } else {
                db_mutate('settings', function (array &$s) use ($value, $sev) {
                    $s['type_severity'][$value] = $sev;
                });
                audit('Changed system settings', 'Severity of “' . $value . '” set to ' . SEVERITY_LABELS[$sev]);
                flash('success', '“' . $value . '” is now ' . SEVERITY_LABELS[$sev] . '.');
            }
            redirect('settings');
        }
    }
}

$settings = settings();
$mail = $mailForm ?? $settings['mail'];
$log = array_slice(array_reverse(db_read('mail_log')), 0, 8);
layout_start('System Settings', 'Manage the lists, sanctions and email used across the system.');
if ($errors) {
    echo '<div class="alert alert-error" role="alert">' . icon('alert') . '<span>Please fix the highlighted field and try again.</span></div>';
}
?>
<div class="split split-auto">
<?php foreach ($lists as $key => $meta): ?>
  <section class="card<?= $key === 'violation_types' ? ' card-wide' : '' ?>">
    <h2><?= e($meta['title']) ?></h2>
    <p class="muted"><?= e($meta['hint']) ?></p>
    <form method="post" class="inline-add" novalidate>
      <?= csrf_field() ?><input type="hidden" name="list" value="<?= e($key) ?>"><input type="hidden" name="action" value="add">
      <div class="field grow">
        <label for="add-<?= e($key) ?>" class="sr-only">New <?= e($meta['singular']) ?></label>
        <input type="text" id="add-<?= e($key) ?>" name="value" value="<?= e($old[$key] ?? '') ?>" placeholder="New <?= e($meta['singular']) ?>">
        <?= field_error($errors, $key) ?>
      </div>
      <button type="submit" class="btn btn-primary">Add</button>
    </form>
    <?php if ($settings[$key]): ?>
      <ul class="rows">
        <?php foreach ($settings[$key] as $item): $used = setting_usage($key, $item); ?>
          <li>
            <span class="row-name"><?= e($item) ?><?php if ($used): ?> <small class="muted">· in use (<?= $used ?>)</small><?php endif; ?></span>
            <span class="row-actions">
              <?php if ($key === 'violation_types'): ?>
                <form method="post" class="inline sev-form">
                  <?= csrf_field() ?><input type="hidden" name="list" value="<?= e($key) ?>"><input type="hidden" name="action" value="severity"><input type="hidden" name="value" value="<?= e($item) ?>">
                  <label class="sr-only" for="sev-<?= e(md5($item)) ?>">Severity of <?= e($item) ?></label>
                  <select id="sev-<?= e(md5($item)) ?>" name="severity" class="select-sm">
                    <?php foreach (SEVERITY_LABELS as $k => $label): ?><option value="<?= e($k) ?>" <?= ($settings['type_severity'][$item] ?? 'minor') === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                  </select>
                  <button type="submit" class="btn btn-outline btn-sm">Save</button>
                </form>
              <?php endif; ?>
              <?php if ($used): ?>
                <span class="muted small">Cannot remove</span>
              <?php else: ?>
                <form method="post" class="inline" data-confirm="Remove “<?= e($item) ?>”? This cannot be undone.">
                  <?= csrf_field() ?><input type="hidden" name="list" value="<?= e($key) ?>"><input type="hidden" name="action" value="remove"><input type="hidden" name="value" value="<?= e($item) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                </form>
              <?php endif; ?>
            </span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php else: ?>
      <?= empty_state('Nothing here yet', 'Add the first ' . $meta['singular'] . ' above.') ?>
    <?php endif; ?>
  </section>
<?php endforeach; ?>
</div>

<section class="card">
  <h2>Email notifications</h2>
  <p class="muted">Send an email when a report is filed or its status changes, and let people reset their own password. Use your school’s mail server, or Gmail with an app password.</p>
  <form method="post" class="form" novalidate>
    <?= csrf_field() ?>
    <label class="check"><input type="checkbox" name="enabled" value="1" <?= !empty($mail['enabled']) ? 'checked' : '' ?>> Turn email notifications on</label>
    <label class="check"><input type="checkbox" name="guardian_notice" value="1" <?= !empty($mail['guardian_notice']) ? 'checked' : '' ?>> Email a student’s parent or guardian when a Major or Grave violation is recorded</label>
    <div class="form-grid">
      <div class="field">
        <label for="from_email">From email</label>
        <input type="email" id="from_email" name="from_email" value="<?= e($mail['from_email']) ?>" placeholder="noreply@yourschool.edu.ph">
        <?= field_error($errors, 'from_email') ?>
      </div>
      <div class="field">
        <label for="from_name">From name</label>
        <input type="text" id="from_name" name="from_name" value="<?= e($mail['from_name']) ?>">
        <?= field_error($errors, 'from_name') ?>
      </div>
      <div class="field">
        <label for="base_url">System web address</label>
        <input type="text" id="base_url" name="base_url" value="<?= e($mail['base_url']) ?>" placeholder="https://yourschool.edu.ph/violation-monitoring">
        <p class="hint">Used for links in emails. Required for password reset emails.</p>
        <?= field_error($errors, 'base_url') ?>
      </div>
      <div class="field">
        <label for="host">Mail server (SMTP)</label>
        <input type="text" id="host" name="host" value="<?= e($mail['host']) ?>" placeholder="smtp.gmail.com">
        <p class="hint">Leave blank to use PHP’s built-in mail().</p>
        <?= field_error($errors, 'host') ?>
      </div>
      <div class="field">
        <label for="port">Port</label>
        <input type="text" id="port" name="port" value="<?= e((string)$mail['port']) ?>" inputmode="numeric">
        <?= field_error($errors, 'port') ?>
      </div>
      <div class="field">
        <label for="encryption">Security</label>
        <select id="encryption" name="encryption">
          <option value="tls" <?= $mail['encryption'] === 'tls' ? 'selected' : '' ?>>TLS (port 587)</option>
          <option value="ssl" <?= $mail['encryption'] === 'ssl' ? 'selected' : '' ?>>SSL (port 465)</option>
          <option value="none" <?= $mail['encryption'] === 'none' ? 'selected' : '' ?>>None</option>
        </select>
        <?= field_error($errors, 'encryption') ?>
      </div>
      <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($mail['username']) ?>" autocomplete="off">
      </div>
      <div class="field">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" autocomplete="new-password" placeholder="<?= $mail['password'] !== '' ? '•••••••• (saved)' : '' ?>">
        <p class="hint">Leave blank to keep the saved password.</p>
      </div>
    </div>
    <div class="form-actions">
      <button type="submit" name="action" value="test_mail" class="btn btn-outline">Save and send test email to me</button>
      <button type="submit" name="action" value="save_mail" class="btn btn-primary">Save email settings</button>
    </div>
  </form>
  <?php if ($log): ?>
    <h3>Recent email activity</h3>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Time</th><th>To</th><th>Subject</th><th>Result</th></tr></thead>
      <tbody>
      <?php foreach ($log as $l): ?>
        <tr><td><?= e(fmt_datetime($l['at'])) ?></td><td><?= e($l['to']) ?></td><td><?= e($l['subject']) ?></td>
            <td><?= $l['ok'] ? '<span class="badge badge-resolved">Sent</span>' : '<span class="badge badge-urgent">Failed</span> <small class="muted">' . e($l['note']) . '</small>' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
  <?php endif; ?>
</section>
<?php layout_end();
