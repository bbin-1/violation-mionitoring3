<?php
declare(strict_types=1);

$id = (int)g('id');
$r = maint_find($user, $id);
if (!$r) {
    abort_page(404, 'Request not found', 'This maintenance request does not exist or you do not have access to it.');
}
$role = $user['role'];
$link = url('maint_view', ['id' => $id]);
$errors = [];
$form = ['reason' => '', 'staff' => '', 'expected' => '', 'instructions' => '', 'note' => '', 'kind' => 'before', 'priority' => $r['priority']];

if (is_post()) {
    csrf_verify();
    $action = p('action');
    if (!in_array($action, maint_allowed($user, $r), true)) {
        flash('error', 'That action is not available for this request right now.');
        redirect('maint_view', ['id' => $id]);
    }
    foreach (['reason', 'staff', 'expected', 'instructions', 'note', 'kind', 'priority'] as $k) {
        if (isset($_POST[$k])) $form[$k] = trim((string)$_POST[$k]);
    }
    $ref = $r['ref'];
    $studentIds = [$r['student_id']];
    $done = null; // success message

    switch ($action) {
        case 'review':
            maint_update($id, ['status' => 'review']);
            maint_log($id, 'Request is under review.', true, $user, 'review');
            notify($studentIds, 'Your maintenance request ' . $ref . ' is currently under review.', $link);
            $done = 'Marked as under review.';
            break;
        case 'approve':
            maint_update($id, ['status' => 'approved']);
            maint_log($id, 'Request approved.', true, $user, 'approve');
            notify($studentIds, 'Your maintenance request ' . $ref . ' has been approved.', $link);
            notify(maint_admin_ids(), 'Maintenance task ' . $ref . ' is approved and needs assignment.', $link);
            $done = 'Request approved. You can now assign personnel.';
            break;
        case 'reject':
            if (mb_strlen($form['reason']) < 5 || mb_strlen($form['reason']) > 300) {
                $errors['reject'] = 'Give the student a reason (5–300 characters).';
                break;
            }
            maint_update($id, ['status' => 'rejected', 'reject_reason' => $form['reason']]);
            maint_log($id, 'Request rejected: ' . $form['reason'], true, $user, 'reject');
            notify($studentIds, 'Your maintenance request ' . $ref . ' was not accepted. Reason: ' . $form['reason'], $link);
            $done = 'Request rejected.';
            break;
        case 'assign':
            $staff = null;
            foreach (maint_staff() as $s) {
                if ((string)$s['id'] === $form['staff']) $staff = $s;
            }
            $d = DateTime::createFromFormat('Y-m-d', $form['expected']);
            if (!$staff) $errors['assign_staff'] = 'Choose a maintenance staff member.';
            if (!$d || $d->format('Y-m-d') !== $form['expected']) $errors['assign_date'] = 'Choose the expected completion date.';
            elseif ($form['expected'] < date('Y-m-d')) $errors['assign_date'] = 'The expected date cannot be in the past.';
            if (mb_strlen($form['instructions']) > 500) $errors['assign_instr'] = 'Keep the instructions under 500 characters.';
            if ($errors) break;
            $prev = (int)$r['assigned_to'];
            maint_update($id, ['status' => 'assigned', 'assigned_to' => $staff['id'], 'assigned_name' => $staff['name'], 'assigned_at' => now(),
                'expected_date' => $form['expected'], 'instructions' => $form['instructions'], 'deadline_notified' => false]);
            maint_log($id, ($prev ? 'Reassigned to ' : 'Assigned to ') . $staff['name'] . ', expected by ' . fmt_date($form['expected']) . '.', true, $user, 'assign');
            if ($form['instructions'] !== '') maint_log($id, 'Instructions: ' . $form['instructions'], false, $user, 'instructions');
            if ($prev && $prev !== $staff['id']) {
                notify([$prev], 'Task ' . $ref . ' was reassigned and is no longer yours.', url('maint_requests'));
            }
            notify([$staff['id']], 'A new maintenance task has been assigned to you: ' . $ref . ' (' . $r['title'] . '), due ' . fmt_date($form['expected']) . '.', $link);
            notify($studentIds, 'Your maintenance request ' . $ref . ' has been assigned to our maintenance team.', $link);
            $done = 'Assigned to ' . $staff['name'] . '.';
            break;
        case 'priority':
            if (!isset(MAINT_PRIORITY[$form['priority']])) { $errors['priority'] = 'Choose a priority.'; break; }
            if ($form['priority'] === $r['priority']) { $done = 'Priority is already ' . MAINT_PRIORITY[$r['priority']] . '.'; break; }
            maint_update($id, ['priority' => $form['priority']]);
            maint_log($id, 'Priority changed from ' . MAINT_PRIORITY[$r['priority']] . ' to ' . MAINT_PRIORITY[$form['priority']] . '.', false, $user, 'priority');
            if ((int)$r['assigned_to']) {
                notify([(int)$r['assigned_to']], 'An assigned task has been updated: ' . $ref . ' is now ' . MAINT_PRIORITY[$form['priority']] . ' priority.', $link);
            }
            $done = 'Priority set to ' . MAINT_PRIORITY[$form['priority']] . '.';
            break;
        case 'reopen':
            if (mb_strlen($form['reason']) < 5 || mb_strlen($form['reason']) > 300) {
                $errors['reopen'] = 'Explain what still needs work (5–300 characters).';
                break;
            }
            maint_update($id, ['status' => 'progress', 'completed_at' => null, 'verified' => false, 'deadline_notified' => false]);
            maint_log($id, 'Sent back for more work: ' . $form['reason'], true, $user, 'reopen');
            if ((int)$r['assigned_to']) notify([(int)$r['assigned_to']], 'An assigned task has been updated: ' . $ref . ' was sent back for more work. ' . $form['reason'], $link);
            notify($studentIds, 'Your reported issue ' . $ref . ' needs more repair work and is in progress again.', $link);
            $done = 'Sent back to maintenance.';
            break;
        case 'accept':
            maint_update($id, ['verified' => true]);
            maint_log($id, 'Completed work reviewed and accepted by the administrator.', true, $user, 'accept');
            $done = 'Completion accepted.';
            break;
        case 'start':
            maint_update($id, ['status' => 'progress']);
            maint_log($id, 'Repair work started.', true, $user, 'start');
            notify($studentIds, 'Your reported issue ' . $ref . ' is currently being repaired.', $link);
            notify(maint_admin_ids(), 'Maintenance task ' . $ref . ' is now in progress (' . $user['name'] . ').', $link);
            $done = 'Task marked as in progress.';
            break;
        case 'note':
            if (mb_strlen($form['note']) < 3 || mb_strlen($form['note']) > 1000) {
                $errors['note'] = 'Write a repair note (3–1,000 characters).';
                break;
            }
            maint_log($id, 'Repair note: ' . $form['note'], false, $user, 'note');
            maint_update($id, []);
            $done = 'Note added.';
            break;
        case 'photo':
        case 'complete':
            $errs = [];
            $files = maint_collect_images('repair_photos', $errs);
            $kind = $action === 'complete' ? 'after' : ($form['kind'] === 'after' ? 'after' : 'before');
            if ($errs) { $errors['repair_photos'] = $errs['repair_photos']; break; }
            if ($action === 'photo' && !$files) { $errors['repair_photos'] = 'Choose at least one photo to upload.'; break; }
            if ($action === 'complete') {
                $hasAfter = count(array_filter($r['repairs'], fn($p) => $p['kind'] === 'after')) > 0;
                if (mb_strlen($form['note']) < 5 || mb_strlen($form['note']) > 1000) { $errors['complete'] = 'Describe the completed repair (5–1,000 characters).'; break; }
                if (!$files && !$hasAfter) { $errors['repair_photos'] = 'Add at least one “after” photo before completing the task.'; break; }
            }
            if ($files) {
                $saved = store_uploads($files);
                foreach ($saved as &$s) { $s['kind'] = $kind; $s['at'] = now(); $s['by'] = $user['name']; }
                unset($s);
                maint_update($id, [], function (array &$row) use ($saved) { $row['repairs'] = array_merge($row['repairs'], $saved); });
                maint_log($id, 'Uploaded ' . count($saved) . ' ' . $kind . ' photo' . (count($saved) > 1 ? 's' : '') . '.', false, $user, 'photo');
            }
            if ($action === 'complete') {
                maint_update($id, ['status' => 'completed', 'completed_at' => now(), 'completion_note' => $form['note'], 'verified' => false]);
                maint_log($id, 'Repair completed: ' . $form['note'], true, $user, 'complete');
                notify($studentIds, 'Your maintenance request ' . $ref . ' has been completed.', $link);
                notify(maint_admin_ids(), 'A maintenance task has been marked completed: ' . $ref . ' (' . $user['name'] . '). Please review it.', $link);
                $done = 'Task marked as completed. The administrator will review it.';
            } else {
                $done = 'Photos uploaded.';
            }
            break;
    }
    if ($done !== null && !$errors) {
        audit('Maintenance: ' . $action, $ref . ' — ' . $done);
        flash('success', $done);
        redirect('maint_view', ['id' => $id]);
    }
    $r = maint_find($user, $id) ?? $r;
}

