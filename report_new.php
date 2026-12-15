<?php
declare(strict_types=1);

$settings = settings();
$isGuard = $user['role'] === 'security'; // guards may not know who the person is, so those fields are optional
$errors = [];
$v = ['student_name' => '', 'student_no' => '', 'department' => '', 'type' => '', 'custom_type' => '', 'date' => '', 'location' => '', 'description' => '', 'person_description' => '', 'location_id' => '', 'sub_location' => ''];

if (!is_post() && campus_location(g('loc'))) {
    // Opened from a QR code on campus: start with that place already chosen.
    $v['location_id'] = g('loc');
    $v['sub_location'] = in_array(g('sub'), campus_sub_names($v['location_id']), true) ? g('sub') : '';
}

if (is_post()) {
    csrf_verify();
    foreach ($v as $k => $_) {
        $v[$k] = p($k);
    }

    if (($isGuard ? $v['student_name'] !== '' : true) && (mb_strlen($v['student_name']) < 2 || mb_strlen($v['student_name']) > 80)) {
        $errors['student_name'] = $isGuard ? 'Enter the full name (2–80 characters), or leave blank if unknown.' : 'Enter the full name of the student involved.';
    }
    if (($isGuard ? $v['student_no'] !== '' : true) && !preg_match('/^[A-Za-z0-9-]{3,20}$/', $v['student_no'])) {
        $errors['student_no'] = 'Enter a valid student number (letters, numbers and hyphens only).';
    }
    if (($isGuard ? $v['department'] !== '' : true) && !in_array($v['department'], $settings['departments'], true)) {
        $errors['department'] = 'Choose a department.';
    }
    $reportedType = '';
    if (!in_array($v['type'], $settings['violation_types'], true)) {
        $errors['type'] = 'Choose the type of violation.';
    } elseif ($v['type'] === 'Other') {
        $customType = trim($v['custom_type']);
        if (mb_strlen($customType) < 2 || mb_strlen($customType) > 80) {
            $errors['custom_type'] = 'Enter a custom type (2–80 characters).';
        } else {
            $reportedType = $customType;
        }
    } else {
        $reportedType = $v['type'];
    }
    $d = DateTime::createFromFormat('Y-m-d', $v['date']);
    if (!$d || $d->format('Y-m-d') !== $v['date']) {
        $errors['date'] = 'Choose the date the incident happened.';
    } elseif ($v['date'] > date('Y-m-d')) {
        $errors['date'] = 'The incident date cannot be in the future.';
    }
    if (!$isGuard) {
        $v['location_id'] = $v['sub_location'] = '';
    }
    if ($v['location_id'] !== '' && !campus_location($v['location_id'])) {
        $errors['location'] = 'Choose a place on the map.';
    } elseif ($v['sub_location'] !== '' && !in_array($v['sub_location'], campus_sub_names($v['location_id']), true)) {
        $errors['location'] = 'Choose an area that belongs to the selected building.';
    } elseif ($v['location_id'] !== '') {
        if (mb_strlen($v['location']) > 60) {
            $errors['location'] = 'Keep the extra detail under 60 characters.';
        } else {
            $v['location'] = campus_label($v['location_id'], $v['sub_location']) . ($v['location'] !== '' ? ', ' . $v['location'] : '');
        }
    } elseif (mb_strlen($v['location']) < 2 || mb_strlen($v['location']) > 100) {
        $errors['location'] = $isGuard ? 'Select the place on the map, or type where it happened.' : 'Enter where the incident happened.';
    }
    if (mb_strlen($v['description']) < 20) {
        $errors['description'] = 'Describe what happened in at least 20 characters.';
    } elseif (mb_strlen($v['description']) > 2000) {
        $errors['description'] = 'Keep the description under 2,000 characters.';
    }
    $urgent = $isGuard && isset($_POST['urgent']);
    if (!$isGuard) $v['person_description'] = '';
    if (mb_strlen($v['person_description']) > 500) {
        $errors['person_description'] = 'Keep the description under 500 characters.';
    }
    $files = collect_uploads('attachments', $errors);

    if (!$errors) {
        $attachments = store_uploads($files);
        $case = db_mutate('cases', function (array &$rows) use ($v, $reportedType, $user, $attachments, $urgent) {
            $id = next_id($rows);
            $case = [
                'id' => $id, 'ref' => sprintf('VR-%s-%04d', date('Y'), $id), 'reporter_id' => $user['id'],
                'reporter_name' => $user['name'], 'reporter_role' => $user['role'], 'student_name' => $v['student_name'], 'student_no' => strtoupper($v['student_no']),
                'department' => $v['department'], 'type' => $reportedType, 'date' => $v['date'], 'location' => $v['location'],
                'description' => $v['description'], 'attachments' => $attachments, 'status' => 'pending',
                'person_description' => $v['person_description'], 'location_id' => $v['location_id'], 'sub_location' => $v['sub_location'], 'urgent' => $urgent, 'sanction' => '', 'reporter_message' => '',
                'findings' => '', 'recommendation' => '', 'resolved_at' => null, 'ack' => [],
                'history' => [['at' => now(), 'by' => $user['name'], 'text' => 'Report submitted.', 'public' => true]],
                'created_at' => now(), 'updated_at' => now(),
            ];
            $rows[] = $case;
            return $case;
        });
        notify([$user['id']], 'We received your report ' . $case['ref'] . '. Guidance will review it soon.', url('case', ['id' => $case['id']]));
        notify(array_column(active_users_by_role('guidance'), 'id'),
            ($urgent ? 'URGENT: ' : '') . 'New ' . ($isGuard ? 'incident report ' : 'report ') . $case['ref'] . ' (' . $case['type'] . ')' . ($isGuard ? ' from a security guard' : '') . ' is waiting for review.', url('case', ['id' => $case['id']]));
        audit('Submitted report', $case['ref'] . ' (' . $case['type'] . ')' . ($urgent ? ', urgent' : ''), $case['id']);
        flash('success', 'Report submitted. Your reference number is ' . $case['ref'] . '.');
        redirect('case', ['id' => $case['id']]);
    }
}

