<?php
declare(strict_types=1);

// Audit log: a read-only record of who did what. Entries cannot be edited or deleted here.
$all = db_read('audit');
$actions = array_values(array_unique(array_column($all, 'action')));
sort($actions);

$q = mb_strtolower(g('q'));
$action = g('action');
$from = g('from');
$to = g('to');
$sort = g('sort', 'time');
$dir = g('dir', 'desc') === 'asc' ? 'asc' : 'desc';
$errors = [];
$validDate = fn(string $d) => ($x = DateTime::createFromFormat('Y-m-d', $d)) && $x->format('Y-m-d') === $d;
if ($from !== '' && !$validDate($from)) $errors['from'] = 'Enter a valid start date.';
if ($to !== '' && !$validDate($to)) $errors['to'] = 'Enter a valid end date.';
if (!$errors && $from !== '' && $to !== '' && $from > $to) $errors['to'] = 'The end date must be the same as or after the start date.';

$rows = [];
if (!$errors) {
    $rows = array_values(array_filter($all, function ($r) use ($q, $action, $from, $to) {
        $day = substr($r['at'], 0, 10);
        if ($from !== '' && $day < $from) return false;
        if ($to !== '' && $day > $to) return false;
        if ($action !== '' && $r['action'] !== $action) return false;
        return $q === '' || str_contains(mb_strtolower($r['user_name'] . ' ' . $r['action'] . ' ' . $r['details']), $q);
    }));
    $rows = sort_rows($rows, $sort, $dir, [
        'time'   => fn($r) => $r['at'],
        'user'   => fn($r) => $r['user_name'],
        'action' => fn($r) => $r['action'],
    ]);
}

if (g('export') === 'csv' && !$errors) {
    audit('Exported audit log', count($rows) . ' entries');
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit-log-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Time', 'User', 'Role', 'Action', 'Details', 'IP address']);
    foreach ($rows as $r) {
        fputcsv($out, array_map($safe, [fmt_datetime($r['at']), $r['user_name'], ROLE_LABELS[$r['role']] ?? '', $r['action'], $r['details'], $r['ip']]));
    }
    fclose($out);
    exit;
}

[$pageRows, $meta] = paginate($rows, 15);
$hasFilters = $q !== '' || $action !== '' || $from !== '' || $to !== '';
$query = array_filter(['q' => g('q'), 'action' => $action, 'from' => $from, 'to' => $to]);
layout_start('Audit Log', 'A record of sign-ins, changes and who opened reports. Entries cannot be edited or deleted.',
    $rows ? '<a class="btn btn-outline" href="' . e(url('audit', $query + ['export' => 'csv'])) . '">' . icon('download') . 'Download CSV</a>' : '');
?>
<section class="card">
  <form method="get" class="filters filters-wrap" data-autosubmit>
    <input type="hidden" name="page" value="audit">
    <div class="field">
      <label for="q">Search</label>
      <input type="search" id="q" name="q" value="<?= e(g('q')) ?>" placeholder="User, action or details">
    </div>
    <div class="field">
      <label for="action">Action</label>
      <select id="action" name="action">
        <option value="">All actions</option>
        <?php foreach ($actions as $a): ?><option value="<?= e($a) ?>" <?= $action === $a ? 'selected' : '' ?>><?= e($a) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="field">
      <label for="from">From</label>
      <input type="date" id="from" name="from" value="<?= e($from) ?>">
      <?= field_error($errors, 'from') ?>
    </div>
    <div class="field">
      <label for="to">To</label>
      <input type="date" id="to" name="to" value="<?= e($to) ?>">
      <?= field_error($errors, 'to') ?>
    </div>
    <div class="filter-buttons">
      <button type="submit" class="btn btn-primary">Apply</button>
      <?php if ($hasFilters): ?><a class="btn btn-outline" href="<?= e(url('audit')) ?>">Clear</a><?php endif; ?>
    </div>
  </form>
</section>
<section class="card">
  <?php if ($rows): ?>
    <div class="table-wrap"><table class="table">
      <thead><tr>
        <?= th_sort('Time', 'time', $sort, $dir) ?>
        <?= th_sort('User', 'user', $sort, $dir) ?>
        <?= th_sort('Action', 'action', $sort, $dir) ?>
        <th>Details</th><th>IP address</th>
      </tr></thead>
      <tbody>
      <?php foreach ($pageRows as $r): ?>
        <tr>
          <td class="nowrap"><?= e(fmt_datetime($r['at'])) ?></td>
          <td><strong><?= e($r['user_name']) ?></strong><?= $r['role'] ? '<br><small class="muted">' . e(ROLE_LABELS[$r['role']] ?? $r['role']) . '</small>' : '' ?></td>
          <td><?= e($r['action']) ?></td>
          <td><?= e($r['details']) ?></td>
          <td class="muted"><?= e($r['ip']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?= pager($meta) ?>
  <?php elseif ($hasFilters): ?>
    <?= empty_state('No matching entries', 'Try a wider date range or clear the filters.', '<a class="btn btn-outline" href="' . e(url('audit')) . '">Clear filters</a>') ?>
  <?php else: ?>
    <?= empty_state('Nothing recorded yet', 'Sign-ins and changes will be listed here.') ?>
  <?php endif; ?>
</section>
<?php layout_end();
