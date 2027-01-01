// Progressive enhancement only: every page works without JavaScript.
(function () {
  'use strict';
  var root = document.documentElement;
  var FA = '۰۱۲۳۴۵۶۷۸۹', AR = '٠١٢٣٤٥٦٧٨٩';
  function toLatin(s) {
    return String(s).replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); })
                    .replace(/[٠-٩]/g, function (d) { return AR.indexOf(d); });
  }
  function toFa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ---- Theme toggle ----
  document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sysDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
      var cur = root.getAttribute('data-theme') || (sysDark ? 'dark' : 'light');
      var next = cur === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('gym-theme', next); } catch (e) {}
    });
  });

  // ---- Navigation drawer (mobile) with focus return ----
  var sidebar = document.getElementById('sidebar');
  var scrim = document.querySelector('[data-nav-close]');
  var toggles = document.querySelectorAll('[data-nav-toggle]');
  var lastToggle = null;
  function setNav(open) {
    if (!sidebar) { return; }
    sidebar.classList.toggle('is-open', open);
    toggles.forEach(function (t) { t.setAttribute('aria-expanded', open ? 'true' : 'false'); });
    if (scrim) { scrim.hidden = !open; }
    if (open) { var first = sidebar.querySelector('a'); if (first) { first.focus(); } }
    else if (lastToggle) { lastToggle.focus(); }
  }
  toggles.forEach(function (t) {
    t.addEventListener('click', function () { lastToggle = t; setNav(!sidebar.classList.contains('is-open')); });
  });
  if (scrim) { scrim.addEventListener('click', function () { setNav(false); }); }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) { setNav(false); }
  });

  // ---- Toasts: success/info auto-dismiss, errors stay until closed ----
  function dismiss(t) {
    if (!t || t.classList.contains('is-leaving')) { return; }
    t.classList.add('is-leaving');
    setTimeout(function () { if (t.parentNode) { t.parentNode.removeChild(t); } }, reduceMotion ? 0 : 220);
  }
  document.querySelectorAll('[data-toast]').forEach(function (t) {
    var close = t.querySelector('[data-toast-close]');
    if (close) { close.addEventListener('click', function () { dismiss(t); }); }
    if (t.getAttribute('data-toast') !== 'error') {
      var timer = setTimeout(function () { dismiss(t); }, 6000);
      t.addEventListener('mouseenter', function () { clearTimeout(timer); });
      t.addEventListener('focusin', function () { clearTimeout(timer); });
    }
  });

  // ---- Loading feedback: top bar on navigation, busy state on submit (no double submit) ----
  var loadbar = document.querySelector('.loadbar');
  function startLoad() { if (loadbar) { loadbar.classList.add('is-on'); } }
  window.addEventListener('pageshow', function () {
    if (loadbar) { loadbar.classList.remove('is-on'); }
    document.querySelectorAll('[aria-busy="true"]').forEach(function (b) { b.removeAttribute('aria-busy'); b.disabled = false; });
  });
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || a.target || a.hasAttribute('download')) { return; }
    var href = a.getAttribute('href');
    if (!href || href.charAt(0) === '#' || href.indexOf('tel:') === 0 || href.indexOf('mailto:') === 0 || href.indexOf('r=reports/csv') !== -1) { return; }
    startLoad();
  });
  function markBusy(form, submitter) {
    var btn = submitter && submitter.form === form ? submitter : form.querySelector('button[type=submit], button:not([type])');
    if (btn && btn.getAttribute('formtarget') !== '_blank') {
      btn.setAttribute('aria-busy', 'true');
      // Disable on the next tick so the button's own name/value is still submitted.
      setTimeout(function () { btn.disabled = true; }, 0);
    }
    if (form.hasAttribute('data-download')) {
      // A file download does not navigate away: give the button back after a moment.
      setTimeout(function () { if (btn) { btn.removeAttribute('aria-busy'); btn.disabled = false; } }, 2500);
      return;
    }
    if (form.method.toLowerCase() === 'post' || form.hasAttribute('data-busy')) { startLoad(); }
  }

  // ---- Modal confirm for destructive actions (falls back to window.confirm) ----
  var dlg = document.getElementById('confirm-dialog');
  function confirmModal(message, okLabel, done) {
    if (!dlg || typeof dlg.showModal !== 'function') { done(window.confirm(message)); return; }
    var text = dlg.querySelector('#confirm-text');
    var ok = dlg.querySelector('[data-dialog-ok]');
    text.textContent = message;
    ok.textContent = okLabel || 'تأیید';
    var opener = document.activeElement;
    dlg.returnValue = '';
    dlg.addEventListener('close', function onClose() {
      dlg.removeEventListener('close', onClose);
      if (opener && opener.focus) { opener.focus(); }
      done(dlg.returnValue === 'ok');
    });
    dlg.showModal();
    dlg.querySelector('[data-dialog-cancel]').focus();
  }
  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (form.hasAttribute('data-confirm') && !form.__confirmed) {
      e.preventDefault();
      var submitter = e.submitter || null;
      confirmModal(form.getAttribute('data-confirm'), form.getAttribute('data-confirm-ok'), function (yes) {
        if (!yes) { return; }
        form.__confirmed = true;
        markBusy(form, submitter);
        if (typeof form.requestSubmit === 'function' && submitter) { form.requestSubmit(submitter); } else { form.submit(); }
      });
      return;
    }
    if (!e.defaultPrevented && form.method.toLowerCase() === 'post') { markBusy(form, e.submitter); }
  });

  // ---- Form dialogs: a link with data-dialog opens its <template> form in #form-dialog.
  // Without JS (or without <dialog> support) the link simply opens the full-page form. ----
  var fdlg = document.getElementById('form-dialog');
  var fdlgOpener = null;
  if (fdlg && typeof fdlg.showModal === 'function') {
    document.addEventListener('click', function (e) {
      var a = e.target.closest && e.target.closest('[data-dialog]');
      if (!a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey) { return; }
      var tpl = document.getElementById(a.getAttribute('data-dialog'));
      if (!tpl || !tpl.content) { return; }
      e.preventDefault();
      var slot = fdlg.querySelector('[data-dialog-slot]');
      slot.innerHTML = '';
      slot.appendChild(tpl.content.cloneNode(true));
      var form = slot.querySelector('form');
      if (form && a.getAttribute('data-action')) { form.setAttribute('action', a.getAttribute('data-action')); }
      fdlg.querySelector('#form-dialog-title').textContent = a.getAttribute('data-title') || '';
      var txt = fdlg.querySelector('#form-dialog-text');
      txt.textContent = a.getAttribute('data-text') || '';
      txt.hidden = !a.getAttribute('data-text');
      fdlgOpener = a;
      fdlg.showModal();
      var first = slot.querySelector('textarea, select, input:not([type=hidden]):not([type=radio]):not([type=checkbox])') || slot.querySelector('input:not([type=hidden])');
      if (first) { first.focus(); }
    });
    fdlg.addEventListener('click', function (e) {
      if (e.target.closest('[data-dialog-close]')) { fdlg.close(); }
      else if (e.target === fdlg) { fdlg.close(); } // click on the backdrop
    });
    fdlg.addEventListener('close', function () {
      fdlg.querySelector('[data-dialog-slot]').innerHTML = '';
      if (fdlgOpener && fdlgOpener.focus) { fdlgOpener.focus(); }
    });
  }

  // ---- Global search: live suggestions (listbox, keyboard navigable). Enter without a choice submits the form. ----
  document.querySelectorAll('[data-live-search]').forEach(function (form) {
    var input = form.querySelector('input[type=search]'), list = form.querySelector('[role=listbox]');
    if (!input || !list || !window.fetch) { return; }
    var timer = null, active = -1, last = '';
    function close() { list.hidden = true; list.innerHTML = ''; input.setAttribute('aria-expanded', 'false'); input.removeAttribute('aria-activedescendant'); active = -1; }
    function setActive(i) {
      var opts = list.querySelectorAll('[role=option]');
      if (!opts.length) { return; }
      active = (i + opts.length) % opts.length;
      opts.forEach(function (o, k) { o.setAttribute('aria-selected', k === active ? 'true' : 'false'); });
      input.setAttribute('aria-activedescendant', opts[active].id);
    }
    function render(data) {
      list.innerHTML = '';
      if (!data.items.length) {
        var e = document.createElement('li'); e.className = 'qs-empty'; e.textContent = 'نتیجه‌ای پیدا نشد'; list.appendChild(e);
      }
      data.items.forEach(function (it, k) {
        var li = document.createElement('li'); li.setAttribute('role', 'option'); li.id = 'qs-opt-' + k; li.setAttribute('aria-selected', 'false');
        var a = document.createElement('a'); a.href = it.url; a.tabIndex = -1;
        var t = document.createElement('span'); t.className = 'qs-type'; t.textContent = it.type;
        var l = document.createElement('strong'); l.textContent = it.label;
        var s = document.createElement('small'); s.textContent = it.sub || '';
        a.appendChild(t); a.appendChild(l); a.appendChild(s); li.appendChild(a); list.appendChild(li);
      });
      var all = document.createElement('li'); all.className = 'qs-all';
      var aa = document.createElement('a'); aa.href = data.all; aa.textContent = 'همه نتایج «' + data.q + '»'; all.appendChild(aa); list.appendChild(all);
      list.hidden = false; input.setAttribute('aria-expanded', 'true'); active = -1;
    }
    input.addEventListener('input', function () {
      clearTimeout(timer);
      var q = input.value.trim();
      if (q.length < 2) { close(); return; }
      timer = setTimeout(function () {
        if (q === last) { return; }
        last = q;
        fetch(form.getAttribute('data-live-search') + '&q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.ok ? r.json() : null; })
          .then(function (d) { if (d && input.value.trim() === q) { render(d); } })
          .catch(function () {});
      }, 180);
    });
    input.addEventListener('keydown', function (e) {
      if (list.hidden) { return; }
      if (e.key === 'ArrowDown') { e.preventDefault(); setActive(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); setActive(active - 1); }
      else if (e.key === 'Escape') { close(); }
      else if (e.key === 'Enter' && active >= 0) {
        e.preventDefault();
        var a = list.querySelectorAll('[role=option]')[active].querySelector('a');
        startLoad(); window.location.href = a.href;
      }
    });
    input.addEventListener('blur', function () { setTimeout(close, 150); });
  });

  // ---- "Select all" checkbox for a bulk form (inputs may live outside it via form="...") ----
  document.querySelectorAll('[data-check-all]').forEach(function (all) {
    var id = all.getAttribute('data-check-all');
    function boxes() { return document.querySelectorAll('input[type=checkbox][form="' + id + '"]:not(:disabled)'); }
    all.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = all.checked; }); });
  });

  // ---- Filters that apply on change ----
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) { startLoad(); el.form.submit(); } });
  });

  // ---- Attendance: set every row to one status ----
  document.querySelectorAll('[data-mark-all]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-mark-all');
      btn.closest('form').querySelectorAll('input[type=radio][value="' + v + '"]').forEach(function (r) { r.checked = true; });
    });
  });

  // ---- Money inputs: live thousands separators in Persian digits ----
  function fmtMoney(v) {
    var digits = toLatin(v).replace(/[^\d]/g, '').replace(/^0+(?=\d)/, '');
    if (!digits) { return ''; }
    return toFa(digits.replace(/\B(?=(\d{3})+(?!\d))/g, '٬'));
  }
  document.querySelectorAll('input.money').forEach(function (inp) {
    inp.addEventListener('input', function () {
      var before = inp.value.length, pos = inp.selectionStart;
      inp.value = fmtMoney(inp.value);
      if (pos !== null && document.activeElement === inp) {
        var p = Math.max(0, pos + (inp.value.length - before));
        try { inp.setSelectionRange(p, p); } catch (err) {}
      }
    });
  });
  // Quick-fill amount buttons (e.g. "pay full balance").
  document.querySelectorAll('[data-fill-amount]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = document.getElementById(b.getAttribute('data-fill-target'));
      if (t) { t.value = fmtMoney(b.getAttribute('data-fill-amount')); t.focus(); }
    });
  });

  // ---- Reference number needed only for card/transfer ----
  document.querySelectorAll('[data-method-select]').forEach(function (group) {
    var ref = document.getElementById(group.getAttribute('data-method-select'));
    function sync() {
      var c = group.querySelector('input:checked');
      var need = c && (c.value === 'card' || c.value === 'transfer');
      if (ref) { ref.closest('.field').classList.toggle('is-optional', !need); ref.required = !!need; }
    }
    group.addEventListener('change', sync); sync();
  });

  // ---- Password visibility ----
  document.querySelectorAll('[data-pw-toggle]').forEach(function (b) {
    var inp = document.getElementById(b.getAttribute('data-pw-toggle'));
    b.addEventListener('click', function () {
      var show = inp.type === 'password';
      inp.type = show ? 'text' : 'password';
      b.setAttribute('aria-pressed', show ? 'true' : 'false');
      b.setAttribute('aria-label', show ? 'پنهان کردن رمز' : 'نمایش رمز');
    });
  });

  // ---- Print ----
  document.querySelectorAll('[data-print]').forEach(function (b) { b.addEventListener('click', function () { window.print(); }); });

  // ---- Chart tooltips (hover + keyboard focus) ----
  document.querySelectorAll('.chart-box').forEach(function (box) {
    var tip = document.createElement('div');
    tip.className = 'chart-tip'; tip.hidden = true; tip.setAttribute('role', 'status');
    box.appendChild(tip);
    function show(pt) {
      var br = box.getBoundingClientRect(), r = pt.getBoundingClientRect();
      tip.innerHTML = '';
      var s = document.createElement('strong'); s.textContent = pt.getAttribute('data-tip-value'); tip.appendChild(s);
      tip.appendChild(document.createTextNode(pt.getAttribute('data-tip-title')));
      var extra = pt.getAttribute('data-tip-extra');
      if (extra) { tip.appendChild(document.createElement('br')); tip.appendChild(document.createTextNode(extra)); }
      tip.hidden = false;
      var x = r.left + r.width / 2 - br.left, y = r.top - br.top;
      var half = tip.offsetWidth / 2;
      x = Math.min(Math.max(x, half + 4), br.width - half - 4);
      tip.style.left = x + 'px';
      tip.style.top = y + 'px';
      box.querySelectorAll('.chart-pt.is-hover').forEach(function (g) { g.classList.remove('is-hover'); });
      pt.classList.add('is-hover');
    }
    function hide() { tip.hidden = true; box.querySelectorAll('.chart-pt.is-hover').forEach(function (g) { g.classList.remove('is-hover'); }); }
    box.querySelectorAll('.chart-pt').forEach(function (pt) {
      pt.addEventListener('mouseenter', function () { show(pt); });
      pt.addEventListener('focus', function () { show(pt); });
      pt.addEventListener('mouseleave', hide);
      pt.addEventListener('blur', hide);
    });
  });
})();

