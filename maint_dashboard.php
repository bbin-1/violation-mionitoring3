<?php
declare(strict_types=1);

// Administrator overview of facility maintenance.
maint_check_deadlines();
$all = db_read('maintenance');
$count = fn(array $s) => count(array_filter($all, fn($r) => in_array($r['status'], $s, true)));
$open = array_filter($all, fn($r) => in_array($r['status'], MAINT_OPEN, true));
$recent = $all;
usort($recent, fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
$recent = array_slice($recent, 0, 6);
$prio = ['urgent' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
$outstanding = array_values($open);
usort($outstanding, fn($a, $b) => [$prio[$a['priority']], $a['created_at']] <=> [$prio[$b['priority']], $b['created_at']]);
$outstanding = array_slice($outstanding, 0, 6);
$cats = $blds = [];
foreach ($all as $r) {
    $cats[$r['category']] = ($cats[$r['category']] ?? 0) + 1;
    $n = campus_location($r['location_id'])['name'] ?? 'Unknown';
    $blds[$n] = ($blds[$n] ?? 0) + 1;
}
arsort($cats); arsort($blds);
$bar = function (array $data, int $limit = 5): string {
    $data = array_slice($data, 0, $limit, true);
    if (!$data) return '<p class="muted">No requests yet.</p>';
    $max = max($data);
    $h = '<ul class="bars">';
    foreach ($data as $label => $n) {
        $h .= '<li><span>' . e($label) . '</span><span class="bar"><span style="width:' . round($n / $max * 100) . '%"></span></span><strong>' . $n . '</strong></li>';
    }
    return $h . '</ul>';
};
$total = count($all);
layout_start('Maintenance Management', 'Facility problems reported by students, and their repair progress.',
    '<a class="btn btn-primary" href="' . e(url('maint_requests')) . '">Manage requests</a>');
echo maint_tabs('maint_dashboard');
?>
<section class="stats">
  <?= stat_card('Total requests', $total, '', '', 'file') ?>
  <?= stat_card('Pending', $count(['pending']), 'Waiting for review', '', 'alert', null, 'c-amber') ?>
  <?= stat_card('Under review', $count(['review']), '', '', 'search', null, 'c-teal') ?>
  <?= stat_card('Assigned', $count(['approved', 'assigned']), 'Approved or assigned', '', 'user', null, 'c-lime') ?>
  <?= stat_card('In progress', $count(['progress']), '', '', 'tool') ?>
  <?= stat_card('Completed', $count(['completed']), $count(['rejected']) ? $count(['rejected']) . ' rejected' : '', '', 'check', pct($count(['completed']), max(1, $total))) ?>
</section>
<div class="split">
  <section class="card">
    <div class="card-head"><h2>Outstanding requests</h2><a class="link" href="<?= e(url('maint_requests')) ?>">View all</a></div>
    <?php if ($outstanding): ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Issue</th><th>Priority</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($outstanding as $r): ?>
        <tr class="<?= $r['priority'] === 'urgent' ? 'row-urgent' : '' ?>">
          <td><a class="link" href="<?= e(url('maint_view', ['id' => $r['id']])) ?>"><?= e($r['ref']) ?></a></td>
          <td><?= e($r['title']) ?><br><small class="muted"><?= e(campus_location($r['location_id'])['name'] ?? '') ?></small></td>
          <td><?= maint_priority_badge($r['priority']) ?></td><td><?= maint_badge($r['status']) ?></td></tr>
      <?php endforeach; ?></tbody></table></div>
    <?php else: ?><?= empty_state('Nothing outstanding', 'All requests are completed or rejected.') ?><?php endif; ?>
  </section>
  <section class="card">
    <div class="card-head"><h2>Recent reports</h2></div>
    <?php if ($recent): ?>
    <ul class="plain">
      <?php foreach ($recent as $r): ?>
        <li><a class="link" href="<?= e(url('maint_view', ['id' => $r['id']])) ?>"><?= e($r['ref']) ?></a> · <?= e($r['title']) ?> <?= maint_badge($r['status']) ?><br>
          <small class="muted"><?= e($r['student_name']) ?> · <?= e(fmt_datetime($r['created_at'])) ?></small></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="muted">No requests yet.</p><?php endif; ?>
  </section>
</div>
<div class="split">
  <section class="card"><div class="card-head"><h2>Most reported issues</h2></div><?= $bar($cats) ?></section>
  <section class="card"><div class="card-head"><h2>Buildings with most requests</h2></div><?= $bar($blds) ?></section>
</div>
<?php layout_end();
