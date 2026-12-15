<?php
declare(strict_types=1);

$id = (int)g('id');
$case = find_case($user, $id);
if (!$case) {
    abort_page(404, 'Report not found', 'This report does not exist or you do not have access to it.');
}
$role = $user['role'];
$isGuidance = $role === 'guidance';
$isReporter = is_reporter_role($role);
$settings = settings();
$sanctionOptions = sanction_options();
$errors = [];
$form = [
    'status' => $case['status'], 'findings' => $case['findings'] ?? '', 'recommendation' => $case['recommendation'] ?? '',
    'student_name' => $case['student_name'] ?? '', 'student_no' => $case['student_no'] ?? '', 'department' => $case['department'] ?? '',
    'sanction' => $case['sanction'] ?? '', 'reporter_message' => '',
];
$link = url('case', ['id' => $id]);

if (is_post()) {
    csrf_verify();
    $action = p('action');

    if ($action === 'update' && $isGuidance) {
        $form = [
            'status' => p('status'), 'findings' => p('findings'), 'recommendation' => p('recommendation'),
            'student_name' => p('student_name'), 'student_no' => strtoupper(p('student_no')), 'department' => p('department'),
            'sanction' => p('sanction'), 'reporter_message' => p('reporter_message'),
        ];
        if (!isset(STATUS_LABELS[$form['status']])) {
            $errors['status'] = 'Choose a status.';
        }
        if ($form['student_name'] !== '' && (mb_strlen($form['student_name']) < 2 || mb_strlen($form['student_name']) > 80)) {
            $errors['student_name'] = 'Enter the full name (2–80 characters), or leave blank if unknown.';
        }
        if ($form['student_no'] !== '' && !preg_match('/^[A-Za-z0-9-]{3,20}$/', $form['student_no'])) {
            $errors['student_no'] = 'Enter a valid student number, or leave blank if unknown.';
        }
        if ($form['department'] !== '' && !in_array($form['department'], $settings['departments'], true)) {
            $errors['department'] = 'Choose a department from the list.';
        }
        if (mb_strlen($form['findings']) > 2000) {
            $errors['findings'] = 'Keep the findings under 2,000 characters.';
        }
        if (mb_strlen($form['recommendation']) > 2000) {
            $errors['recommendation'] = 'Keep the recommendation under 2,000 characters.';
        }
        if (mb_strlen($form['reporter_message']) > 500) {
            $errors['reporter_message'] = 'Keep the message under 500 characters.';
        }
        if ($form['sanction'] !== '' && !in_array($form['sanction'], $sanctionOptions, true)) {
            $errors['sanction'] = 'Choose a sanction from the list.';
        }
        if ($form['status'] === 'resolved') {
            if ($form['findings'] === '') {
                $errors['findings'] = 'Enter your findings before resolving this report.';
            }
            if ($form['recommendation'] === '') {
                $errors['recommendation'] = 'Enter a recommendation before resolving this report.';
            }
            if ($form['sanction'] === '') {
                $errors['sanction'] = 'Choose a sanction, or “No sanction”, before resolving this report.';
            }
        }
        if (!$errors) {
            $statusChanged = $form['status'] !== $case['status'];
            $textChanged = $form['findings'] !== ($case['findings'] ?? '') || $form['recommendation'] !== ($case['recommendation'] ?? '');
            $sanctionChanged = $form['sanction'] !== ($case['sanction'] ?? '');
            $idChanged = $form['student_name'] !== ($case['student_name'] ?? '') || $form['student_no'] !== ($case['student_no'] ?? '') || $form['department'] !== ($case['department'] ?? '');
            $deptChanged = $form['department'] !== ($case['department'] ?? '');
            $msg = $form['reporter_message'];
            if (!$statusChanged && !$textChanged && !$sanctionChanged && !$idChanged && $msg === '') {
                flash('info', 'There were no changes to save.');
                redirect('case', ['id' => $id]);
            }
            $oldStatus = $case['status'];
            db_mutate('cases', function (array &$rows) use ($id, $form, $statusChanged, $textChanged, $sanctionChanged, $idChanged, $msg, $oldStatus, $user) {
                foreach ($rows as &$r) {
                    if ($r['id'] !== $id) continue;
                    $r['status'] = $form['status'];
                    $r['findings'] = $form['findings'];
                    $r['recommendation'] = $form['recommendation'];
                    $r['sanction'] = $form['sanction'];
                    $r['student_name'] = $form['student_name'];
                    $r['student_no'] = $form['student_no'];
                    $r['department'] = $form['department'];
                    $r['updated_at'] = now();
                    $r['resolved_at'] = $form['status'] === 'resolved' ? ($r['resolved_at'] ?? now()) : null;
                    if ($statusChanged) {
                        $r['resolved_at'] = $form['status'] === 'resolved' ? now() : null;
                        $r['ack'] = []; // deans acknowledge each status change
                        $r['history'][] = ['at' => now(), 'by' => $user['name'], 'public' => true,
                            'text' => 'Status changed from ' . STATUS_LABELS[$oldStatus] . ' to ' . STATUS_LABELS[$form['status']] . '.'];
                    }
                    if ($textChanged) {
                        $r['history'][] = ['at' => now(), 'by' => $user['name'], 'public' => false, 'text' => 'Findings or recommendation updated.'];
                    }
                    if ($sanctionChanged) {
                        $r['history'][] = ['at' => now(), 'by' => $user['name'], 'public' => false, 'text' => 'Sanction set to “' . ($form['sanction'] ?: 'none') . '”.'];
                    }
                    if ($idChanged) {
                        $r['history'][] = ['at' => now(), 'by' => $user['name'], 'public' => false, 'text' => 'Student details updated.'];
                    }
                    if ($msg !== '') {
                        $r['reporter_message'] = $msg;
                        $r['history'][] = ['at' => now(), 'by' => $user['name'], 'public' => true, 'text' => 'Message from Guidance: ' . $msg];
                    }
                }
            });
            $guardianNote = guardian_notice_send($id, $user);
            $label = STATUS_LABELS[$form['status']];
            if ($statusChanged) {
                notify([$case['reporter_id']], 'Your report ' . $case['ref'] . ' is now ' . $label . '.' . ($msg !== '' ? ' Message from Guidance: ' . $msg : ''), $link);
            } elseif ($msg !== '') {
                notify([$case['reporter_id']], 'Guidance sent a message about your report ' . $case['ref'] . ': ' . $msg, $link);
            }
            // Tell the department's deans when the case moves forward, or when Guidance assigns it a department.
            if (($statusChanged || $deptChanged) && $form['status'] !== 'pending' && $form['department'] !== '') {
                notify(array_column(active_users_by_role('dean', $form['department']), 'id'),
                    'Incident ' . $case['ref'] . ' (' . $form['department'] . ') is now ' . $label . '. Please review and acknowledge.', $link);
            }
            $changes = [];
            if ($statusChanged) $changes[] = 'status ' . STATUS_LABELS[$oldStatus] . ' → ' . $label;
            if ($sanctionChanged) $changes[] = 'sanction “' . ($form['sanction'] ?: 'none') . '”';
            if ($textChanged) $changes[] = 'findings/recommendation';
            if ($idChanged) $changes[] = 'student details';
            if ($msg !== '') $changes[] = 'message to reporter';
            audit($statusChanged ? 'Changed case status' : 'Updated case', $case['ref'] . ': ' . implode(', ', $changes), $id);
            flash('success', 'Case updated.' . ($guardianNote !== '' ? ' ' . $guardianNote : ''));
            redirect('case', ['id' => $id]);
        }
    } elseif ($action === 'ack' && $role === 'dean') {
        db_mutate('cases', function (array &$rows) use ($id, $user) {
            foreach ($rows as &$r) {
                if ($r['id'] === $id && !in_array($user['id'], array_column($r['ack'] ?? [], 'user_id'), true)) {
                    $r['ack'][] = ['user_id' => $user['id'], 'name' => $user['name'], 'at' => now()];
                    $r['history'][] = ['at' => now(), 'by' => $user['name'], 'public' => false, 'text' => 'Acknowledged by ' . $user['name'] . '.'];
                }
            }
        });
        audit('Acknowledged incident', $case['ref'], $id);
        flash('success', 'Thank you. You have acknowledged this incident.');
        redirect('case', ['id' => $id]);
    }
}

