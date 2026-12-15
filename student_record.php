<?php
declare(strict_types=1);

// One student's full history, limited to the cases this user may see.
$no = strtoupper(g('no'));
$cases = array_values(array_filter(cases_for_user($user), fn($c) => strtoupper((string)($c['student_no'] ?? '')) === $no && $no !== ''));
if (!$cases) {
    abort_page(404, 'Student record not found', 'There is no record for this student number, or you do not have access to it.');
}
usort($cases, fn($a, $b) => strcmp($b['date'] . $b['created_at'], $a['date'] . $a['created_at']));
$latest = $cases[0];
$name = (string)($latest['student_name'] ?? '');
$upheld = array_filter($cases, 'is_upheld');
$bySev = array_fill_keys(array_keys(SEVERITY_LABELS), 0);
foreach ($upheld as $c) {
    $bySev[severity_of($c['type'])]++;
}
audit_once('Viewed student record', $no . ($name !== '' ? ' (' . $name . ')' : ''), null);

layout_start($name !== '' ? $name : $no, 'Student number ' . $no . ($latest['department'] !== '' ? ' · ' . $latest['department'] : ''),
    '<a class="btn btn-outline" href="' . e(url('students')) . '">Back to student records</a>');
?>
<section class="stats">
  <?= stat_card('Total cases', count($cases), '', '', 'file') ?>
  <?= stat_card('Upheld offenses', count($upheld), count($upheld) >= 2 ? 'Repeat offender' : '', count($upheld) >= 2 ? 'stat-alert' : '', 'alert') ?>
  <?= stat_card('Minor', $bySev['minor'], '', '', 'check') ?>
  <?= stat_card('Major / Grave', $bySev['major'] + $bySev['grave'], '', '', 'shield') ?>
</section>
<section class="card">
  <div class="card-head"><h2>Cases</h2></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Reference</th><th>Violation</th><th>Severity</th><th>Incident date</th><th>Status</th><th>Sanction</th></tr></thead>
    <tbody>
    <?php foreach ($cases as $c): ?>
      <tr>
        <td><a class="link" href="<?= e(url('case', ['id' => $c['id']])) ?>"><?= e($c['ref']) ?></a></td>
        <td><?= e($c['type']) ?></td>
        <td><?= severity_badge(severity_of($c['type'])) ?></td>
        <td><?= e(fmt_date($c['date'])) ?></td>
        <td><?= status_badge($c['status']) ?></td>
        <td><?= ($c['sanction'] ?? '') !== '' ? e($c['sanction']) : '<span class="muted">—</span>' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted small">An offense counts when a case is resolved with a sanction other than “No sanction”.</p>
</section>
<?php layout_end();
