<?php
declare(strict_types=1);

// Maintenance statistics and export. Kept separate from the violation reports.
$f = ['from' => g('from'), 'to' => g('to'), 'category' => g('category'), 'building' => g('building'), 'status' => g('status')];
$errors = [];
$validDate = fn(string $d) => $d === '' || (($x = DateTime::createFromFormat('Y-m-d', $d)) && $x->format('Y-m-d') === $d);
if (!$validDate($f['from'])) $errors['from'] = 'Enter a valid start date.';
if (!$validDate($f['to'])) $errors['to'] = 'Enter a valid end date.';
if (!$errors && $f['from'] !== '' && $f['to'] !== '' && $f['from'] > $f['to']) $errors['to'] = 'The end date must be the same as or after the start date.';
if ($errors) { $f['from'] = $f['to'] = ''; }
if (!isset(MAINT_STATUS[$f['status']])) $f['status'] = '';
$rows = maint_filter(db_read('maintenance'), $f);

if (g('export') === 'csv' && !$errors) {
    audit('Exported maintenance report', 'CSV, ' . count($rows) . ' requests');
    $safe = fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v;
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="maintenance-report-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Request ID', 'Student', 'Issue', 'Category', 'Building', 'Specific area', 'Date reported', 'Priority', 'Assigned to', 'Status', 'Completed on', 'Days to complete']);
    foreach ($rows as $r) {
        $days = $r['completed_at'] ? round((strtotime($r['completed_at']) - strtotime($r['created_at'])) / 86400, 1) : '';
        fputcsv($out, array_map($safe, [$r['ref'], $r['student_name'], $r['title'], $r['category'], campus_location($r['location_id'])['name'] ?? '',
            trim(($r['sub_location'] ? $r['sub_location'] . ', ' : '') . $r['area']), $r['date'], MAINT_PRIORITY[$r['priority']], $r['assigned_name'],
            MAINT_STATUS[$r['status']], $r['completed_at'] ? substr($r['completed_at'], 0, 10) : '', $days]));
    }
    fclose($out);
    exit;
}

$total = count($rows);
$done = array_filter($rows, fn($r) => $r['status'] === 'completed');
$open = array_filter($rows, fn($r) => in_array($r['status'], MAINT_OPEN, true));
$rejected = array_filter($rows, fn($r) => $r['status'] === 'rejected');
$avg = $done ? maint_duration((int)(array_sum(array_map(fn($r) => max(0, strtotime($r['completed_at']) - strtotime($r['created_at'])), $done)) / count($done))) : '—';

$end = $f['to'] !== '' ? $f['to'] : date('Y-m-d');
$daily = [];
for ($i = 13; $i >= 0; $i--) $daily[date('Y-m-d', strtotime("$end -$i days"))] = 0;
$monthly = [];
for ($i = 11; $i >= 0; $i--) $monthly[date('Y-m', strtotime(date('Y-m-01', strtotime($end)) . " -$i months"))] = 0;
$yearly = [];
$cats = $blds = [];
foreach ($rows as $r) {
    if (isset($daily[$r['date']])) $daily[$r['date']]++;
    $m = substr($r['date'], 0, 7);
    if (isset($monthly[$m])) $monthly[$m]++;
    $y = substr($r['date'], 0, 4);
    $yearly[$y] = ($yearly[$y] ?? 0) + 1;
    $cats[$r['category']] = ($cats[$r['category']] ?? 0) + 1;
    $n = campus_location($r['location_id'])['name'] ?? 'Unknown';
    $blds[$n] = ($blds[$n] ?? 0) + 1;
}
ksort($yearly); arsort($cats); arsort($blds);
$bar = function (array $data, callable $label = null): string {
    if (!$data || max($data) === 0) return '<p class="muted">No requests in this range.</p>';
    $max = max($data);
    $h = '<ul class="bars">';
    foreach ($data as $k => $n) {
        $h .= '<li><span>' . e($label ? $label((string)$k) : (string)$k) . '</span><span class="bar"><span style="width:' . round($n / $max * 100) . '%"></span></span><strong>' . $n . '</strong></li>';
    }
    return $h . '</ul>';
};
$hasFilters = array_filter($f) !== [];
$query = array_filter($f);
layout_start('Maintenance Reports', 'Counts and repair times for facility maintenance requests.',
    '<button type="button" class="btn btn-outline" onclick="window.print()">Print</button> '
    . ($rows ? '<a class="btn btn-primary" href="' . e(url('maint_reports', $query + ['export' => 'csv'])) . '">' . icon('download') . 'Download CSV</a>' : ''));
