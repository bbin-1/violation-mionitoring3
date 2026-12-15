<?php
declare(strict_types=1);

$errors = [];
$v = ['title' => '', 'category' => '', 'location_id' => '', 'sub_location' => '', 'area' => '', 'description' => '', 'date' => date('Y-m-d')];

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
    if (mb_strlen($v['title']) < 5 || mb_strlen($v['title']) > 80) {
        $errors['title'] = 'Give the problem a short title (5–80 characters).';
    }
    if (!in_array($v['category'], MAINT_CATEGORIES, true)) {
        $errors['category'] = 'Choose an issue category.';
    }
    if (!campus_location($v['location_id'])) {
        $errors['location'] = 'Tap the building or gate on the map where the problem is.';
    } elseif ($v['sub_location'] !== '' && !in_array($v['sub_location'], campus_sub_names($v['location_id']), true)) {
        $errors['location'] = 'Choose an area that belongs to the selected building.';
    }
    if (mb_strlen($v['area']) < 2 || mb_strlen($v['area']) > 100) {
        $errors['area'] = 'Tell us the specific area (for example “Room 204” or “2nd floor restroom”).';
    }
    if (mb_strlen($v['description']) < 20) {
        $errors['description'] = 'Describe the problem in at least 20 characters.';
    } elseif (mb_strlen($v['description']) > 2000) {
        $errors['description'] = 'Keep the description under 2,000 characters.';
    }
    $d = DateTime::createFromFormat('Y-m-d', $v['date']);
    if (!$d || $d->format('Y-m-d') !== $v['date']) {
        $errors['date'] = 'Choose the date you noticed the problem.';
    } elseif ($v['date'] > date('Y-m-d')) {
        $errors['date'] = 'The date cannot be in the future.';
    }
    $files = maint_collect_images('photos', $errors);
    if (!$files && !isset($errors['photos'])) {
        $errors['photos'] = 'Add at least one photo of the problem.';
    }
    if (!$errors) {
        foreach (db_read('maintenance') as $x) {
            if ($x['student_id'] === $user['id'] && in_array($x['status'], MAINT_OPEN, true)
                && $x['location_id'] === $v['location_id'] && mb_strtolower($x['title']) === mb_strtolower($v['title'])) {
                $errors['title'] = 'You already reported this problem (' . $x['ref'] . ') and it is still open.';
            }
        }
    }
    if (!$errors) {
        $photos = store_uploads($files);
        $req = db_mutate('maintenance', function (array &$rows) use ($v, $user, $photos) {
            $id = next_id($rows);
            $n = 0;
            foreach ($rows as $x) {
                if (str_starts_with($x['ref'], 'MR-' . date('Y') . '-')) $n++;
            }
            $r = [
                'id' => $id, 'ref' => sprintf('MR-%s-%04d', date('Y'), $n + 1),
                'student_id' => $user['id'], 'student_name' => $user['name'], 'student_no' => $user['student_no'] ?? '',
                'title' => $v['title'], 'category' => $v['category'], 'description' => $v['description'],
                'location_id' => $v['location_id'], 'sub_location' => $v['sub_location'], 'area' => $v['area'],
                'date' => $v['date'], 'photos' => $photos, 'repairs' => [],
                'priority' => 'medium', 'status' => 'pending',
                'assigned_to' => 0, 'assigned_name' => '', 'assigned_at' => null, 'expected_date' => '', 'instructions' => '',
                'reject_reason' => '', 'verified' => false, 'completion_note' => '',
                'created_at' => now(), 'updated_at' => now(), 'completed_at' => null,
            ];
            $rows[] = $r;
            return $r;
        });
        maint_log($req['id'], 'Request submitted.', true, $user, 'submitted');
        $link = url('maint_view', ['id' => $req['id']]);
        notify([$user['id']], 'Your maintenance request ' . $req['ref'] . ' has been submitted.', $link);
        notify(maint_admin_ids(), 'A new maintenance request has been submitted: ' . $req['ref'] . ' (' . $req['category'] . ').', $link);
        audit('Submitted maintenance request', $req['ref'] . ' (' . $req['category'] . ')');
        flash('success', 'Request submitted. Your reference number is ' . $req['ref'] . '.');
        redirect('maint_view', ['id' => $req['id']]);
    }
}

layout_start('Report a Facility Problem', 'Tell us about something broken or damaged on campus. For rule violations, use a violation report instead.',
    '<a class="btn btn-outline" href="' . e(url('maint_requests')) . '">Back to my requests</a>');
if ($errors) {
    echo '<div class="alert alert-error" role="alert">' . icon('alert') . '<span>Please fix the highlighted fields and try again.</span></div>';
}
?>
<form method="post" enctype="multipart/form-data" class="card form" novalidate>
  <?= csrf_field() ?>
  <h2>What is the problem?</h2>
  <div class="form-grid">
    <div class="field">
      <label for="title">Issue title</label>
      <input type="text" id="title" name="title" value="<?= e($v['title']) ?>" maxlength="80" placeholder="e.g. Broken chair in Room 204" required>
      <?= field_error($errors, 'title') ?>
    </div>
    <div class="field">
      <label for="category">Issue category</label>
      <select id="category" name="category" required>
        <option value="">Select category</option>
        <?php foreach (MAINT_CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= $v['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
      </select>
      <?= field_error($errors, 'category') ?>
    </div>
    <div class="field">
      <label for="date">Date reported</label>
      <input type="date" id="date" name="date" max="<?= e(date('Y-m-d')) ?>" value="<?= e($v['date']) ?>" required>
      <?= field_error($errors, 'date') ?>
    </div>
  </div>

  <h2>Where is it?</h2>
  <p class="hint">Tap the building on the campus map, then choose the area inside it if there is one.</p>
  <script type="application/json" id="campus-data"><?= json_encode(campus_js_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
  <div data-map-mode="picker" class="picker">
    <input type="hidden" name="location_id" id="location_id" value="<?= e($v['location_id']) ?>">
    <input type="hidden" name="sub_location" id="sub_location" value="<?= e($v['sub_location']) ?>">
    <?= campus_map_svg() ?>
    <p class="picked"><?= icon('map') ?><span id="picked-place" role="status"></span></p>
    <?= field_error($errors, 'location') ?>
    <div class="field" id="sub-wrap" hidden>
      <label for="sub_select">Area inside the building <span class="optional">(optional)</span></label>
      <select id="sub_select"></select>
    </div>
    <div class="field">
      <label for="area">Specific area</label>
      <input type="text" id="area" name="area" value="<?= e($v['area']) ?>" maxlength="100" placeholder="e.g. Room 204, 2nd floor hallway" required>
      <?= field_error($errors, 'area') ?>
    </div>
  </div>

  <h2>Details</h2>
  <div class="field">
    <label for="description">Description of the problem</label>
    <textarea id="description" name="description" rows="5" required><?= e($v['description']) ?></textarea>
    <?= field_error($errors, 'description') ?>
  </div>
  <div class="field">
    <label for="photos">Photo evidence</label>
    <input type="file" id="photos" name="photos[]" multiple accept=".jpg,.jpeg,.png" required>
    <p class="hint">At least one photo. JPG or PNG, up to <?= MAINT_MAX_PHOTOS ?> photos, 5 MB each.</p>
    <?= field_error($errors, 'photos') ?>
  </div>
  <div class="form-actions">
    <a class="btn btn-outline" href="<?= e(url('maint_requests')) ?>">Cancel</a>
    <button type="submit" class="btn btn-primary">Submit request</button>
  </div>
</form>
<script src="campus_map.js"></script>
<?php layout_end();
