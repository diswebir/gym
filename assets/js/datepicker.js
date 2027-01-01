/*
 * Jalali (Shamsi) date picker — vanilla JS, no dependencies, CSP-safe (no inline code/styles).
 * Enhances every <input class="jdate">: the text field keeps working on its own (type
 * "۱۴۰۵/۱۰/۱۱" with Persian or Latin digits); the calendar button adds a popup month grid.
 *
 * Keyboard (in the grid): ←/→ next/previous day (RTL), ↑/↓ week, PageUp/PageDown month,
 * Shift+PageUp/PageDown year, Home/End start/end of week, Enter/Space pick, Esc close.
 * Alt+↓ on the input opens the calendar.
 */
(function () {
  'use strict';
  var FA = '۰۱۲۳۴۵۶۷۸۹', AR = '٠١٢٣٤٥٦٧٨٩';
  var MONTHS = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
  var WD = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];
  var WD_LONG = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
  var SVGNS = 'http://www.w3.org/2000/svg';

  function fa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
  function latin(s) {
    return String(s).replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return AR.indexOf(d); });
  }
  function div(a, b) { return ~~(a / b); }

  // Same 33-year arithmetic algorithm as app/core/Jdate.php.
  function toJalali(gy, gm, gd) {
    var gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
    var gy2 = gm > 2 ? gy + 1 : gy;
    var days = 355666 + 365 * gy + div(gy2 + 3, 4) - div(gy2 + 99, 100) + div(gy2 + 399, 400) + gd + gdm[gm - 1];
    var jy = -1595 + 33 * div(days, 12053); days %= 12053;
    jy += 4 * div(days, 1461); days %= 1461;
    if (days > 365) { jy += div(days - 1, 365); days = (days - 1) % 365; }
    var jm = days < 186 ? 1 + div(days, 31) : 7 + div(days - 186, 30);
    var jd = 1 + (days < 186 ? days % 31 : (days - 186) % 30);
    return [jy, jm, jd];
  }
  function toGregorian(jy, jm, jd) {
    jy += 1595;
    var days = -355668 + 365 * jy + div(jy, 33) * 8 + div((jy % 33) + 3, 4) + jd + (jm < 7 ? (jm - 1) * 31 : (jm - 7) * 30 + 186);
    var gy = 400 * div(days, 146097); days %= 146097;
    if (days > 36524) { gy += 100 * div(--days, 36524); days %= 36524; if (days >= 365) { days++; } }
    gy += 4 * div(days, 1461); days %= 1461;
    if (days > 365) { gy += div(days - 1, 365); days = (days - 1) % 365; }
    var gd = days + 1;
    var sal = [0, 31, (gy % 4 === 0 && gy % 100 !== 0) || gy % 400 === 0 ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    var gm = 0;
    for (; gm < 13 && gd > sal[gm]; gm++) { gd -= sal[gm]; }
    return [gy, gm, gd];
  }
  function isLeap(jy) { var g = toGregorian(jy, 12, 30), j = toJalali(g[0], g[1], g[2]); return j[1] === 12 && j[2] === 30; }
  function monthLen(jy, jm) { return jm <= 6 ? 31 : (jm <= 11 ? 30 : (isLeap(jy) ? 30 : 29)); }
  function weekday(jy, jm, jd) { var g = toGregorian(jy, jm, jd); return (new Date(g[0], g[1] - 1, g[2]).getDay() + 1) % 7; }
  function todayJ() { var d = new Date(); return toJalali(d.getFullYear(), d.getMonth() + 1, d.getDate()); }
  function cmp(a, b) { return a[0] - b[0] || a[1] - b[1] || a[2] - b[2]; }
  function fmt(j) { return fa(j[0] + '/' + ('0' + j[1]).slice(-2) + '/' + ('0' + j[2]).slice(-2)); }
  function parse(v) {
    var m = latin(v).trim().replace(/[-.]/g, '/').match(/^(\d{4})\/?(\d{1,2})\/?(\d{1,2})$/);
    if (!m) { return null; }
    var j = [+m[1], +m[2], +m[3]];
    if (j[1] < 1 || j[1] > 12 || j[2] < 1 || j[2] > monthLen(j[0], j[1])) { return null; }
    return j;
  }
  function addDays(j, n) {
    var g = toGregorian(j[0], j[1], j[2]);
    var d = new Date(g[0], g[1] - 1, g[2] + n);
    return toJalali(d.getFullYear(), d.getMonth() + 1, d.getDate());
  }
  function addMonths(j, n) {
    var idx = j[0] * 12 + (j[1] - 1) + n, y = div(idx, 12), m = idx % 12 + 1;
    return [y, m, Math.min(j[2], monthLen(y, m))];
  }
  function svgIcon(d) {
    var s = document.createElementNS(SVGNS, 'svg');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('class', 'icon'); s.setAttribute('aria-hidden', 'true');
    s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.8');
    s.setAttribute('stroke-linecap', 'round'); s.setAttribute('stroke-linejoin', 'round');
    var p = document.createElementNS(SVGNS, 'path'); p.setAttribute('d', d); s.appendChild(p);
    return s;
  }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) { e.className = cls; } if (text != null) { e.textContent = text; } return e; }

  var uid = 0;
  function enhance(input) {
    if (input.__jdp) { return; }
    input.__jdp = true;
    var id = 'jdp' + (++uid);
    var wrap = el('span', 'jdp-wrap');
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var btn = el('button', 'jdp-btn');
    btn.type = 'button';
    btn.setAttribute('aria-label', 'باز کردن تقویم');
    btn.setAttribute('aria-haspopup', 'dialog');
    btn.setAttribute('aria-expanded', 'false');
    btn.setAttribute('aria-controls', id);
    btn.appendChild(svgIcon('M4 6.5h16v13.5H4zM4 10.5h16M8.5 3.5v4M15.5 3.5v4'));
    wrap.appendChild(btn);

    var pop = null, view = null, focus = null;
    var max = input.getAttribute('data-max') === 'today' ? todayJ() : null;

    function selected() { return parse(input.value); }
    function close(returnFocus) {
      if (!pop) { return; }
      pop.parentNode.removeChild(pop); pop = null;
      btn.setAttribute('aria-expanded', 'false');
      document.removeEventListener('mousedown', outside, true);
      if (returnFocus) { input.focus(); }
    }
    function outside(e) { if (pop && !wrap.contains(e.target)) { close(false); } }
    function pick(j) {
      input.value = fmt(j);
      input.dispatchEvent(new Event('input', { bubbles: true }));
      input.dispatchEvent(new Event('change', { bubbles: true }));
      close(true);
    }
    function render() {
      var title = pop.querySelector('.jdp-title');
      title.textContent = MONTHS[view[1] - 1] + ' ' + fa(view[0]);
      var tbody = pop.querySelector('tbody');
      tbody.innerHTML = '';
      var first = weekday(view[0], view[1], 1), len = monthLen(view[0], view[1]);
      var prev = addMonths([view[0], view[1], 1], -1), prevLen = monthLen(prev[0], prev[1]);
      var sel = selected(), today = todayJ();
      var cells = [];
      for (var i = 0; i < first; i++) { cells.push([prev[0], prev[1], prevLen - first + 1 + i, true]); }
      for (var d = 1; d <= len; d++) { cells.push([view[0], view[1], d, false]); }
      var next = addMonths([view[0], view[1], 1], 1), nd = 1;
      while (cells.length % 7 !== 0 || cells.length < 42) { cells.push([next[0], next[1], nd++, true]); }
      for (var r = 0; r < cells.length; r += 7) {
        var tr = el('tr');
        for (var c = 0; c < 7; c++) {
          var cell = cells[r + c], j = [cell[0], cell[1], cell[2]];
          var td = el('td'); td.setAttribute('role', 'gridcell');
          var b = el('button', 'jdp-day' + (cell[3] ? ' is-out' : '') + (cmp(j, today) === 0 ? ' is-today' : ''), fa(cell[2]));
          b.type = 'button';
          b.tabIndex = cmp(j, focus) === 0 ? 0 : -1;
          b.setAttribute('aria-label', WD_LONG[c] + ' ' + fa(cell[2]) + ' ' + MONTHS[cell[1] - 1] + ' ' + fa(cell[0]));
          b.setAttribute('aria-selected', sel && cmp(j, sel) === 0 ? 'true' : 'false');
          if (cmp(j, today) === 0) { b.setAttribute('aria-current', 'date'); }
          if (max && cmp(j, max) > 0) { b.disabled = true; }
          b.__j = j;
          td.appendChild(b); tr.appendChild(td);
        }
        tbody.appendChild(tr);
      }
    }
    function moveFocus(j) {
      if (max && cmp(j, max) > 0) { j = max; }
      focus = j;
      if (j[0] !== view[0] || j[1] !== view[1]) { view = [j[0], j[1], 1]; }
      render();
      var b = pop.querySelector('.jdp-day[tabindex="0"]');
      if (b) { b.focus(); }
    }
    function open() {
      if (pop) { return; }
      focus = selected() || todayJ();
      if (max && cmp(focus, max) > 0) { focus = max; }
      view = [focus[0], focus[1], 1];
      pop = el('div', 'jdp');
      pop.id = id;
      pop.setAttribute('role', 'dialog');
      pop.setAttribute('aria-label', 'انتخاب تاریخ');
      var head = el('div', 'jdp-head');
      var prevB = el('button', 'jdp-nav'); prevB.type = 'button'; prevB.setAttribute('aria-label', 'ماه قبل');
      prevB.appendChild(svgIcon('M9 6l6 6-6 6'));
      var nextB = el('button', 'jdp-nav'); nextB.type = 'button'; nextB.setAttribute('aria-label', 'ماه بعد');
      nextB.appendChild(svgIcon('M15 6l-6 6 6 6'));
      var title = el('div', 'jdp-title'); title.setAttribute('aria-live', 'polite');
      head.appendChild(prevB); head.appendChild(title); head.appendChild(nextB);
      var table = el('table', 'jdp-grid'); table.setAttribute('role', 'grid');
      var thead = el('thead'), htr = el('tr');
      WD.forEach(function (w, i) { var th = el('th', '', w); th.setAttribute('abbr', WD_LONG[i]); th.setAttribute('scope', 'col'); htr.appendChild(th); });
      thead.appendChild(htr); table.appendChild(thead); table.appendChild(el('tbody'));
      var foot = el('div', 'jdp-foot');
      var todayB = el('button', 'btn btn-sm btn-ghost', 'امروز'); todayB.type = 'button';
      var clearB = el('button', 'btn btn-sm btn-ghost', 'پاک کردن'); clearB.type = 'button';
      foot.appendChild(todayB); foot.appendChild(clearB);
      pop.appendChild(head); pop.appendChild(table); pop.appendChild(foot);
      wrap.appendChild(pop);
      // Flip upward when there is no room below.
      var r = wrap.getBoundingClientRect();
      if (window.innerHeight - r.bottom < 360 && r.top > 360) { pop.classList.add('is-up'); }
      btn.setAttribute('aria-expanded', 'true');
      render();

      prevB.addEventListener('click', function () { view = addMonths(view, -1); focus = [view[0], view[1], Math.min(focus[2], monthLen(view[0], view[1]))]; render(); });
      nextB.addEventListener('click', function () { view = addMonths(view, 1); focus = [view[0], view[1], Math.min(focus[2], monthLen(view[0], view[1]))]; render(); });
      todayB.addEventListener('click', function () { pick(todayJ()); });
      clearB.addEventListener('click', function () { input.value = ''; input.dispatchEvent(new Event('change', { bubbles: true })); close(true); });
      table.addEventListener('click', function (e) {
        var b = e.target.closest('.jdp-day');
        if (b && !b.disabled) { pick(b.__j); }
      });
      pop.addEventListener('keydown', function (e) {
        var b = e.target.closest && e.target.closest('.jdp-day');
        if (e.key === 'Escape') { e.preventDefault(); close(true); return; }
        if (!b) { return; }
        var j = b.__j, n = null;
        switch (e.key) {
          case 'ArrowRight': n = addDays(j, -1); break;   // RTL: right is earlier
          case 'ArrowLeft': n = addDays(j, 1); break;
          case 'ArrowUp': n = addDays(j, -7); break;
          case 'ArrowDown': n = addDays(j, 7); break;
          case 'PageUp': n = addMonths(j, e.shiftKey ? -12 : -1); break;
          case 'PageDown': n = addMonths(j, e.shiftKey ? 12 : 1); break;
          case 'Home': n = addDays(j, -weekday(j[0], j[1], j[2])); break;
          case 'End': n = addDays(j, 6 - weekday(j[0], j[1], j[2])); break;
          case 'Enter': case ' ': e.preventDefault(); if (!b.disabled) { pick(j); } return;
          default: return;
        }
        e.preventDefault();
        moveFocus(n);
      });
      pop.addEventListener('focusout', function (e) {
        if (pop && e.relatedTarget && !wrap.contains(e.relatedTarget)) { close(false); }
      });
      document.addEventListener('mousedown', outside, true);
      var f = pop.querySelector('.jdp-day[tabindex="0"]');
      if (f) { f.focus({ preventScroll: true }); }
      if (pop.scrollIntoView) { pop.scrollIntoView({ block: 'nearest' }); }
    }

    btn.addEventListener('click', function () { if (pop) { close(true); } else { open(); } });
    input.addEventListener('keydown', function (e) {
      if (e.altKey && e.key === 'ArrowDown') { e.preventDefault(); open(); }
      else if (e.key === 'Escape' && pop) { close(true); }
    });
    // Normalise typed values: Persian digits, zero-padded, slashes inserted.
    input.addEventListener('blur', function () {
      var s = latin(input.value).replace(/[-.]/g, '/').trim();
      var m = s.match(/^(\d{4})\/?(\d{1,2})\/?(\d{1,2})$/);
      if (m) { s = m[1] + '/' + ('0' + m[2]).slice(-2) + '/' + ('0' + m[3]).slice(-2); }
      input.value = fa(s);
    });
  }

  function init() { document.querySelectorAll('input.jdate').forEach(enhance); }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