$allowed = maint_allowed($user, $r);
$history = maint_history($id, $role === 'student');
$open = in_array($r['status'], MAINT_OPEN, true);
$showRepairs = $r['repairs'] && ($role !== 'student' || $r['status'] === 'completed');
$order = ['pending', 'review', 'approved', 'assigned', 'progress', 'completed'];
$stepNames = ['Submitted', 'Under review', 'Approved', 'Assigned', 'In progress', 'Completed'];
$idx = array_search($r['status'], $order, true);
$staff = maint_staff();

layout_start($r['ref'], $r['title'], '<a class="btn btn-outline" href="' . e(url('maint_requests')) . '">Back to list</a>');
if ($errors) echo '<div class="alert alert-error" role="alert">' . icon('alert') . '<span>Please fix the highlighted fields and try again.</span></div>';
if ($r['status'] === 'rejected') {
    echo '<div class="alert alert-error">' . icon('alert') . '<span><strong>Not accepted.</strong> ' . e($r['reject_reason']) . '</span></div>';
} else {
    echo '<ol class="steps" aria-label="Repair progress">';
    foreach ($stepNames as $i => $label) {
        $cls = $i < $idx || $r['status'] === 'completed' ? 'is-done' : ($i === $idx ? 'is-current' : '');
        echo '<li class="' . $cls . '"><span class="step-dot">' . ($cls === 'is-done' ? icon('check') : $i + 1) . '</span><span>' . e($label) . '</span></li>';
    }
    echo '</ol>';
}
$thumbs = function (array $list, string $set) use ($id) {
    $h = '<ul class="thumbs">';
    foreach ($list as $i => $p) {
        $src = e(url('maint_file', ['id' => $id, 'set' => $set, 'i' => $i]));
        $h .= '<li><a href="' . $src . '" target="_blank" rel="noopener"><img src="' . $src . '" alt="' . e($p['name']) . '" loading="lazy"></a>'
            . (isset($p['kind']) ? '<span class="badge badge-neutral">' . e(ucfirst($p['kind'])) . '</span>' : '') . '</li>';
    }
    return $h . '</ul>';
};
?>
<div class="split">
  <div class="stack-lg">
    <section class="card">
      <div class="card-head"><h2>Request details</h2><span class="badges"><?= maint_priority_badge($r['priority']) ?> <?= maint_badge($r['status']) ?></span></div>
      <dl class="details">
        <div><dt>Issue category</dt><dd><?= e($r['category']) ?></dd></div>
        <div><dt>Building / location</dt><dd><?= e(maint_place($r)) ?></dd></div>
        <div><dt>Date reported</dt><dd><?= e(fmt_date($r['date'])) ?></dd></div>
        <div><dt>Submitted</dt><dd><?= e(fmt_datetime($r['created_at'])) ?></dd></div>
        <?php if ($role !== 'student'): ?><div><dt>Reported by</dt><dd><?= e($r['student_name']) ?><?= $r['student_no'] !== '' ? ' (' . e($r['student_no']) . ')' : '' ?></dd></div><?php endif; ?>
        <div><dt>Assigned to</dt><dd><?= $r['assigned_name'] !== '' ? e($r['assigned_name']) : '<span class="muted">Not assigned yet</span>' ?></dd></div>
        <?php if ($r['expected_date'] !== ''): ?><div><dt>Expected completion</dt><dd><?= e(fmt_date($r['expected_date'])) ?></dd></div><?php endif; ?>
        <?php if ($r['completed_at']): ?><div><dt>Completed</dt><dd><?= e(fmt_datetime($r['completed_at'])) ?><?= $r['verified'] ? ' <span class="badge badge-resolved">Reviewed</span>' : '' ?></dd></div><?php endif; ?>
      </dl>
      <h3>Description</h3>
      <p class="prose"><?= nl2br(e($r['description'])) ?></p>
      <?php if ($r['instructions'] !== '' && $role !== 'student'): ?><h3>Instructions for maintenance</h3><p class="prose"><?= nl2br(e($r['instructions'])) ?></p><?php endif; ?>
      <h3>Photo evidence</h3>
      <?= $r['photos'] ? $thumbs($r['photos'], 'photos') : '<p class="muted">No photos.</p>' ?>
    </section>

    <?php if ($r['status'] === 'completed'): ?>
    <section class="card card-note">
      <h2>Repair completed</h2>
      <p class="prose"><?= nl2br(e($r['completion_note'])) ?></p>
    </section>
    <?php endif; ?>
    <?php if ($showRepairs): ?>
    <section class="card">
      <h2>Repair photos</h2>
      <?= $thumbs($r['repairs'], 'repair') ?>
    </section>
    <?php endif; ?>

    <?php if ($allowed && $role === 'admin'): ?>
    <section class="card" id="assign">
      <h2>Manage request</h2>
      <?php if (in_array('review', $allowed, true) || in_array('approve', $allowed, true) || in_array('reject', $allowed, true)): ?>
      <div class="action-row">
        <?php if (in_array('review', $allowed, true)): ?>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="review"><button class="btn btn-outline" type="submit">Mark under review</button></form>
        <?php endif; ?>
        <?php if (in_array('approve', $allowed, true)): ?>
          <form method="post" data-confirm="Approve this request? The student will be notified."><?= csrf_field() ?><input type="hidden" name="action" value="approve"><button class="btn btn-primary" type="submit">Approve request</button></form>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <?php if (in_array('reject', $allowed, true)): ?>
      <form method="post" class="form" novalidate data-confirm="Reject this request? The student will see your reason.">
        <?= csrf_field() ?><input type="hidden" name="action" value="reject">
        <div class="field"><label for="reject_reason">Reject request <span class="optional">(give the student a reason)</span></label>
          <textarea id="reject_reason" name="reason" rows="2" maxlength="300"><?= ($_POST['action'] ?? '') === 'reject' ? e($form['reason']) : '' ?></textarea><?= field_error($errors, 'reject') ?></div>
        <div class="form-actions"><button class="btn btn-danger" type="submit">Reject request</button></div>
      </form>
      <?php endif; ?>
      <?php if (in_array('assign', $allowed, true)): ?>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="assign">
        <h3 class="form-sub"><?= $r['status'] === 'assigned' ? 'Reassign personnel' : 'Assign personnel' ?></h3>
        <?php if (!$staff): ?><p class="alert alert-warn">No active maintenance personnel yet. Add one under Users (role: Maintenance Personnel).</p><?php endif; ?>
        <div class="form-grid">
          <div class="field"><label for="staff">Maintenance personnel</label>
            <select id="staff" name="staff"><option value="">Select personnel</option>
              <?php foreach ($staff as $s): ?><option value="<?= (int)$s['id'] ?>" <?= ($form['staff'] ?: (string)$r['assigned_to']) === (string)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?>
            </select><?= field_error($errors, 'assign_staff') ?></div>
          <div class="field"><label for="expected">Expected completion date</label>
            <input type="date" id="expected" name="expected" min="<?= e(date('Y-m-d')) ?>" value="<?= e($form['expected'] ?: $r['expected_date']) ?>"><?= field_error($errors, 'assign_date') ?></div>
        </div>
        <div class="field"><label for="instructions">Additional instructions <span class="optional">(optional)</span></label>
          <textarea id="instructions" name="instructions" rows="2" maxlength="500"><?= e($form['instructions'] ?: $r['instructions']) ?></textarea><?= field_error($errors, 'assign_instr') ?></div>
        <div class="form-actions"><button class="btn btn-primary" type="submit" <?= $staff ? '' : 'disabled' ?>><?= $r['status'] === 'assigned' ? 'Save assignment' : 'Assign' ?></button></div>
      </form>
      <?php endif; ?>
      <?php if (in_array('priority', $allowed, true)): ?>
      <form method="post" class="form inline-form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="priority">
        <div class="field"><label for="priority">Priority</label>
          <select id="priority" name="priority"><?php foreach (MAINT_PRIORITY as $k => $l): ?><option value="<?= e($k) ?>" <?= $r['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
        <button class="btn btn-outline" type="submit">Change priority</button>
      </form>
      <?php endif; ?>
      <?php if (in_array('accept', $allowed, true) || in_array('reopen', $allowed, true)): ?>
        <h3 class="form-sub">Review completed work</h3>
        <?php if (in_array('accept', $allowed, true)): ?>
          <form method="post" data-confirm="Accept this repair as complete?"><?= csrf_field() ?><input type="hidden" name="action" value="accept"><button class="btn btn-primary" type="submit"><?= icon('check') ?>Accept completion</button></form>
        <?php endif; ?>
        <form method="post" class="form" novalidate data-confirm="Send this task back to maintenance?">
          <?= csrf_field() ?><input type="hidden" name="action" value="reopen">
          <div class="field"><label for="reopen_reason">Not satisfied? Send back for more work</label>
            <textarea id="reopen_reason" name="reason" rows="2" maxlength="300"></textarea><?= field_error($errors, 'reopen') ?></div>
          <div class="form-actions"><button class="btn btn-outline" type="submit">Send back</button></div>
        </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if ($allowed && $role === 'maintenance'): ?>
    <section class="card">
      <h2>Update repair</h2>
      <?php if (in_array('start', $allowed, true)): ?>
        <form method="post" data-confirm="Mark this task as in progress? The student will be notified."><?= csrf_field() ?><input type="hidden" name="action" value="start"><button class="btn btn-primary" type="submit">Start work</button></form>
      <?php endif; ?>
      <?php if (in_array('note', $allowed, true)): ?>
      <form method="post" class="form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="note">
        <div class="field"><label for="note">Repair note</label><textarea id="note" name="note" rows="2" maxlength="1000"></textarea><?= field_error($errors, 'note') ?></div>
        <div class="form-actions"><button class="btn btn-outline" type="submit">Add note</button></div>
      </form>
      <form method="post" enctype="multipart/form-data" class="form" novalidate>
        <?= csrf_field() ?><input type="hidden" name="action" value="photo">
        <div class="form-grid">
          <div class="field"><label for="kind">Photo type</label><select id="kind" name="kind"><option value="before">Before repair</option><option value="after">After repair</option></select></div>
          <div class="field"><label for="repair_photos">Photos</label><input type="file" id="repair_photos" name="repair_photos[]" multiple accept=".jpg,.jpeg,.png"><?= isset($_POST['action']) && $_POST['action'] === 'photo' ? field_error($errors, 'repair_photos') : '' ?></div>
        </div>
        <div class="form-actions"><button class="btn btn-outline" type="submit">Upload photos</button></div>
      </form>
      <?php endif; ?>
      <?php if (in_array('complete', $allowed, true)): ?>
      <form method="post" enctype="multipart/form-data" class="form" novalidate data-confirm="Mark this repair as completed? The administrator and student will be notified.">
        <?= csrf_field() ?><input type="hidden" name="action" value="complete">
        <h3 class="form-sub">Finish the task</h3>
        <div class="field"><label for="done_note">What was done?</label><textarea id="done_note" name="note" rows="3" maxlength="1000"></textarea><?= field_error($errors, 'complete') ?></div>
        <div class="field"><label for="done_photos">“After” photos <span class="optional">(needed unless you already uploaded one)</span></label>
          <input type="file" id="done_photos" name="repair_photos[]" multiple accept=".jpg,.jpeg,.png"><?= isset($_POST['action']) && $_POST['action'] === 'complete' ? field_error($errors, 'repair_photos') : '' ?></div>
        <div class="form-actions"><button class="btn btn-primary" type="submit"><?= icon('check') ?>Mark as completed</button></div>
      </form>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <div class="stack-lg">
    <section class="card">
      <h2>Activity</h2>
      <ul class="timeline">
        <?php foreach ($history as $h): ?>
          <li><span class="tl-text"><?= e($h['text']) ?></span><small class="muted"><?= e($h['by']) ?> · <?= e(fmt_datetime($h['at'])) ?></small></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>
</div>
<?php layout_end();
