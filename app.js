(function () {
  'use strict';

  /* Mobile menu */
  var body = document.body;
  var menuBtn = document.getElementById('menu-btn');
  var scrim = document.getElementById('scrim');
  function setNav(open) {
    body.classList.toggle('nav-open', open);
    if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
  }
  if (menuBtn) menuBtn.addEventListener('click', function () { setNav(!body.classList.contains('nav-open')); });
  if (scrim) scrim.addEventListener('click', function () { setNav(false); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setNav(false); });

  /* Dismiss messages */
  document.addEventListener('click', function (e) {
    var close = e.target.closest('.alert-close');
    if (close) close.closest('.alert').remove();
  });

  /* Confirmation dialog for risky actions */
  var dialog = document.getElementById('confirm-dialog');
  var pendingForm = null;
  function askConfirm(form, message) {
    if (!dialog || typeof dialog.showModal !== 'function') {
      if (window.confirm(message)) { form.dataset.confirmed = '1'; form.submit(); }
      return;
    }
    pendingForm = form;
    document.getElementById('confirm-text').textContent = message;
    dialog.showModal();
  }
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form.dataset || !form.dataset.confirm || form.dataset.confirmed === '1') return;
    if (form.dataset.confirmField) {
      var field = form.elements[form.dataset.confirmField];
      if (!field || field.value !== form.dataset.confirmValue) return;
    }
    e.preventDefault();
    askConfirm(form, form.dataset.confirm);
  });
  if (dialog) {
    document.getElementById('confirm-cancel').addEventListener('click', function () { pendingForm = null; dialog.close(); });
    document.getElementById('confirm-ok').addEventListener('click', function () {
      var f = pendingForm; pendingForm = null; dialog.close();
      if (f) { f.dataset.confirmed = '1'; f.submit(); }
    });
  }

  /* Prevent double submits */
  document.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    var btns = e.target.querySelectorAll('button[type="submit"]');
    setTimeout(function () { btns.forEach(function (b) { b.disabled = true; }); }, 0);
  });
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = false; });
  });

  /* Show fields that depend on the selected role */
  var role = document.getElementById('role');
  var dependent = document.querySelectorAll('[data-show-for]');
  function syncRole() {
    if (!role) return;
    dependent.forEach(function (el) {
      var show = el.dataset.showFor.split(',').indexOf(role.value) !== -1;
      el.hidden = !show;
    });
  }
  if (role && dependent.length) { role.addEventListener('change', syncRole); syncRole(); }

  /* Let reporters specify a custom incident type when they choose Other */
  var incidentType = document.getElementById('type');
  var customTypeField = document.getElementById('custom-type-field');
  var customTypeInput = document.getElementById('custom_type');
  if (incidentType && customTypeField && customTypeInput) {
    function syncCustomType() {
      var show = incidentType.value === 'Other';
      customTypeField.hidden = !show;
      customTypeInput.required = show;
      if (!show) customTypeInput.value = '';
    }
    incidentType.addEventListener('change', syncCustomType);
    syncCustomType();
  }

  /* Show / hide password: every password field gets an eye button */
  var EYE = '<svg class="pw-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
  var EYE_OFF = '<svg class="pw-eye" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><path d="M14.12 14.12a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
  function enhancePassword(input) {
    if (input.dataset.pwReady) return;
    input.dataset.pwReady = '1';
    var wrap = document.createElement('span');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-label', 'Show password');
    btn.setAttribute('aria-pressed', 'false');
    btn.innerHTML = EYE;
    wrap.appendChild(btn);
    function set(show) {
      input.type = show ? 'text' : 'password';
      btn.innerHTML = show ? EYE_OFF : EYE;
      btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    }
    btn.addEventListener('click', function () {
      set(input.type === 'password');
      input.focus({ preventScroll: true });
    });
    // never leave a password visible after submitting or coming back to the page
    if (input.form) input.form.addEventListener('submit', function () { set(false); });
    window.addEventListener('pageshow', function () { set(false); });
  }
  document.querySelectorAll('input[type="password"]').forEach(enhancePassword);

  /* Confirm-password check (works on any field with data-match="<other field id>") */
  document.querySelectorAll('input[data-match]').forEach(function (conf) {
    var main = document.getElementById(conf.dataset.match);
    if (!main) return;
    var wrap = conf.closest('.pw-wrap') || conf;
    var msg = document.createElement('p');
    msg.className = 'hint pw-match';
    msg.hidden = true;
    wrap.insertAdjacentElement('afterend', msg);
    function check() {
      if (conf.value === '') { msg.hidden = true; return true; }
      var ok = conf.value === main.value;
      msg.hidden = false;
      msg.textContent = ok ? 'Passwords match.' : 'The two passwords do not match.';
      msg.classList.toggle('is-bad', !ok);
      msg.classList.toggle('is-good', ok);
      return ok;
    }
    conf.addEventListener('input', check);
    main.addEventListener('input', check);
    if (conf.form) conf.form.addEventListener('submit', function (e) {
      if ((main.value !== '' || conf.value !== '') && main.value !== conf.value) {
        e.preventDefault(); check(); conf.focus();
        setTimeout(function () { conf.form.querySelectorAll('button[type="submit"]').forEach(function (b) { b.disabled = false; }); }, 0);
      }
    });
  });

  /* Filters that apply themselves when a dropdown or date changes; search applies after a short pause */
  document.querySelectorAll('form[data-autosubmit]').forEach(function (f) {
    f.addEventListener('change', function (e) { if (e.target.matches('select, input[type="date"]')) f.submit(); });
    var timer;
    var search = f.querySelector('input[type="search"]');
    if (search) {
      var start = search.value;
      search.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(function () { if (search.value !== start) f.submit(); }, 600); });
    }
  });

  /* Student search for guards: type a number or name, pick a registered student to fill the form */
  var lookupNo = document.querySelector('[data-student-lookup]');
  if (lookupNo) {
    var nameIn = document.getElementById('student_name');
    var deptIn = document.getElementById('department');
    var noIn = document.getElementById('student_no');
    var list = document.createElement('ul');
    list.className = 'lookup-list'; list.hidden = true; list.setAttribute('role', 'listbox');
    var status = document.createElement('p');
    status.className = 'hint lookup-status'; status.setAttribute('role', 'status');
    var grid = noIn.closest('.form-grid');
    grid.insertAdjacentElement('afterend', status);
    grid.insertAdjacentElement('afterend', list);
    var tm, seq = 0;
    function say(t, cls) { status.textContent = t; status.className = 'hint lookup-status' + (cls ? ' ' + cls : ''); }
    function pick(r) {
      noIn.value = r.student_no; nameIn.value = r.name;
      for (var i = 0; i < deptIn.options.length; i++) if (deptIn.options[i].value === r.department) deptIn.selectedIndex = i;
      list.hidden = true; say('Verified: ' + r.name + ' (' + r.student_no + ') is a registered student.', 'is-good');
    }
    function run(q) {
      var mine = ++seq;
      fetch(lookupNo.dataset.studentLookup + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (d) {
          if (mine !== seq) return;
          while (list.firstChild) list.removeChild(list.firstChild);
          var exact = d.results.filter(function (r) { return r.student_no.toLowerCase() === q.toLowerCase(); });
          if (exact.length === 1 && q === noIn.value.trim()) { pick(exact[0]); return; }
          d.results.forEach(function (r) {
            var li = document.createElement('li'); var b = document.createElement('button'); b.type = 'button';
            b.textContent = r.name + ' · ' + r.student_no + (r.department ? ' · ' + r.department : '');
            b.addEventListener('click', function () { pick(r); });
            li.appendChild(b); list.appendChild(li);
          });
          list.hidden = d.results.length === 0;
          say(d.results.length ? 'Pick a student from the list to fill in the details.' : 'No registered student matches. You can still submit what you know.', d.results.length ? '' : 'is-warn');
        })
        .catch(function () { say('Could not search right now. You can still type the details.', 'is-warn'); });
    }
    function onType(el) {
      return function () {
        clearTimeout(tm); var q = el.value.trim();
        if (q.length < 3) { list.hidden = true; say(''); return; }
        tm = setTimeout(function () { run(q); }, 300);
      };
    }
    noIn.addEventListener('input', onType(noIn)); nameIn.addEventListener('input', onType(nameIn));
    document.addEventListener('click', function (e) { if (!list.contains(e.target) && e.target !== noIn && e.target !== nameIn) list.hidden = true; });
  }

  /* Print view */
  if (body.dataset.autoprint) window.addEventListener('load', function () { setTimeout(window.print, 300); });

  /* Dark mode: remembers the choice on this device only */
  var themeBtn = document.getElementById('theme-btn');
  function setTheme(t) {
    if (t === 'dark') document.documentElement.setAttribute('data-theme', 'dark'); else document.documentElement.removeAttribute('data-theme');
    try { localStorage.setItem('theme', t); } catch (e) {}
    var meta = document.querySelector('meta[name="theme-color"]'); if (meta) meta.setAttribute('content', t === 'dark' ? '#0f1a14' : '#15803d');
    document.querySelectorAll('.theme-btn').forEach(function (b) {
      b.setAttribute('aria-label', t === 'dark' ? 'Switch to light mode' : 'Switch to dark mode');
      b.setAttribute('aria-pressed', t === 'dark' ? 'true' : 'false');
    });
  }
  document.querySelectorAll('.theme-btn').forEach(function (b) {
    b.addEventListener('click', function () { setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark'); });
  });
  setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light');

  /* Install as an app (works on https or localhost) */
  if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () { navigator.serviceWorker.register('sw.js').catch(function () {}); });
  }
  var installBtn = document.getElementById('install-btn'), deferred = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e; if (installBtn) installBtn.hidden = false;
  });
  if (installBtn) installBtn.addEventListener('click', function () {
    if (!deferred) return;
    deferred.prompt();
    deferred.userChoice.finally(function () { deferred = null; installBtn.hidden = true; });
  });
  window.addEventListener('appinstalled', function () { if (installBtn) installBtn.hidden = true; });
})();