if (!is_post() && $case['reporter_id'] !== $user['id']) {
    audit_once('Viewed report', $case['ref'], $id);
}

$acked = in_array($user['id'], array_column($case['ack'] ?? [], 'user_id'), true);
$history = array_reverse($case['history'] ?? []);
if ($isReporter) {
    $history = array_values(array_filter($history, fn($h) => $h['public'] ?? false));
}
$severity = severity_of($case['type']);
$stats = $isGuidance ? offense_stats(db_read('cases'), $case) : null;
$suggest = null;
if ($isGuidance && $stats['known']) {
    $s = suggested_sanction($severity, $stats['offense_no']);
    $suggest = in_array($s, $sanctionOptions, true) ? $s : null;
}
$accessLog = [];
if ($isGuidance) {
    $accessLog = array_slice(array_reverse(array_values(array_filter(db_read('audit'),
        fn($a) => $a['case_id'] === $id && in_array($a['action'], ['Viewed report', 'Downloaded attachment'], true)))), 0, 6);
}
$hasStudent = ($case['student_name'] ?? '') !== '' || ($case['student_no'] ?? '') !== '';
$isGuardCase = ($case['reporter_role'] ?? 'student') === 'security';

layout_start($case['ref'], ($isGuardCase ? 'Incident report: ' : 'Violation report: ') . $case['type'], '<a class="btn btn-outline" href="' . e(url('cases')) . '">Back to list</a>');

