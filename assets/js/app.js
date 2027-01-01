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
