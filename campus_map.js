(function () {
  'use strict';
  var dataEl = document.getElementById('campus-data');
  var svg = document.getElementById('campus-svg');
  if (!dataEl || !svg) return;
  var LOCS = JSON.parse(dataEl.textContent);
  var NS = 'http://www.w3.org/2000/svg';
  var mode = svg.closest('[data-map-mode]').getAttribute('data-map-mode');
  var STATUS = { pending: ['Pending', '#f59e0b'], review: ['Under Review', '#2563eb'], resolved: ['Resolved', '#14532d'] };
  // Maintenance requests use their own statuses and a diamond marker so they never look like violation incidents.
  var MSTATUS = { pending: ['Pending', '#f59e0b'], review: ['Under Review', '#2563eb'], approved: ['Approved', '#0d9488'], assigned: ['Assigned', '#7c3aed'],
    progress: ['In Progress', '#ea580c'], completed: ['Completed', '#14532d'], rejected: ['Rejected', '#6b7280'] };
  function stat(i) { return (i.kind === 'maintenance' ? MSTATUS : STATUS)[i.status] || [i.status, '#666']; }

  function el(tag, attrs, text) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    if (text != null) n.textContent = text;
    return n;
  }
  function sv(tag, attrs) {
    var n = document.createElementNS(NS, tag);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    return n;
  }
  function clear(n) { while (n.firstChild) n.removeChild(n.firstChild); }
  var scroller = document.getElementById('map-scroll');
  var VB = svg.viewBox.baseVal;
  var zoom = 1, MAXZ = 4;
  function applyZoom() {
    svg.style.width = (zoom * 100) + '%';
    var tools = svg.closest('.map-wrap').querySelector('.map-tools');
    tools.querySelector('[data-zoom="out"]').disabled = zoom <= 1;
    tools.querySelector('[data-zoom="in"]').disabled = zoom >= MAXZ;
  }
  function setZoom(z, cx, cy) {
    var old = zoom; zoom = Math.max(1, Math.min(MAXZ, z));
    var fx = (scroller.scrollLeft + (cx == null ? scroller.clientWidth / 2 : cx)) / (svg.clientWidth || 1);
    var fy = (scroller.scrollTop + (cy == null ? scroller.clientHeight / 2 : cy)) / (svg.clientHeight || 1);
    applyZoom();
    if (old !== zoom) {
      scroller.scrollLeft = fx * svg.clientWidth - (cx == null ? scroller.clientWidth / 2 : cx);
      scroller.scrollTop = fy * svg.clientHeight - (cy == null ? scroller.clientHeight / 2 : cy);
    }
  }
  /* Bring a building into view (matters when zoomed in on a phone) */
  function focusOn(id) {
    var loc = LOCS[id]; if (!loc || zoom <= 1) return;
    var px = (loc.anchor[0] - VB.x) / VB.width * svg.clientWidth;
    var py = (loc.anchor[1] - VB.y) / VB.height * svg.clientHeight;
    scroller.scrollTo({ left: px - scroller.clientWidth / 2, top: py - scroller.clientHeight / 2, behavior: 'smooth' });
  }
  svg.closest('.map-wrap').querySelector('.map-tools').addEventListener('click', function (e) {
    var b = e.target.closest('[data-zoom]'); if (!b) return;
    var a = b.getAttribute('data-zoom');
    if (a === 'reset') { zoom = 1; applyZoom(); scroller.scrollLeft = 0; scroller.scrollTop = 0; }
    else setZoom(zoom + (a === 'in' ? 0.75 : -0.75));
  });
  /* Pinch to zoom the map, one finger drags it */
  (function () {
    var pts = {}, startDist = 0, startZoom = 1;
    function dist() { var k = Object.keys(pts); if (k.length < 2) return 0; var a = pts[k[0]], b = pts[k[1]]; return Math.hypot(a.x - b.x, a.y - b.y); }
    scroller.addEventListener('pointerdown', function (e) { if (e.pointerType !== 'touch') return; pts[e.pointerId] = { x: e.clientX, y: e.clientY }; if (Object.keys(pts).length === 2) { startDist = dist(); startZoom = zoom; } });
    scroller.addEventListener('pointermove', function (e) {
      if (!pts[e.pointerId]) return; pts[e.pointerId] = { x: e.clientX, y: e.clientY };
      if (Object.keys(pts).length === 2 && startDist) setZoom(startZoom * dist() / startDist);
    });
    function up(e) { delete pts[e.pointerId]; startDist = 0; }
    scroller.addEventListener('pointerup', up); scroller.addEventListener('pointercancel', up);
  })();
  /* Phones start zoomed in so labels are readable */
  if (window.matchMedia('(max-width: 700px)').matches) zoom = 2.5;
  applyZoom();
  var places = svg.querySelectorAll('.cm-place');
  function place(id) { return svg.querySelector('.cm-place[data-id="' + id + '"]'); }
  function select(id) {
    places.forEach(function (p) { p.classList.toggle('is-selected', p.getAttribute('data-id') === id); });
    if (id) focusOn(id);
  }
  function selectSub(name) {
    svg.querySelectorAll('.cm-sub').forEach(function (s) { s.classList.toggle('is-selected', !!name && s.getAttribute('data-sub') === name); });
  }

  /* ---------- Picker (report form) ---------- */
  if (mode === 'picker') {
    var idInput = document.getElementById('location_id');
    var subInput = document.getElementById('sub_location');
    var chosen = document.getElementById('picked-place');
    var subWrap = document.getElementById('sub-wrap');
    var subSelect = document.getElementById('sub_select');
    function show() {
      var id = idInput.value, loc = LOCS[id];
      select(id); selectSub(subInput.value);
      if (!loc) { chosen.textContent = 'No place selected yet. Tap a building or gate on the map.'; subWrap.hidden = true; return; }
      var t = loc.name + (subInput.value ? ' – ' + subInput.value : '');
      chosen.textContent = t;
      clear(subSelect);
      subSelect.appendChild(el('option', { value: '' }, 'Whole building / general area'));
      loc.subs.forEach(function (s) {
        var o = el('option', { value: s.name }, s.code + ' – ' + s.name);
        if (s.name === subInput.value) o.selected = true;
        subSelect.appendChild(o);
      });
      subWrap.hidden = loc.subs.length === 0;
    }
    function pick(id, sub) { idInput.value = id; subInput.value = sub || ''; show(); }
    places.forEach(function (p) {
      p.addEventListener('click', function (e) {
        var s = e.target.closest('.cm-sub');
        pick(p.getAttribute('data-id'), s ? s.getAttribute('data-sub') : '');
      });
      p.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(p.getAttribute('data-id'), ''); }
      });
    });
    subSelect.addEventListener('change', function () { subInput.value = subSelect.value; show(); });
    show();
    return;
  }

  /* ---------- Monitor (guard / guidance page) ---------- */
  var root = svg.closest('[data-map-mode]');
  var endpoint = root.getAttribute('data-endpoint');
  var form = document.getElementById('map-filters');
  var markersG = document.getElementById('cm-markers');
  var panel = document.getElementById('map-panel');
  var recent = document.getElementById('map-recent');
  var totals = document.getElementById('map-totals');
  var byBld = document.getElementById('map-buildings');
  var stamp = document.getElementById('map-updated');
  var state = { incidents: [], selected: '', shown: null, type: 'violation' };

  function query() {
    var p = new URLSearchParams(new FormData(form));
    return p.toString();
  }
  function fmtDate(d) {
    var x = new Date(d + 'T00:00:00');
    return isNaN(x) ? d : x.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  }
  function badge(i) {
    var m = i.kind === 'maintenance';
    return el('span', { 'class': 'badge badge-' + (m ? 'm-' : '') + i.status }, stat(i)[0]);
  }
  function incidentCard(i) {
    var li = el('li', { 'class': 'map-inc' });
    var top = el('div', { 'class': 'map-inc-top' });
    var ref = i.url ? el('a', { 'class': 'link', href: i.url }, i.ref) : el('strong', {}, i.ref);
    top.appendChild(ref);
    if (i.urgent) top.appendChild(el('span', { 'class': 'badge badge-urgent' }, 'Urgent'));
    if (i.kind === 'maintenance') top.appendChild(el('span', { 'class': 'badge badge-neutral' }, 'Maintenance'));
    top.appendChild(badge(i));
    li.appendChild(top);
    li.appendChild(el('div', {}, i.kind === 'maintenance' ? i.title + ' · ' + i.category : i.type));
    li.appendChild(el('small', { 'class': 'muted' }, i.place + ' · ' + fmtDate(i.date)));
    return li;
  }

  function renderPanel() {
    clear(panel);
    var id = state.selected, loc = LOCS[id];
    if (!loc) {
      panel.appendChild(el('h2', {}, 'Campus locations'));
      panel.appendChild(el('p', { 'class': 'muted' }, 'Select a building or gate on the map to see its areas and reported incidents.'));
      return;
    }
    var list = state.incidents.filter(function (i) { return i.location_id === id; });
    panel.appendChild(el('h2', {}, (loc.num ? loc.num + ' · ' : '') + loc.name));
    var noun = state.type === 'maintenance' ? 'request' : (state.type === 'all' ? 'report' : 'incident');
    panel.appendChild(el('p', { 'class': 'map-count' }, list.length + ' ' + noun + (list.length === 1 ? '' : 's') + ' in the selected period'));
    if (loc.subs.length) {
      panel.appendChild(el('h3', {}, 'Areas'));
      var ul = el('ul', { 'class': 'plain' });
      loc.subs.forEach(function (s) {
        var n = list.filter(function (i) { return i.sub_location === s.name; }).length;
        ul.appendChild(el('li', {}, s.code + ' – ' + s.name + (n ? ' (' + n + ')' : '')));
      });
      panel.appendChild(ul);
    }
    panel.appendChild(el('h3', {}, state.type === 'maintenance' ? 'Requests here' : (state.type === 'all' ? 'Reports here' : 'Incidents here')));
    if (!list.length) { panel.appendChild(el('p', { 'class': 'muted' }, 'None reported.')); return; }
    var ol = el('ul', { 'class': 'map-list' });
    list.forEach(function (i) { ol.appendChild(incidentCard(i)); });
    panel.appendChild(ol);
  }

  function renderMarkers() {
    clear(markersG);
    var groups = {};
    state.incidents.forEach(function (i) { (groups[i.location_id] = groups[i.location_id] || []).push(i); });
    places.forEach(function (p) {
      var id = p.getAttribute('data-id'), g = groups[id] || [];
      p.classList.toggle('cm-hot', g.some(function (i) { return i.kind !== 'maintenance'; }));
      // buildings that still have unresolved maintenance problems
      p.classList.toggle('cm-hot-m', g.some(function (i) { return i.kind === 'maintenance' && i.open; }));
    });
    Object.keys(groups).forEach(function (id) {
      var loc = LOCS[id]; if (!loc) return;
      var arr = groups[id].slice().sort(function (a, b) { return (a.kind === 'maintenance') - (b.kind === 'maintenance'); }), perRow = 6, gap = 27;
      arr.forEach(function (i, k) {
        var row = Math.floor(k / perRow), inRow = Math.min(perRow, arr.length - row * perRow);
        var col = k % perRow;
        var x = loc.anchor[0] + (col - (inRow - 1) / 2) * gap;
        var y = loc.anchor[1] + row * gap;
        var m = i.kind === 'maintenance';
        var g = sv('g', { 'class': 'cm-marker' + (m ? ' cm-marker-m' : '') + (state.shown === i.key ? ' is-active' : ''), tabindex: 0, role: 'button', 'aria-label': (m ? 'Maintenance ' : '') + i.ref + ', ' + stat(i)[0] });
        if (m) g.appendChild(sv('rect', { x: x - 10, y: y - 10, width: 20, height: 20, rx: 3, transform: 'rotate(45 ' + x + ' ' + y + ')', fill: stat(i)[1] }));
        else g.appendChild(sv('circle', { cx: x, cy: y, r: 12, fill: stat(i)[1] }));
        if (i.urgent) g.appendChild(sv('circle', { cx: x + 11, cy: y - 11, r: 5, fill: '#dc2626', stroke: '#fff', 'stroke-width': 2 }));
        var t = sv('title'); t.textContent = i.ref + ' · ' + (m ? i.title : i.type); g.appendChild(t);
        function open() { state.selected = id; state.shown = i.key; select(id); renderPanel(); renderMarkers(); }
        g.addEventListener('click', function (e) { e.stopPropagation(); open(); });
        g.addEventListener('keydown', function (e) { if (e.key === 'Enter') open(); });
        markersG.appendChild(g);
      });
    });
  }

  function renderSide(data) {
    clear(totals);
    (data.totals_list || [['Total', data.totals.all], ['Pending', data.totals.pending], ['Under review', data.totals.review], ['Resolved', data.totals.resolved]]).forEach(function (t) {
      var d = el('div', { 'class': 'map-total' });
      d.appendChild(el('strong', {}, String(t[1])));
      d.appendChild(el('span', {}, t[0]));
      totals.appendChild(d);
    });
    clear(byBld);
    var counts = {};
    state.incidents.forEach(function (i) { counts[i.location_id] = (counts[i.location_id] || 0) + 1; });
    var ids = Object.keys(counts).sort(function (a, b) { return counts[b] - counts[a]; });
    if (!ids.length) byBld.appendChild(el('li', { 'class': 'muted' }, 'No incidents for these filters.'));
    ids.forEach(function (id) {
      var li = el('li', {});
      var b = el('button', { type: 'button', 'class': 'map-row' });
      b.appendChild(el('span', {}, (LOCS[id].num ? LOCS[id].num + ' · ' : '') + LOCS[id].name));
      b.appendChild(el('strong', {}, String(counts[id])));
      b.addEventListener('click', function () { state.selected = id; state.shown = null; select(id); renderPanel(); });
      li.appendChild(b); byBld.appendChild(li);
    });
    clear(recent);
    state.incidents.slice(0, 6).forEach(function (i) { recent.appendChild(incidentCard(i)); });
    if (!state.incidents.length) recent.appendChild(el('li', { 'class': 'muted' }, 'Nothing to show.'));
    stamp.textContent = 'Updated ' + new Date().toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  }

  function load() {
    fetch(endpoint + '&' + query(), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { if (!r.ok) throw new Error('bad'); return r.json(); })
      .then(function (data) {
        state.incidents = data.incidents; state.type = data.type || 'violation';
        renderMarkers(); renderSide(data); renderPanel();
      })
      .catch(function () { stamp.textContent = 'Could not refresh. Retrying…'; });
  }

  places.forEach(function (p) {
    function open() { state.selected = p.getAttribute('data-id'); state.shown = null; select(state.selected); renderPanel(); renderMarkers(); }
    p.addEventListener('click', open);
    p.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
  });
  svg.addEventListener('click', function (e) {
    if (e.target === svg || e.target.closest('.cm-context')) { state.selected = ''; state.shown = null; select(''); renderPanel(); renderMarkers(); }
  });
  // Administrators can switch between violation incidents and maintenance requests; the status list follows the choice.
  var typeSel = form.elements['type'], statusSel = form.elements['status'], catWrap = document.getElementById('f-category-wrap');
  var setsEl = document.getElementById('map-status-sets');
  function syncType() {
    if (!typeSel || !setsEl) return;
    var sets = JSON.parse(setsEl.textContent), t = typeSel.value, keep = statusSel.value;
    clear(statusSel);
    statusSel.appendChild(el('option', { value: '' }, 'All statuses'));
    (sets[t] || []).forEach(function (s) { var o = el('option', { value: s[0] }, s[1]); if (s[0] === keep) o.selected = true; statusSel.appendChild(o); });
    statusSel.closest('.field').hidden = t === 'all';
    if (catWrap) catWrap.hidden = t !== 'maintenance';
    if (t === 'all') statusSel.value = '';
    if (t !== 'maintenance' && form.elements['category']) form.elements['category'].value = '';
  }
  if (typeSel) { typeSel.addEventListener('change', syncType); syncType(); }
  form.addEventListener('submit', function (e) { e.preventDefault(); load(); });
  form.addEventListener('change', load);
  form.addEventListener('reset', function () { setTimeout(function () { syncType(); load(); }, 0); });
  renderPanel();
  load();
  setInterval(function () { if (!document.hidden) load(); }, 30000);
})();
