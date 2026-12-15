<?php
declare(strict_types=1);

// Student records: one row per student number, built from the cases this user may see.
$role = $user['role'];
$settings = settings();
$cases = cases_for_user($user);

$groups = [];
$unidentified = 0;
foreach ($cases as $c) {
    $no = strtoupper((string)($c['student_no'] ?? ''));
    if ($no === '') {
        $unidentified++;
        continue;
    }
    if (!isset($groups[$no])) {
        $groups[$no] = ['no' => $no, 'name' => '', 'department' => '', 'cases' => 0, 'upheld' => 0, 'last' => '', '_at' => ''];
    }
    $g = &$groups[$no];
    if ($c['created_at'] >= $g['_at']) {
        $g['_at'] = $c['created_at'];
        $g['name'] = (string)($c['student_name'] ?? '');
        $g['department'] = (string)$c['department'];
    }
    $g['cases']++;
    if (is_upheld($c)) $g['upheld']++;
    if ($c['date'] > $g['last']) $g['last'] = $c['date'];
    unset($g);
}

$q = mb_strtolower(g('q'));
$dept = $role === 'guidance' ? g('department') : '';
$sort = g('sort', 'name');
$dir = g('dir', 'asc') === 'desc' ? 'desc' : 'asc';
$rows = array_values(array_filter($groups, function ($s) use ($q, $dept) {
    if ($dept !== '' && $s['department'] !== $dept) return false;
    return $q === '' || str_contains(mb_strtolower($s['name'] . ' ' . $s['no']), $q);
}));
$rows = sort_rows($rows, $sort, $dir, [
    'name' => fn($s) => $s['name'] !== '' ? $s['name'] : $s['no'],
    'department' => fn($s) => $s['department'],
    'cases' => fn($s) => $s['cases'],
    'upheld' => fn($s) => $s['upheld'],
    'last' => fn($s) => $s['last'],
]);
[$pageRows, $meta] = paginate($rows);
$hasFilters = $q !== '' || $dept !== '';

layout_start('Student Records', $role === 'dean' ? 'Students in ' . ($user['department'] ?: 'your department') . ' with reported incidents.' : 'Offense history of students with reported incidents.');
if ($unidentified && $role === 'guidance') {
    echo '<div class="alert alert-info">' . icon('info') . '<span>' . $unidentified . ' report' . ($unidentified > 1 ? 's have' : ' has') . ' no student number yet, so ' . ($unidentified > 1 ? 'they are' : 'it is') . ' not listed here.</span><a class="link" href="' . e(url('cases')) . '">Open reports</a></div>';
}
?>
<section class="card">
  <form method="get" class="filters" data-autosubmit>
    <input type="hidden" name="page" value="students">
    <div class="field grow">
      <label for="q" class="sr-only">Search</label>
      <div class="search"><?= icon('search') ?><input type="search" id="q" name="q" value="<?= e(g('q')) ?>" placeholder="Search by student name or number"></div>
    </div>
    <?php if ($role === 'guidance'): ?>
    <div class="field">
      <label for="department" class="sr-only">Department</label>
      <select id="department" name="department">
        <option value="">All departments</option>
        <?php foreach ($settings['departments'] as $d): ?><option value="<?= e($d) ?>" <?= $dept === $d ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?>
      </select>
    </div>
    <?php endif; ?>
    <button type="submit" class="btn btn-primary">Apply</button>
    <?php if ($hasFilters): ?><a class="btn btn-outline" href="<?= e(url('students')) ?>">Clear</a><?php endif; ?>
  </form>

  <?php if ($rows): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr>
        <?= th_sort('Student', 'name', $sort, $dir) ?>
        <?= th_sort('Department', 'department', $sort, $dir) ?>
        <?= th_sort('Cases', 'cases', $sort, $dir) ?>
        <?= th_sort('Offenses', 'upheld', $sort, $dir) ?>
        <?= th_sort('Last incident', 'last', $sort, $dir) ?>
        <th><span class="sr-only">Action</span></th>
      </tr></thead>
      <tbody>
      <?php foreach ($pageRows as $s): ?>
        <tr>
          <td><a class="link" href="<?= e(url('student_record', ['no' => $s['no']])) ?>"><?= e($s['name'] !== '' ? $s['name'] : 'Name not recorded') ?></a><br><small class="muted"><?= e($s['no']) ?></small></td>
          <td><?= e($s['department'] !== '' ? $s['department'] : '—') ?></td>
          <td><?= $s['cases'] ?></td>
          <td><?= $s['upheld'] >= 2 ? '<span class="badge badge-urgent">' . $s['upheld'] . ' · repeat</span>' : ($s['upheld'] === 1 ? '<span class="badge badge-pending">1</span>' : '<span class="muted">0</span>') ?></td>
          <td><?= e(fmt_date($s['last'])) ?></td>
          <td class="t-right"><a class="btn btn-outline btn-sm" href="<?= e(url('student_record', ['no' => $s['no']])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= pager($meta) ?>
  <?php elseif ($hasFilters): ?>
    <?= empty_state('No matching students', 'Try a different name or number.', '<a class="btn btn-outline" href="' . e(url('students')) . '">Clear filters</a>') ?>
  <?php else: ?>
    <?= empty_state('No student records yet', 'Students appear here once a report names them with a student number.') ?>
  <?php endif; ?>
</section>
<?php layout_end();
