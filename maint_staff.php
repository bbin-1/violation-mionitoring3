<?php
declare(strict_types=1);

// Dashboard for maintenance personnel: only their own tasks.
maint_check_deadlines();
$mine = maint_for_user($user);
$count = fn(array $s) => count(array_filter($mine, fn($r) => in_array($r['status'], $s, true)));
$prio = ['urgent' => 0, 'high' => 1, 'medium' => 2, 'low' => 3];
$tasks = array_values(array_filter($mine, fn($r) => in_array($r['status'], ['assigned', 'progress'], true)));
usort($tasks, fn($a, $b) => [$prio[$a['priority']], $a['expected_date'] ?: '9999'] <=> [$prio[$b['priority']], $b['expected_date'] ?: '9999']);
$overdue = count(array_filter($tasks, fn($r) => $r['expected_date'] !== '' && $r['expected_date'] < date('Y-m-d')));
$done = array_filter($mine, fn($r) => $r['status'] === 'completed');
$avg = '';
if ($done) {
    $secs = array_map(fn($r) => max(0, strtotime($r['completed_at']) - strtotime($r['assigned_at'] ?: $r['created_at'])), $done);
    $avg = maint_duration((int)(array_sum($secs) / count($secs)));
}
layout_start('Dashboard', 'Welcome, ' . $user['name'] . '. Here are your repair tasks.');
if ($overdue) echo '<div class="alert alert-error">' . icon('alert') . '<span><strong>' . $overdue . ' task' . ($overdue > 1 ? 's are' : ' is') . ' past the expected date.</strong></span></div>';
?>
<section class="stats">
  <?= stat_card('New tasks', $count(['assigned']), 'Not started yet', '', 'alert', null, 'c-amber') ?>
  <?= stat_card('In progress', $count(['progress']), '', '', 'tool') ?>
  <?= stat_card('Completed', count($done), $avg !== '' ? 'Average ' . $avg : '', '', 'check', null, 'c-lime') ?>
</section>
<section class="card">
  <div class="card-head"><h2>Your open tasks</h2><a class="link" href="<?= e(url('maint_requests')) ?>">View all</a></div>
  <?php if ($tasks): ?>
  <div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Issue</th><th>Location</th><th>Priority</th><th>Due</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($tasks as $r): ?>
      <tr class="<?= $r['priority'] === 'urgent' ? 'row-urgent' : '' ?>">
        <td><a class="link" href="<?= e(url('maint_view', ['id' => $r['id']])) ?>"><?= e($r['ref']) ?></a></td>
        <td><strong><?= e($r['title']) ?></strong><br><small class="muted"><?= e($r['category']) ?></small></td>
        <td><?= e(campus_location($r['location_id'])['name'] ?? '') ?></td>
        <td><?= maint_priority_badge($r['priority']) ?></td>
        <td><?= $r['expected_date'] !== '' ? e(fmt_date($r['expected_date'])) : '—' ?></td>
        <td><?= maint_badge($r['status']) ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php else: ?><?= empty_state('No open tasks', 'New assignments will appear here and in your notifications.') ?><?php endif; ?>
</section>
<?php layout_end();