echo print_letterhead('Maintenance Request Report', 'Filters: ' . ($hasFilters ? implode(', ', array_map(fn($k, $v) => ucfirst($k) . ' ' . $v, array_keys($query), $query)) : 'none'));
echo maint_tabs('maint_reports');
?>
<section class="card no-print">
  <form method="get" class="filters filters-wrap" data-autosubmit>
    <input type="hidden" name="page" value="maint_reports">
    <div class="field"><label for="from">From</label><input type="date" id="from" name="from" value="<?= e($f['from']) ?>"><?= field_error($errors, 'from') ?></div>
    <div class="field"><label for="to">To</label><input type="date" id="to" name="to" value="<?= e($f['to']) ?>"><?= field_error($errors, 'to') ?></div>
    <div class="field"><label for="category">Category</label>
      <select id="category" name="category"><option value="">All categories</option>
        <?php foreach (MAINT_CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= $f['category'] === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="building">Building</label>
      <select id="building" name="building"><option value="">All locations</option>
        <?php foreach (campus_locations() as $id => $l): ?><option value="<?= e($id) ?>" <?= $f['building'] === $id ? 'selected' : '' ?>><?= e(($l['num'] !== '' ? $l['num'] . ' · ' : '') . $l['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="status">Status</label>
      <select id="status" name="status"><option value="">All statuses</option>
        <?php foreach (MAINT_STATUS as $k => $l): ?><option value="<?= e($k) ?>" <?= $f['status'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <div class="filter-buttons"><?php if ($hasFilters): ?><a class="btn btn-outline" href="<?= e(url('maint_reports')) ?>">Clear</a><?php endif; ?></div>
  </form>
</section>
<section class="stats">
  <?= stat_card('Requests', $total, 'In this report', '', 'file') ?>
  <?= stat_card('Completed', count($done), '', '', 'check', pct(count($done), max(1, $total))) ?>
  <?= stat_card('Pending repairs', count($open), 'Not yet completed', '', 'alert', null, 'c-amber') ?>
  <?= stat_card('Average repair time', $avg, 'From report to completion', '', 'tool', null, 'c-teal') ?>
</section>
<div class="split">
  <section class="card"><div class="card-head"><h2>Completed vs. pending repairs</h2></div>
    <?= $bar(['Completed' => count($done), 'Pending' => count($open), 'Rejected' => count($rejected)]) ?></section>
  <section class="card"><div class="card-head"><h2>Daily requests</h2><span class="muted small">Last 14 days to <?= e(fmt_date($end)) ?></span></div>
    <?= $bar($daily, fn($d) => date('M j', strtotime($d))) ?></section>
</div>
<div class="split">
  <section class="card"><div class="card-head"><h2>Monthly requests</h2><span class="muted small">Last 12 months</span></div>
    <?= $bar($monthly, fn($m) => date('M Y', strtotime($m . '-01'))) ?></section>
  <section class="card"><div class="card-head"><h2>Yearly requests</h2></div><?= $bar($yearly) ?></section>
</div>
<div class="split">
  <section class="card"><div class="card-head"><h2>Most reported facility problems</h2></div><?= $bar(array_slice($cats, 0, 10, true)) ?></section>
  <section class="card"><div class="card-head"><h2>Buildings with the most requests</h2></div><?= $bar(array_slice($blds, 0, 10, true)) ?></section>
</div>
<?= print_signatures(['Prepared by (Administrator)', 'Noted by: Facilities / Maintenance Head', 'Approved by: Campus Administrator']) ?>
<?php layout_end();