layout_start($isGuard ? 'New Incident Report' : 'New Violation Report', $isGuard ? 'Report an incident you saw on campus. Guidance will review it.' : 'Tell us what happened. Guidance will review your report.');
if (!$settings['departments'] || !$settings['violation_types']) {
    echo '<div class="alert alert-warn">' . icon('alert') . '<span>Reports cannot be submitted yet because the administrator has not set up departments or violation types.</span></div>';
}
if ($errors) {
    echo '<div class="alert alert-error" role="alert">' . icon('alert') . '<span>Please fix the highlighted fields and try again.</span></div>';
}
?>
<form method="post" enctype="multipart/form-data" class="card form" novalidate>
  <?= csrf_field() ?>
  <h2><?= $isGuard ? 'Person involved' : 'Student involved' ?></h2>
  <?php if ($isGuard): ?><p class="hint">Fill in what you know. If you don’t know the name, describe the person in the details below. Guidance will identify the student.</p><?php endif; ?>
  <div class="form-grid">
    <div class="field">
      <label for="student_name">Full name<?= $isGuard ? ' <span class="optional">(if known)</span>' : '' ?></label>
      <input type="text" id="student_name" name="student_name" value="<?= e($v['student_name']) ?>" <?= $isGuard ? '' : 'required' ?>>
      <?= field_error($errors, 'student_name') ?>
    </div>
    <div class="field">
      <label for="student_no">Student number<?= $isGuard ? ' <span class="optional">(if known)</span>' : '' ?></label>
      <input type="text" id="student_no" name="student_no" value="<?= e($v['student_no']) ?>" data-student-lookup="<?= e(url('student_lookup')) ?>" <?= $isGuard ? '' : 'required' ?>>
      <?= field_error($errors, 'student_no') ?>
    </div>
    <div class="field">
      <label for="department">Department<?= $isGuard ? ' <span class="optional">(if known)</span>' : '' ?></label>
      <select id="department" name="department" <?= $isGuard ? '' : 'required' ?>>
        <option value=""><?= $isGuard ? 'Not sure' : 'Select department' ?></option>
        <?php foreach ($settings['departments'] as $d): ?>
          <option value="<?= e($d) ?>" <?= $v['department'] === $d ? 'selected' : '' ?>><?= e($d) ?></option>
        <?php endforeach; ?>
      </select>
      <?= field_error($errors, 'department') ?>
    </div>
  </div>

  <h2>Incident details</h2>
  <div class="form-grid">
    <div class="field">
      <label for="type"><?= $isGuard ? 'Type of incident' : 'Type of violation' ?></label>
      <select id="type" name="type" required>
        <option value="">Select type</option>
        <?php foreach ($settings['violation_types'] as $t): ?>
          <option value="<?= e($t) ?>" <?= $v['type'] === $t ? 'selected' : '' ?>><?= e($t) ?></option>
        <?php endforeach; ?>
      </select>
      <?= field_error($errors, 'type') ?>
      <div class="field" id="custom-type-field" <?= $v['type'] === 'Other' ? '' : 'hidden' ?>>
        <label for="custom_type">Specify the type</label>
        <input type="text" id="custom_type" name="custom_type" value="<?= e($v['custom_type']) ?>" maxlength="80" <?= $v['type'] === 'Other' ? 'required' : '' ?>>
        <?= field_error($errors, 'custom_type') ?>
      </div>
    </div>
    <div class="field">
      <label for="date">Date of incident</label>
      <input type="date" id="date" name="date" max="<?= e(date('Y-m-d')) ?>" value="<?= e($v['date']) ?>" required>
      <?= field_error($errors, 'date') ?>
    </div>
    <?php if (!$isGuard): ?>
    <div class="field">
      <label for="location">Location</label>
      <input type="text" id="location" name="location" value="<?= e($v['location']) ?>" placeholder="e.g. Room 301, canteen" required>
      <?= field_error($errors, 'location') ?>
    </div>
    <?php endif; ?>
  </div>
  <?php if ($isGuard): ?>
  <h2>Where did it happen?</h2>
  <script type="application/json" id="campus-data"><?= json_encode(campus_js_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
  <div data-map-mode="picker" class="picker">
    <input type="hidden" name="location_id" id="location_id" value="<?= e($v['location_id']) ?>">
    <input type="hidden" name="sub_location" id="sub_location" value="<?= e($v['sub_location']) ?>">
    <?= campus_map_svg() ?>
    <p class="picked"><?= icon('map') ?><span id="picked-place" role="status"></span></p>
    <div class="field" id="sub-wrap" hidden>
      <label for="sub_select">Area inside the building <span class="optional">(optional)</span></label>
      <select id="sub_select"></select>
    </div>
    <div class="field">
      <label for="location">Extra detail <span class="optional">(optional, e.g. room, hallway)</span></label>
      <input type="text" id="location" name="location" value="<?= e($v['location']) ?>" maxlength="100">
      <?= field_error($errors, 'location') ?>
    </div>
  </div>
  <script src="campus_map.js"></script>
  <?php endif; ?>
  <div class="field">
    <label for="description">What happened?</label>
    <textarea id="description" name="description" rows="5" required><?= e($v['description']) ?></textarea>
    <p class="hint"><?= $isGuard ? 'Include what you saw, and describe the person if you don’t know the name (clothing, ID seen, features). At least 20 characters.' : 'Include who was involved and what you saw. At least 20 characters.' ?></p>
    <?= field_error($errors, 'description') ?>
  </div>
  <?php if ($isGuard): ?>
  <div class="field">
    <label for="person_description">Description of the person <span class="optional">(optional)</span></label>
    <textarea id="person_description" name="person_description" rows="2" maxlength="500" placeholder="Clothing, height, ID or uniform details, which gate or building"><?= e($v['person_description']) ?></textarea>
    <?= field_error($errors, 'person_description') ?>
  </div>
  <label class="check"><input type="checkbox" name="urgent" value="1" <?= isset($_POST['urgent']) ? 'checked' : '' ?>> Needs immediate attention <span class="muted">(safety risk or ongoing incident)</span></label>
  <?php endif; ?>
  <div class="field">
    <label for="attachments">Attachments <span class="optional">(optional)</span></label>
    <input type="file" id="attachments" name="attachments[]" multiple accept=".jpg,.jpeg,.png,.pdf,.doc,.docx">
    <p class="hint">Up to 3 files, 5 MB each. JPG, PNG, PDF, DOC or DOCX.</p>
    <?= field_error($errors, 'attachments') ?>
  </div>
  <div class="form-actions">
    <a class="btn btn-outline" href="<?= e(url('dashboard')) ?>">Cancel</a>
    <button type="submit" class="btn btn-primary">Submit report</button>
  </div>
</form>
<?php layout_end();
