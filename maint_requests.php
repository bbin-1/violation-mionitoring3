<?php
declare(strict_types=1);

// One list for three roles: students see their own requests, administrators see all, personnel see their assigned tasks.
$role = $user['role'];
$mode = $page === 'maint_history' ? 'history' : 'open';
$rows = maint_for_user($user);
if ($role === 'maintenance') {
    $rows = array_values(array_filter($rows, fn($r) => $mode === 'history' ? $r['status'] === 'completed' : in_array($r['status'], ['assigned', 'progress'], true)));
}
$f = ['q' => g('q'), 'status' => g('status'), 'category' => g('category'), 'building' => g('building'), 'priority' => g('priority'), 'from' => g('from'), 'to' => g('to')];
$f['status'] = isset(MAINT_STATUS[$f['status']]) ? $f['status'] : '';
$f['priority'] = isset(MAINT_PRIORITY[$f['priority']]) ? $f['priority'] : '';
$errors = [];
$validDate = fn(string $d) => $d === '' || (($x = DateTime::createFromFormat('Y-m-d', $d)) && $x->format('Y-m-d') === $d);
if (!$validDate($f['from']) || !$validDate($f['to'])) { $errors['date'] = 'Enter valid dates.'; $f['from'] = $f['to'] = ''; }
if ($f['from'] !== '' && $f['to'] !== '' && $f['from'] > $f['to']) { $errors['date'] = 'The end date must be after the start date.'; $f['from'] = $f['to'] = ''; }
$rows = maint_filter($rows, $f);
$sort = g('sort', $role === 'maintenance' ? 'due' : 'date');
$dir = g('dir', $sort === 'due' ? 'asc' : 'desc') === 'asc' ? 'asc' : 'desc';
$prioRank = ['urgent' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
$rows = sort_rows($rows, $sort, $dir, [
    'ref' => fn($r) => $r['ref'], 'title' => fn($r) => $r['title'], 'category' => fn($r) => $r['category'],
    'date' => fn($r) => $r['date'] . sprintf('%08d', $r['id']), 'status' => fn($r) => array_search($r['status'], array_keys(MAINT_STATUS), true),
    'priority' => fn($r) => $prioRank[$r['priority']], 'student' => fn($r) => $r['student_name'],
    'due' => fn($r) => ($r['expected_date'] ?: '9999-99-99'), 'updated' => fn($r) => $r['updated_at'],
]);
[$pageRows, $meta] = paginate($rows);
$hasFilters = array_filter($f) !== [];
$base = $page;

$title = match (true) {
    $role === 'student' => 'Maintenance Requests',
    $role === 'admin' => 'Manage Maintenance Requests',
    $mode === 'history' => 'Maintenance History',
    default => 'Assigned Requests',
};
$sub = match (true) {
    $role === 'student' => 'Facility problems you reported. Open one to follow the repair.',
    $role === 'admin' => 'Review, approve, assign and follow every facility repair.',
    $mode === 'history' => 'Repairs you have completed.',
    default => 'Repairs assigned to you.',
};
layout_start($title, $sub, $role === 'student' ? '<a class="btn btn-primary" href="' . e(url('maint_new')) . '">' . icon('plus') . 'Report a problem</a>' : '');
if ($role === 'admin') echo maint_tabs('maint_requests');
$sortLink = fn(string $label, string $key) => th_sort($label, $key, $sort, $dir);
?>
<section class="card">
  <form method="get" class="filters filters-wrap" data-autosubmit>
    <input type="hidden" name="page" value="<?= e($base) ?>">
    <div class="field">
      <label for="q">Search</label>
      <input type="search" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="ID, title<?= $role === 'admin' ? ', student' : '' ?>">
    </div>
    <?php if ($role !== 'maintenance'): ?>
    <div class="field">
      <label for="status">Status</label>
      <select id="status" name="status">
        <option value="">All statuses</option>
        <?php foreach (MAINT_STATUS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <div class="field">
      <label for="category">Category</label>
      <select id="category" name="category">
        <option value="">All categories</option>
        <?php foreach (MAINT_CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= $f['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php if ($role !== 'student'): ?>
    <div class="field">
      <label for="priority">Priority</label>
      <select id="priority" name="priority">
        <option value="">All priorities</option>
        <?php foreach (MAINT_PRIORITY as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['priority'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <?php if ($role === 'admin'): ?>
    <div class="field">
      <label for="building">Building</label>
      <select id="building" name="building">
        <option value="">All locations</option>
        <?php foreach (campus_locations() as $id => $l): ?><option value="<?= e($id) ?>" <?= $f['building'] === $id ? 'selected' : '' ?>><?= e(($l['num'] !== '' ? $l['num'] . ' · ' : '') . $l['name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <?php if ($role !== 'maintenance'): ?>
    <div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($f['to']) ?>"><?= field_error($errors, 'date') ?></div>
    <?php endif; ?>
    <div class="filter-buttons">
      <button type="submit" class="btn btn-primary">Apply</button>
      <?php if ($hasFilters): ?><a class="btn btn-outline" href="<?= e(url($base)) ?>">Clear</a><?php endif; ?>
    </div>
  </form>

  <?php if ($rows): ?>
  <div class="table-wrap"><table class="table">
    <thead><tr>
      <?= $sortLink('Request ID', 'ref') ?>
      <?php if ($role === 'admin'): ?><?= $sortLink('Student', 'student') ?><?php endif; ?>
      <?= $sortLink('Issue', 'title') ?>
      <th>Building / location</th>
      <?php if ($role !== 'maintenance'): ?><?= $sortLink('Date reported', 'date') ?><?php endif; ?>
      <?php if ($role !== 'student'): ?><?= $sortLink('Priority', 'priority') ?><?php endif; ?>
      <?php if ($role === 'maintenance'): ?><?= $sortLink('Due', 'due') ?><?php endif; ?>
      <?= $sortLink('Status', 'status') ?>
      <th><span class="sr-only">Actions</span></th>
    </tr></thead>
    <tbody>
    <?php foreach ($pageRows as $r): $open = in_array($r['status'], MAINT_OPEN, true); ?>
      <tr class="<?= $r['priority'] === 'urgent' && $open ? 'row-urgent' : '' ?>">
        <td style="white-space:nowrap"><a class="link" href="<?= e(url('maint_view', ['id' => $r['id']])) ?>"><?= e($r['ref']) ?></a></td>
        <?php if ($role === 'admin'): ?><td><?= e($r['student_name']) ?></td><?php endif; ?>
        <td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e($r['category']) ?></small></td>
        <td><?= e(campus_location($r['location_id'])['name'] ?? '') ?><?= $r['sub_location'] !== '' ? '<br><small class="muted">' . e($r['sub_location']) . '</small>' : '' ?></td>
        <?php if ($role !== 'maintenance'): ?><td style="white-space:nowrap"><?= e(fmt_date($r['date'])) ?></td><?php endif; ?>
        <?php if ($role !== 'student'): ?><td><?= maint_priority_badge($r['priority']) ?></td><?php endif; ?>
        <?php if ($role === 'maintenance'): ?><td><?= $r['expected_date'] !== '' ? e(fmt_date($r['expected_date'])) : '—' ?></td><?php endif; ?>
        <td><?= maint_badge($r['status']) ?><?php if ($role === 'admin' && $r['assigned_name'] !== ''): ?><br><small class="muted"><?= e($r['assigned_name']) ?></small><?php endif; ?></td>
        <td class="t-right actions-cell">
          <a class="btn btn-outline btn-sm" href="<?= e(url('maint_view', ['id' => $r['id']])) ?>">View</a>
          <?php if ($role === 'admin' && in_array($r['status'], ['pending', 'review'], true)): ?>
            <form method="post" action="<?= e(url('maint_view', ['id' => $r['id']])) ?>" class="inline" data-confirm="Approve <?= e($r['ref']) ?>? The student will be notified and you can then assign personnel.">
              <?= csrf_field() ?><input type="hidden" name="action" value="approve">
              <button type="submit" class="btn btn-primary btn-sm">Approve</button>
            </form>
          <?php endif; ?>
          <?php if ($role === 'admin' && in_array($r['status'], ['approved', 'assigned'], true)): ?>
            <a class="btn btn-primary btn-sm" href="<?= e(url('maint_view', ['id' => $r['id']]) . '#assign') ?>"><?= $r['status'] === 'assigned' ? 'Reassign' : 'Assign' ?></a>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= pager($meta) ?>
  <?php elseif ($hasFilters): ?>
    <?= empty_state('No matching requests', 'Try different filters.', '<a class="btn btn-outline" href="' . e(url($base)) . '">Clear filters</a>') ?>
  <?php elseif ($role === 'student'): ?>
    <?= empty_state('No requests yet', 'Report a broken or damaged facility and track the repair here.', '<a class="btn btn-primary" href="' . e(url('maint_new')) . '">Report a problem</a>') ?>
  <?php else: ?>
    <?= empty_state($role === 'maintenance' ? ($mode === 'history' ? 'No completed repairs yet' : 'No open tasks') : 'No maintenance requests yet', $role === 'maintenance' ? 'Tasks assigned to you appear here.' : 'Requests from students will appear here.') ?>
  <?php endif; ?>
</section>
<?php layout_end();