if ($errors) {
    echo '<div class="alert alert-error" role="alert">' . icon('alert') . '<span>Please fix the highlighted fields and try again.</span></div>';
}
if (!empty($case['urgent']) && $case['status'] !== 'resolved' && !$isReporter) {
    echo '<div class="alert alert-error">' . icon('alert') . '<span><strong>Urgent:</strong> the security guard asked for immediate attention.</span></div>';
}
if ($role === 'dean' && !$acked) {
    echo '<div class="alert alert-warn">' . icon('alert') . '<span>This incident is waiting for your acknowledgment.</span></div>';
}

// Progress steps
$step = ['pending' => 1, 'review' => 2, 'resolved' => 3][$case['status']];
$steps = ['Submitted', 'Under review', 'Resolved'];
?>
<ol class="steps" aria-label="Report progress">
  <?php foreach ($steps as $i => $label): $n = $i + 1; ?>
    <li class="<?= $n < $step || ($n === 3 && $step === 3) ? 'is-done' : ($n === $step ? 'is-current' : '') ?>">
      <span class="step-dot"><?= $n < $step || ($n === 3 && $step === 3) ? icon('check') : $n ?></span><span><?= e($label) ?></span>
    </li>
  <?php endforeach; ?>
</ol>

<div class="split">
  <div class="stack-lg">
    <section class="card">
      <div class="card-head"><h2>Report details</h2><span class="badges"><?php if (!empty($case['urgent']) && !$isReporter): ?><span class="badge badge-urgent">Urgent</span> <?php endif; ?><?= status_badge($case['status']) ?></span></div>
      <dl class="details">
        <div><dt><?= $isGuardCase ? 'Person involved' : 'Student involved' ?></dt><dd><?= $hasStudent ? e(student_label($case)) : '<span class="muted">Not identified yet</span>' ?></dd></div>
        <div><dt>Department</dt><dd><?= $case['department'] !== '' ? e($case['department']) : '<span class="muted">Not identified yet</span>' ?></dd></div>
        <div><dt>Violation type</dt><dd><?= e($case['type']) ?><?= !$isReporter ? ' ' . severity_badge($severity) : '' ?></dd></div>
        <div><dt>Date of incident</dt><dd><?= e(fmt_date($case['date'])) ?></dd></div>
        <div><dt>Location</dt><dd><?= e($case['location']) ?></dd></div>
        <div><dt>Submitted</dt><dd><?= e(fmt_datetime($case['created_at'])) ?></dd></div>
        <?php if (!$isReporter): ?><div><dt>Reported by</dt><dd><?= e($case['reporter_name']) ?> <span class="badge badge-neutral"><?= e(ROLE_LABELS[$case['reporter_role'] ?? 'student']) ?></span></dd></div><?php endif; ?>
      </dl>
      <?php if (($case['person_description'] ?? '') !== ''): ?>
        <h3>Description of the person</h3>
        <p class="prose"><?= nl2br(e($case['person_description'])) ?></p>
      <?php endif; ?>
      <h3>What happened</h3>
      <p class="prose"><?= nl2br(e($case['description'])) ?></p>
      <h3>Attachments</h3>
      <?php if (!empty($case['attachments'])): ?>
        <ul class="files">
          <?php foreach ($case['attachments'] as $i => $a): ?>
            <li><?= icon('clip') ?><span><?= e($a['name']) ?> <small class="muted">(<?= e(fmt_size((int)$a['size'])) ?>)</small></span>
              <a class="link" href="<?= e(url('file', ['case' => $id, 'i' => $i])) ?>">Download</a></li>
          <?php endforeach; ?>
        </ul>
      <?php else: ?><p class="muted">No files attached.</p><?php endif; ?>
    </section>

    <?php if ($isGuidance): ?>
    <section class="card">
      <h2>Update case</h2>
      <form method="post" class="form" novalidate
            data-confirm-field="status" data-confirm-value="resolved"
            data-confirm="Mark this report as resolved? The reporter and the department head will be notified, and this counts toward the student’s offense history.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="update">
        <h3 class="form-sub">Student details</h3>
        <p class="hint">Complete these if the reporter did not know who was involved. Setting the department lets that department’s dean see the case.</p>
        <div class="form-grid">
          <div class="field">
            <label for="student_name">Full name</label>
            <input type="text" id="student_name" name="student_name" value="<?= e($form['student_name']) ?>">
            <?= field_error($errors, 'student_name') ?>
          </div>
          <div class="field">
            <label for="student_no">Student number</label>
            <input type="text" id="student_no" name="student_no" value="<?= e($form['student_no']) ?>">
            <?= field_error($errors, 'student_no') ?>
          </div>
          <div class="field">
            <label for="department">Department</label>
            <select id="department" name="department">
              <option value="">Not identified</option>
              <?php foreach ($settings['departments'] as $d): ?><option value="<?= e($d) ?>" <?= $form['department'] === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
            </select>
            <?= field_error($errors, 'department') ?>
          </div>
        </div>
        <h3 class="form-sub">Case outcome</h3>
        <div class="form-grid">
          <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
              <?php foreach (STATUS_LABELS as $k => $label): ?>
                <option value="<?= e($k) ?>" <?= $form['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'status') ?>
          </div>
          <div class="field">
            <label for="sanction">Sanction</label>
            <select id="sanction" name="sanction">
              <option value="">Choose sanction</option>
              <?php foreach ($sanctionOptions as $s): ?><option value="<?= e($s) ?>" <?= $form['sanction'] === $s ? 'selected' : '' ?>><?= e($s) ?></option><?php endforeach; ?>
            </select>
            <?php if ($suggest): ?><p class="hint">Suggested: <strong><?= e($suggest) ?></strong> (<?= e(SEVERITY_LABELS[$severity]) ?> violation, <?= e(ordinal($stats['offense_no'])) ?> offense). You can choose another.</p>
            <?php else: ?><p class="hint">Required when the report is resolved.</p><?php endif; ?>
            <?= field_error($errors, 'sanction') ?>
          </div>
        </div>
        <div class="field">
          <label for="findings">Investigation findings</label>
          <textarea id="findings" name="findings" rows="4"><?= e($form['findings']) ?></textarea>
          <p class="hint">Required when the report is resolved.</p>
          <?= field_error($errors, 'findings') ?>
        </div>
        <div class="field">
          <label for="recommendation">Recommendation</label>
          <textarea id="recommendation" name="recommendation" rows="4"><?= e($form['recommendation']) ?></textarea>
          <?= field_error($errors, 'recommendation') ?>
        </div>
        <div class="field">
          <label for="reporter_message">Message to the reporter <span class="optional">(optional)</span></label>
          <textarea id="reporter_message" name="reporter_message" rows="2" maxlength="500"><?= e($form['reporter_message']) ?></textarea>
          <p class="hint">Shown on their report and sent as a notification. Do not include findings or sanctions.</p>
          <?= field_error($errors, 'reporter_message') ?>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary">Save changes</button></div>
      </form>
    </section>
    <?php elseif ($role === 'dean'): ?>
    <section class="card">
      <h2>Investigation result</h2>
      <h3>Findings</h3>
      <p class="prose"><?= $case['findings'] !== '' ? nl2br(e($case['findings'])) : '<span class="muted">Not provided yet.</span>' ?></p>
      <h3>Recommendation</h3>
      <p class="prose"><?= $case['recommendation'] !== '' ? nl2br(e($case['recommendation'])) : '<span class="muted">Not provided yet.</span>' ?></p>
      <h3>Sanction</h3>
      <p class="prose"><?= ($case['sanction'] ?? '') !== '' ? e($case['sanction']) : '<span class="muted">Not decided yet.</span>' ?></p>
    </section>
    <?php endif; ?>
  </div>

  <div class="stack-lg">
    <?php if ($isReporter && ($case['reporter_message'] ?? '') !== ''): ?>
    <section class="card card-note">
      <h2>Message from Guidance</h2>
      <p class="prose"><?= nl2br(e($case['reporter_message'])) ?></p>
    </section>
    <?php endif; ?>

    <?php if ($isGuidance && in_array($severity, ['major', 'grave'], true)): ?>
    <section class="card">
      <h2>Parent or guardian notice</h2>
      <?php $gs = student_by_number((string)$case['student_no']); ?>
      <?php if (!empty($case['guardian_notice'])): ?>
        <p>Emailed on <?= e(fmt_datetime($case['guardian_notice']['at'])) ?> to <?= e($case['guardian_notice']['to']) ?>.</p>
      <?php elseif (empty(settings()['mail']['guardian_notice'])): ?>
        <p class="muted">Guardian emails are turned off in System Settings.</p>
      <?php elseif (!$gs || empty($gs['guardian_email'])): ?>
        <p class="muted">No parent or guardian email is saved for this student. Ask the administrator to add one.</p>
      <?php else: ?>
        <p class="muted">An email to <?= e($gs['guardian_email']) ?> is sent once this case is resolved with a sanction.</p>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($isGuidance): ?>
    <section class="card">
      <h2>Student history</h2>
      <?php if (!$stats['known']): ?>
        <p class="muted">Add the student number to see this student’s offense history.</p>
      <?php else: ?>
        <p>This would be offense <strong>#<?= $stats['offense_no'] ?></strong> for <?= e($case['student_name'] ?: $case['student_no']) ?>.
          <?= count($stats['prior']) ? 'Earlier offenses:' : 'No earlier offenses on record.' ?></p>
        <?php if ($stats['prior']): ?>
          <ul class="plain">
            <?php foreach ($stats['prior'] as $pc): ?>
              <li><a class="link" href="<?= e(url('case', ['id' => $pc['id']])) ?>"><?= e($pc['ref']) ?></a> · <?= e($pc['type']) ?><br><small class="muted"><?= e($pc['sanction']) ?> · <?= e(fmt_date($pc['resolved_at'])) ?></small></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <p><a class="link" href="<?= e(url('student_record', ['no' => $case['student_no']])) ?>">Open full student record</a></p>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($role === 'dean'): ?>
    <section class="card">
      <h2>Acknowledgment</h2>
      <?php if ($acked): ?>
        <p class="muted">You acknowledged this incident.</p>
      <?php else: ?>
        <p class="muted">Confirm that you have seen this incident.</p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="ack">
          <button type="submit" class="btn btn-primary btn-block"><?= icon('check') ?>Acknowledge</button></form>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($isGuidance && !empty($case['ack'])): ?>
    <section class="card">
      <h2>Acknowledged by</h2>
      <ul class="plain">
        <?php foreach ($case['ack'] as $a): ?><li><strong><?= e($a['name']) ?></strong><br><small class="muted"><?= e(fmt_datetime($a['at'])) ?></small></li><?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <section class="card">
      <h2>Activity</h2>
      <ul class="timeline">
        <?php foreach ($history as $h): ?>
          <li><span class="tl-text"><?= e($h['text']) ?></span><small class="muted"><?= e($h['by']) ?> · <?= e(fmt_datetime($h['at'])) ?></small></li>
        <?php endforeach; ?>
      </ul>
    </section>

    <?php if ($accessLog): ?>
    <section class="card">
      <h2>Who opened this report</h2>
      <ul class="plain">
        <?php foreach ($accessLog as $a): ?><li><strong><?= e($a['user_name']) ?></strong> <span class="muted">· <?= e($a['action']) ?></span><br><small class="muted"><?= e(fmt_datetime($a['at'])) ?></small></li><?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>
  </div>
</div>
<?php layout_end();
