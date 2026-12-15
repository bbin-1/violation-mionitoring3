<?php
declare(strict_types=1);

// Printable QR codes. Scanning one opens the report form with that place already chosen.
$kind = g('kind') === 'maint' ? 'maint' : 'violation';
$target = $kind === 'maint' ? 'maint_new' : 'report_new';
$canMaint = in_array($user['role'], ['admin'], true);
if ($kind === 'maint' && !$canMaint) {
    $kind = 'violation';
    $target = 'report_new';
}
$base = abs_url('index.php');
$items = [];
foreach (campus_locations() as $id => $l) {
    $label = ($l['num'] !== '' ? $l['num'] . ' · ' : '') . $l['name'];
    $items[] = ['label' => $label, 'name' => $l['name'], 'sub' => '', 'q' => ['page' => $target, 'loc' => $id]];
    foreach ($l['subs'] as $s) {
        $items[] = ['label' => $s['code'] . ' · ' . $s['name'], 'name' => $l['name'], 'sub' => $s['name'], 'q' => ['page' => $target, 'loc' => $id, 'sub' => $s['name']]];
    }
}
$heading = $kind === 'maint' ? 'Report a facility problem' : 'Report an incident (guards)';
layout_start('QR Codes', 'Print and post these. Scanning one opens the report form with the place already chosen.',
    '<button type="button" class="btn btn-primary" onclick="window.print()">' . icon('printer') . 'Print</button>');
?>
<section class="card no-print">
  <form method="get" class="filters filters-wrap" data-autosubmit>
    <input type="hidden" name="page" value="qr_codes">
    <?php if ($canMaint): ?>
    <div class="field"><label for="kind">QR codes for</label>
      <select id="kind" name="kind">
        <option value="violation" <?= $kind === 'violation' ? 'selected' : '' ?>>Violation reports</option>
        <option value="maint" <?= $kind === 'maint' ? 'selected' : '' ?>>Maintenance requests</option>
      </select></div>
    <?php endif; ?>
    <div class="field grow"><label for="qr-base">Website address</label>
      <input type="url" id="qr-base" value="<?= e($base) ?>" data-default="<?= e($base) ?>">
      <p class="hint">Phones must be able to open this address. If it says <em>localhost</em> or <em>127.0.0.1</em>, replace it with your school’s address, or save it under System Settings → Email → website address.</p></div>
  </form>
</section>
<p class="muted no-print"><?= $kind === 'maint' ? 'Students scan these to report a broken or damaged facility at the place shown.' : 'Security guards scan these to start an incident report at the place shown. Students report incidents from their own portal, so post the Maintenance requests codes for them.' ?></p>
<div class="qr-sheet" id="qr-sheet">
  <?php foreach ($items as $it): ?>
  <figure class="qr-card" data-q="<?= e(http_build_query($it['q'])) ?>">
    <figcaption class="qr-title"><?= e($heading) ?></figcaption>
    <div class="qr-img" aria-hidden="false"></div>
    <p class="qr-place"><strong><?= e($it['sub'] !== '' ? $it['sub'] : $it['name']) ?></strong><?= $it['sub'] !== '' ? '<br><span>' . e($it['name']) . '</span>' : '' ?></p>
    <p class="qr-note">Scan with your phone camera and sign in</p>
  </figure>
  <?php endforeach; ?>
</div>
<script src="qrcode.js"></script>
<script>
(function () {
  var input = document.getElementById('qr-base');
  var cards = document.querySelectorAll('.qr-card');
  function draw() {
    var base = input.value.trim() || input.getAttribute('data-default');
    cards.forEach(function (c) {
      var url = base + (base.indexOf('?') < 0 ? '?' : '&') + c.getAttribute('data-q');
      c.querySelector('.qr-img').innerHTML = window.QRLib.svg(url, 2);
      c.setAttribute('data-url', url);
    });
  }
  try { var saved = localStorage.getItem('qr-base'); if (saved && !/localhost|127\.0\.0\.1/.test(saved)) input.value = saved; } catch (e) {}
  input.addEventListener('input', function () { try { localStorage.setItem('qr-base', input.value); } catch (e) {} draw(); });
  draw();
})();
</script>
<?php layout_end();
