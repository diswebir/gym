// Check-in kiosk (v4). Progressive: without JS the page works with plain forms.
// QR: native BarcodeDetector when available, otherwise the bundled jsQR (Apache-2.0), loaded on demand.
(function () {
  'use strict';
  var root = document.querySelector('[data-kiosk]');
  if (!root) { return; }
  var FA = '۰۱۲۳۴۵۶۷۸۹';
  function toFa(s) { return String(s).replace(/\d/g, function (d) { return FA[d]; }); }
  function toLatin(s) { return String(s).replace(/[۰-۹]/g, function (d) { return FA.indexOf(d); }).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); }

  var lookupUrl = root.getAttribute('data-lookup');
  var csrf = root.getAttribute('data-csrf');
  var jsqrUrl = root.getAttribute('data-jsqr');
  var result = root.querySelector('[data-result]');
  var done = document.querySelector('[data-done]');
  var video = root.querySelector('[data-video]');
  var camMsg = root.querySelector('[data-cam-msg]');
  var camBtn = root.querySelector('[data-cam-start]');
  var viewfinder = root.querySelector('[data-viewfinder]');
  var input = root.querySelector('#kq');
  var idleHtml = '<div class="kiosk-idle"><span class="kiosk-idle-icon">' + (result.querySelector('.kiosk-idle-icon') ? result.querySelector('.kiosk-idle-icon').innerHTML : '') + '</span><h2>آماده ثبت ورود</h2><p>کارت را اسکن کنید یا کد ملی / موبایل را وارد کنید.</p></div>';
  var lastMethod = 'typed';
  var busy = false;
  var resetTimer = null;

  // ---------------- sound ----------------
  var soundOn = true;
  try { soundOn = localStorage.getItem('gym-kiosk-sound') !== '0'; } catch (e) {}
  var ac = null;
  function tone(freq, start, dur, type, gain) {
    if (!soundOn) { return; }
    try {
      ac = ac || new (window.AudioContext || window.webkitAudioContext)();
      var o = ac.createOscillator(), g = ac.createGain();
      o.type = type || 'sine'; o.frequency.value = freq;
      g.gain.setValueAtTime(0.0001, ac.currentTime + start);
      g.gain.exponentialRampToValueAtTime(gain || 0.25, ac.currentTime + start + 0.015);
      g.gain.exponentialRampToValueAtTime(0.0001, ac.currentTime + start + dur);
      o.connect(g); g.connect(ac.destination);
      o.start(ac.currentTime + start); o.stop(ac.currentTime + start + dur + 0.02);
    } catch (e) {}
  }
  var sfx = {
    scan: function () { tone(1320, 0, 0.08, 'square', 0.12); },
    ok: function () { tone(660, 0, 0.12); tone(990, 0.12, 0.22); },
    warn: function () { tone(520, 0, 0.16, 'triangle'); tone(520, 0.2, 0.16, 'triangle'); },
    err: function () { tone(180, 0, 0.35, 'sawtooth', 0.18); }
  };
  document.querySelectorAll('[data-sound-toggle]').forEach(function (b) {
    b.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
    b.classList.toggle('is-off', !soundOn);
    b.addEventListener('click', function () {
      soundOn = !soundOn;
      try { localStorage.setItem('gym-kiosk-sound', soundOn ? '1' : '0'); } catch (e) {}
      b.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
      b.classList.toggle('is-off', !soundOn);
      if (soundOn) { sfx.scan(); }
    });
  });

  // ---------------- clock, fullscreen, wake lock ----------------
  var clock = document.querySelector('[data-clock]');
  // Club time (settings timezone), not the device's: a tablet left on UTC still shows Tehran time.
  var tz = root.getAttribute('data-tz') || '';
  function hm() {
    var d = new Date();
    if (tz && window.Intl) {
      try { return new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: tz }).format(d); } catch (e) {}
    }
    return (d.getHours() < 10 ? '0' : '') + d.getHours() + ':' + (d.getMinutes() < 10 ? '0' : '') + d.getMinutes();
  }
  function tick() {
    if (!clock) { return; }
    clock.textContent = toFa(hm());
  }
  tick(); setInterval(tick, 15000);
  document.querySelectorAll('[data-fullscreen]').forEach(function (b) {
    b.addEventListener('click', function () {
      if (document.fullscreenElement) { document.exitFullscreen(); }
      else if (document.documentElement.requestFullscreen) { document.documentElement.requestFullscreen().catch(function () {}); }
    });
  });
  var wake = null;
  function keepAwake() {
    if (!('wakeLock' in navigator) || document.hidden) { return; }
    navigator.wakeLock.request('screen').then(function (w) { wake = w; }).catch(function () {});
  }
  document.addEventListener('visibilitychange', function () { if (!document.hidden && !wake) { keepAwake(); } });
  keepAwake();

  // ---------------- modes ----------------
  var tabs = root.querySelectorAll('[data-mode]');
  function setMode(m) {
    tabs.forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-mode') === m ? 'true' : 'false'); });
    root.querySelectorAll('[data-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-panel') !== m; });
    try { localStorage.setItem('gym-kiosk-mode', m); } catch (e) {}
    if (m === 'typed') { stopCamera(); if (input) { input.focus(); } }
  }
  tabs.forEach(function (t) { t.addEventListener('click', function () { setMode(t.getAttribute('data-mode')); }); });
  var initial = 'camera';
  try { initial = localStorage.getItem('gym-kiosk-mode') || (input && input.value ? 'typed' : 'camera'); } catch (e) {}
  if (input && input.value) { initial = 'typed'; }
  setMode(initial);

  // ---------------- keypad ----------------
  root.querySelectorAll('[data-keypad] [data-key]').forEach(function (k) {
    k.addEventListener('click', function () {
      var v = toLatin(input.value).replace(/\D/g, '');
      var key = k.getAttribute('data-key');
      if (key === 'clear') { v = ''; } else if (key === 'back') { v = v.slice(0, -1); } else if (v.length < 11) { v += key; }
      input.value = toFa(v);
      input.focus();
    });
  });

  // ---------------- server calls ----------------
  function post(url, data) {
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) { Object.keys(data).forEach(function (k) { fd.append(k, data[k]); }); }
    if (!fd.has('_csrf')) { fd.append('_csrf', csrf); }
    return fetch(url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        var ct = r.headers.get('Content-Type') || '';
        if (ct.indexOf('application/json') === -1) { throw new Error('session'); }
        return r.json().then(function (j) { j._status = r.status; return j; });
      });
  }
  function showMiss(text) {
    result.innerHTML = '<div class="kiosk-idle kiosk-miss"><span class="kiosk-idle-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 3l9.5 17h-19z"/><path d="M12 10v4M12 17.5v.01"/></svg></span><h2></h2><p>دوباره اسکن کنید یا کد را بررسی کنید.</p></div>';
    result.querySelector('h2').textContent = text;
    sfx.err();
    scheduleReset(6000);
  }
  function scheduleReset(ms) {
    clearTimeout(resetTimer);
    resetTimer = setTimeout(function () { result.innerHTML = idleHtml; resume(); if (input && !root.querySelector('[data-panel=typed]').hidden) { input.value = ''; input.focus(); } }, ms);
  }
  function lookup(params, method) {
    if (busy) { return; }
    busy = true;
    clearTimeout(resetTimer);
    lastMethod = method;
    result.classList.add('is-loading');
    post(lookupUrl, params).then(function (j) {
      if (!j.ok) { showMiss(j.error || 'پیدا نشد'); return; }
      result.innerHTML = j.html;
      bindCard(method);
      var tone = j.card ? j.card.tone : 'ok';
      (tone === 'danger' ? sfx.warn : sfx.scan)();
      scheduleReset(45000);
    }).catch(function (e) {
      showMiss(e && e.message === 'session' ? 'نشست کارکنان تمام شده است؛ صفحه را دوباره باز کنید و وارد شوید.' : 'ارتباط با سرور برقرار نشد.');
    }).finally(function () { busy = false; result.classList.remove('is-loading'); });
  }

  // typed search
  var typed = root.querySelector('[data-typed-form]');
  if (typed) {
    typed.addEventListener('submit', function (e) {
      e.preventDefault();
      var q = toLatin(input.value).replace(/\D/g, '');
      if (!q) { input.focus(); return; }
      lookup({ q: q }, 'typed');
    });
  }

  // choices (siblings sharing a mobile) and server-rendered card
  result.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('[data-pick]');
    if (a) { e.preventDefault(); lookup({ id: a.getAttribute('data-pick') }, lastMethod); }
  });
  bindCard('typed');

  function bindCard(method) {
    var form = result.querySelector('[data-checkin-form]');
    if (!form) { return; }
    var m = form.querySelector('[data-method]');
    if (m) { m.value = method; }
    var forceBtn = form.querySelector('[data-force-btn]');
    var force = form.querySelector('[data-force]');
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (busy) { return; }
      if (e.submitter && e.submitter === forceBtn) { force.value = '1'; }
      busy = true;
      var btns = form.querySelectorAll('button');
      btns.forEach(function (b) { b.disabled = true; });
      post(form.action, new FormData(form)).then(function (j) {
        if (j.ok) { success(j); return; }
        if (j.status === 'duplicate' && forceBtn) { forceBtn.hidden = false; sfx.warn(); }
        else { sfx.err(); }
        var note = form.querySelector('.kcard-note') || document.createElement('p');
        note.className = 'kcard-note'; note.setAttribute('role', 'alert'); note.textContent = j.message || 'ثبت نشد.';
        form.querySelector('.kcard-actions').prepend(note);
      }).catch(function () { showMiss('نشست کارکنان تمام شده است؛ صفحه را دوباره باز کنید.'); })
        .finally(function () { busy = false; btns.forEach(function (b) { b.disabled = false; }); });
    });
  }

  function success(j) {
    sfx.ok();
    done.querySelector('[data-done-name]').textContent = j.name || '';
    done.querySelector('[data-done-msg]').textContent = j.message || '';
    done.className = 'kiosk-done kiosk-done-' + (j.tone === 'danger' ? 'warn' : 'ok');
    done.hidden = false;
    var cnt = document.querySelector('[data-today-count]');
    if (cnt) { cnt.textContent = toFa((parseInt(toLatin(cnt.textContent), 10) || 0) + 1); }
    var list = document.querySelector('[data-today-list]');
    if (list && j.name) {
      var li = document.createElement('li');
      var n = document.createElement('span'); n.textContent = j.name;
      var t = document.createElement('span'); t.className = 'num';
      t.textContent = toFa(hm());
      li.appendChild(n); li.appendChild(t); list.prepend(li);
      while (list.children.length > 5) { list.removeChild(list.lastChild); }
    }
    clearTimeout(resetTimer);
    setTimeout(function () { done.hidden = true; result.innerHTML = idleHtml; if (input) { input.value = ''; } resume(); }, 3200);
  }
  if (done) { done.addEventListener('click', function () { done.hidden = true; }); }

  // ---------------- QR decoding ----------------
  var detector = null;
  if ('BarcodeDetector' in window) {
    try { detector = new window.BarcodeDetector({ formats: ['qr_code'] }); } catch (e) { detector = null; }
  }
  var jsqrLoading = null;
  function loadJsQR() {
    if (window.jsQR) { return Promise.resolve(window.jsQR); }
    if (!jsqrLoading) {
      jsqrLoading = new Promise(function (res, rej) {
        var s = document.createElement('script');
        s.src = jsqrUrl; s.onload = function () { res(window.jsQR); }; s.onerror = rej;
        document.head.appendChild(s);
      });
    }
    return jsqrLoading;
  }
  var canvas = document.createElement('canvas');
  var ctx = canvas.getContext('2d', { willReadFrequently: true });
  function decodeSource(src, w, h) {
    var scale = Math.min(1, 720 / Math.max(w, h));
    canvas.width = Math.round(w * scale); canvas.height = Math.round(h * scale);
    ctx.drawImage(src, 0, 0, canvas.width, canvas.height);
    var native = detector ? detector.detect(canvas).then(function (r) { return r && r[0] ? r[0].rawValue : null; }).catch(function () { return null; }) : Promise.resolve(null);
    return native.then(function (v) {
      if (v) { return v; }
      return loadJsQR().then(function (jsQR) {
        var img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var code = jsQR(img.data, img.width, img.height, { inversionAttempts: 'attemptBoth' });
        return code ? code.data : null;
      });
    });
  }
  function onCode(text) {
    if (!text) { return false; }
    viewfinder.classList.add('is-hit');
    setTimeout(function () { viewfinder.classList.remove('is-hit'); }, 600);
    sfx.scan();
    lookup({ qr: text }, 'qr');
    return true;
  }

  var stream = null, scanning = false, paused = false, lastScan = 0;
  function startCamera() {
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      camMsg.textContent = 'این مرورگر به دوربین دسترسی نمی‌دهد (HTTPS لازم است). از «عکس از QR» یا کد ملی استفاده کنید.';
      return;
    }
    camMsg.textContent = 'در حال روشن کردن دوربین…';
    loadJsQR().catch(function () {});
    navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } }, audio: false })
      .then(function (s) {
        stream = s; video.srcObject = s;
        return video.play();
      }).then(function () {
        viewfinder.classList.add('is-live');
        camMsg.textContent = 'QR کارت را در کادر بگیرید';
        camBtn.hidden = true;
        scanning = true; paused = false;
        requestAnimationFrame(loop);
      }).catch(function () {
        camMsg.textContent = 'اجازه دسترسی به دوربین داده نشد. از تنظیمات مرورگر اجازه دهید یا کد را تایپ کنید.';
      });
  }
  function stopCamera() {
    scanning = false;
    if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
    if (viewfinder) { viewfinder.classList.remove('is-live'); }
    if (camBtn) { camBtn.hidden = false; }
    if (camMsg) { camMsg.textContent = 'دوربین خاموش است'; }
  }
  var decoding = false;
  function loop(ts) {
    if (!scanning) { return; }
    if (!paused && !busy && !decoding && ts - lastScan > 140 && video.readyState >= 2 && video.videoWidth) {
      lastScan = ts; decoding = true;
      decodeSource(video, video.videoWidth, video.videoHeight).then(function (t) {
        if (t && onCode(t)) { paused = true; }
      }).catch(function () {}).finally(function () { decoding = false; });
    }
    requestAnimationFrame(loop);
  }
  function resume() { paused = false; }
  if (camBtn) { camBtn.addEventListener('click', startCamera); }
  root.addEventListener('kiosk:resume', resume);

  // Photo of a QR (devices without live camera access, or for testing)
  var file = root.querySelector('[data-qr-file]');
  if (file) {
    file.addEventListener('change', function () {
      var f = file.files && file.files[0];
      if (!f) { return; }
      var img = new Image();
      var url = URL.createObjectURL(f);
      img.onload = function () {
        decodeSource(img, img.naturalWidth, img.naturalHeight).then(function (t) {
          URL.revokeObjectURL(url);
          if (!onCode(t)) { showMiss('در این عکس QR خوانا پیدا نشد.'); }
        });
      };
      img.onerror = function () { showMiss('فایل تصویر قابل خواندن نیست.'); };
      img.src = url;
      file.value = '';
    });
  }
  window.addEventListener('pagehide', stopCamera);
})();
