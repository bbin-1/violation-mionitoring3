<?php
declare(strict_types=1);

$role = $user['role'];
$locs = campus_locations();
$isAdmin = $role === 'admin';
layout_start('Campus Map', $isAdmin ? 'OLFU Antipolo Campus. See facility maintenance requests, or violation incident locations, by building.' : 'OLFU Antipolo Campus. Select a building to see incidents reported there.',
    '<a class="btn btn-outline" href="' . e(url('qr_codes')) . '">' . icon('qr') . 'QR codes</a> ' . ($role === 'security' ? '<a class="btn btn-primary" href="' . e(url('report_new')) . '">' . icon('plus') . 'New report</a>' : ''));
if ($isAdmin) echo maint_tabs('campus_map');
$statusSets = ['violation' => array_map(null, array_keys(STATUS_LABELS), array_values(STATUS_LABELS)), 'maintenance' => array_map(null, array_keys(MAINT_STATUS), array_values(MAINT_STATUS)), 'all' => []];
?>
<script type="application/json" id="campus-data"><?= json_encode(campus_js_data(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<div data-map-mode="monitor" data-endpoint="<?= e(url('map_data')) ?>">
  <section class="map-totals" id="map-totals" aria-live="polite"></section>

  <section class="card">
    <form id="map-filters" class="filters filters-wrap" autocomplete="off">
      <?php if ($isAdmin): ?>
      <script type="application/json" id="map-status-sets"><?= json_encode($statusSets, JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
      <div class="field">
        <label for="f-type">Show</label>
        <select id="f-type" name="type">
          <option value="all">All Reports</option>
          <option value="violation">Violation Incidents</option>
          <option value="maintenance" selected>Maintenance Requests</option>
        </select>
      </div>
      <?php endif; ?>
      <div class="field">
        <label for="f-from">From</label>
        <input type="date" id="f-from" name="from">
      </div>
      <div class="field">
        <label for="f-to">To</label>
        <input type="date" id="f-to" name="to">
      </div>
      <div class="field">
        <label for="f-building">Building or gate</label>
        <select id="f-building" name="building">
          <option value="">All locations</option>
          <?php foreach ($locs as $id => $l): ?><option value="<?= e($id) ?>"><?= e(($l['num'] !== '' ? $l['num'] . ' · ' : '') . $l['name']) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div class="field">
        <label for="f-status">Status</label>
        <select id="f-status" name="status">
          <option value="">All statuses</option>
          <?php foreach (($isAdmin ? MAINT_STATUS : STATUS_LABELS) as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php if ($isAdmin): ?>
      <div class="field" id="f-category-wrap">
        <label for="f-category">Issue category</label>
        <select id="f-category" name="category">
          <option value="">All categories</option>
          <?php foreach (MAINT_CATEGORIES as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="filter-buttons"><button type="reset" class="btn btn-outline">Clear</button></div>
    </form>
  </section>

  <div class="map-layout">
    <section class="card map-card">
      <div class="map-legend" aria-label="Marker colors">
        <?php if (!$isAdmin): ?>
        <span><i class="dot" style="background:#f59e0b"></i>Pending</span>
        <span><i class="dot" style="background:#2563eb"></i>Under review</span>
        <span><i class="dot" style="background:#14532d"></i>Resolved</span>
        <span><i class="dot dot-ring"></i>Building with incidents</span>
        <?php else: ?>
        <span><i class="dot" style="background:#475569"></i>Violation incident (circle)</span>
        <span><i class="dot dot-diamond" style="background:#475569"></i>Maintenance request (diamond)</span>
        <span><i class="dot dot-ring"></i>Violation incidents</span>
        <span><i class="dot dot-ring-m"></i>Unresolved maintenance</span>
        <?php endif; ?>
        <span class="muted" id="map-updated" role="status"></span>
      </div>
      <?= campus_map_svg() ?>
      <p class="muted small">Markers show where something happened. They never show student names. The map refreshes by itself every 30 seconds.</p>
    </section>
    <aside class="stack-lg">
      <section class="card" id="map-panel" aria-live="polite"></section>
      <section class="card"><h2>Incidents per location</h2><ul class="plain" id="map-buildings"></ul></section>
      <section class="card"><h2>Recent incidents</h2><ul class="map-list" id="map-recent"></ul></section>
    </aside>
  </div>
  <section class="card">
    <h2>Campus legend</h2>
    <ul class="map-key">
      <?php foreach ($locs as $l): if ($l['type'] !== 'building') continue; ?>
        <li><strong><?= e($l['num']) ?></strong> <?= e($l['name']) ?>
          <?php foreach ($l['subs'] as $s): ?><small class="muted"><?= e($s['code']) ?> – <?= e($s['name']) ?></small><?php endforeach; ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<script src="campus_map.js"></script>
<?php layout_end();
