// Progressive enhancement only: every page works without JavaScript.
(function () {
  'use strict';
  var root = document.documentElement;

  // Theme toggle: system -> opposite of system -> back to system.
  document.querySelectorAll('[data-theme-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var sysDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
      var cur = root.getAttribute('data-theme') || (sysDark ? 'dark' : 'light');
      var next = cur === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try { localStorage.setItem('gym-theme', next); } catch (e) {}
    });
  });

  // Mobile navigation drawer.
  var sidebar = document.getElementById('sidebar');
  var scrim = document.querySelector('[data-nav-close]');
  var toggle = document.querySelector('[data-nav-toggle]');
  function setNav(open) {
    if (!sidebar || !toggle) { return; }
    sidebar.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    if (scrim) { scrim.hidden = !open; }
    if (open) { var first = sidebar.querySelector('a'); if (first) { first.focus(); } }
  }
  if (toggle) { toggle.addEventListener('click', function () { setNav(!sidebar.classList.contains('is-open')); }); }
  if (scrim) { scrim.addEventListener('click', function () { setNav(false); }); }
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && sidebar && sidebar.classList.contains('is-open')) { setNav(false); toggle.focus(); }
  });

  // Confirm destructive actions.
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
    });
  });

  // Filters that apply on change.
  document.querySelectorAll('[data-autosubmit]').forEach(function (el) {
    el.addEventListener('change', function () { if (el.form) { el.form.submit(); } });
  });

  // Attendance: set every row to one status in a single tap.
  document.querySelectorAll('[data-mark-all]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var v = btn.getAttribute('data-mark-all');
      var form = btn.closest('form');
      form.querySelectorAll('input[type=radio][value="' + v + '"]').forEach(function (r) { r.checked = true; });
    });
  });

  // Jalali date inputs: convert typed Persian digits to the canonical form and auto-insert slashes.
  var fa = '۰۱۲۳۴۵۶۷۸۹', ar = '٠١٢٣٤٥٦٧٨٩';
  document.querySelectorAll('input.jdate').forEach(function (inp) {
    inp.addEventListener('blur', function () {
      var s = inp.value.replace(/[۰-۹]/g, function (d) { return fa.indexOf(d); })
                       .replace(/[٠-٩]/g, function (d) { return ar.indexOf(d); })
                       .replace(/[-.]/g, '/').trim();
      var m = s.match(/^(\d{4})\/?(\d{1,2})\/?(\d{1,2})$/);
      if (m) { s = m[1] + '/' + ('0' + m[2]).slice(-2) + '/' + ('0' + m[3]).slice(-2); }
      inp.value = s.replace(/\d/g, function (d) { return fa[d]; });
    });
  });
})();