// ---- v4 enhancements: PWA, notification bell, action menus, payment form, plan form ----
(function () {
  'use strict';
  var FA = '۰۱۲۳۴۵۶۷۸۹';
  function toFa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
  function money(n) { return toFa(String(n).replace(/\B(?=(\d{3})+(?!\d))/g, '٬')); }
  var body = document.body;

  // PWA: register the shell-only service worker (scope = app folder).
  var sw = body && body.getAttribute('data-sw');
  if (sw && 'serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
    window.addEventListener('load', function () {
      navigator.serviceWorker.register(sw).then(function () { body.setAttribute('data-sw-ready', '1'); })
        .catch(function () { /* optional */ });
    });
  }
  // "Install app" buttons appear only when the browser offers installation (Android/Chrome).
  var deferred = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault();
    deferred = e;
    document.querySelectorAll('[data-install]').forEach(function (b) { b.hidden = false; });
  });
  document.querySelectorAll('[data-install]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (!deferred) { return; }
      deferred.prompt();
      deferred.userChoice.finally(function () { deferred = null; b.hidden = true; });
    });
  });

  // Notification bell: refresh the unread count every 3 minutes while visible (also keeps a
  // kiosk session alive). Failures are silent.
  var notifyUrl = body && body.getAttribute('data-notify');
  function poll() {
    if (!notifyUrl || document.hidden) { return; }
    fetch(notifyUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) {
        if (!j || typeof j.unread !== 'number') { return; }
        document.querySelectorAll('[data-bell-count]').forEach(function (c) {
          c.textContent = j.unread > 99 ? '۹۹+' : toFa(j.unread);
          c.hidden = j.unread === 0;
        });
      }).catch(function () {});
  }
  if (notifyUrl) { setInterval(poll, 180000); document.addEventListener('visibilitychange', poll); }

  // Action menus (<details data-menu>): close on outside click / Escape; one open at a time.
  var menus = document.querySelectorAll('details[data-menu]');
  menus.forEach(function (m) {
    m.addEventListener('toggle', function () {
      if (m.open) {
        menus.forEach(function (o) { if (o !== m) { o.open = false; } });
        var first = m.querySelector('.menu-list a, .menu-list button');
        if (first) { first.focus(); }
      }
    });
    m.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && m.open) { m.open = false; m.querySelector('summary').focus(); }
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        var items = Array.prototype.slice.call(m.querySelectorAll('.menu-list a, .menu-list button'));
        var i = items.indexOf(document.activeElement);
        if (i >= 0) { e.preventDefault(); items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus(); }
      }
    });
  });
  document.addEventListener('click', function (e) {
    menus.forEach(function (m) { if (m.open && !m.contains(e.target)) { m.open = false; } });
  });

  // Portal payment: choosing a later charge also selects the earlier ones (FIFO); live total preview.
  document.querySelectorAll('[data-pay-form]').forEach(function (form) {
    var boxes = Array.prototype.slice.call(form.querySelectorAll('[data-pay-charges] input[type=checkbox]'));
    var total = form.querySelector('[data-pay-total]');
    var fs = form.querySelector('[data-pay-charges]');
    var btn = form.querySelector('[data-pay-btn]');
    function mode() { var r = form.querySelector('[data-pay-mode]:checked'); return r ? r.value : 'all'; }
    function update() {
      var m = mode();
      fs.classList.toggle('is-off', m !== 'charges');
      boxes.forEach(function (b) { b.disabled = m !== 'charges'; });
      var sum = 0;
      if (m === 'all') { sum = parseInt(total.getAttribute('data-all'), 10) || 0; }
      else { boxes.forEach(function (b) { if (b.checked) { sum += parseInt(b.getAttribute('data-remaining'), 10) || 0; } });
             sum = Math.min(sum, parseInt(total.getAttribute('data-cap'), 10) || sum); }
      total.textContent = money(sum);
      if (btn) { btn.disabled = sum <= 0; }
    }
    boxes.forEach(function (b, i) {
      b.addEventListener('change', function () {
        if (b.checked) { for (var k = 0; k < i; k++) { boxes[k].checked = true; } }
        else { for (var j = i + 1; j < boxes.length; j++) { boxes[j].checked = false; } }
        update();
      });
    });
    form.querySelectorAll('[data-pay-mode]').forEach(function (r) { r.addEventListener('change', update); });
    update();
  });

  // Plan form: the sessions field only matters for session packs.
  document.querySelectorAll('[data-plan-kind]').forEach(function (seg) {
    var field = document.querySelector('[data-sessions-field]');
    function upd() {
      var r = seg.querySelector('input:checked');
      if (field) { field.hidden = !r || r.value !== 'sessions'; }
    }
    seg.addEventListener('change', upd);
    upd();
  });
})();
