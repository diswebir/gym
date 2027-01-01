/*
 * Service worker (v4, ADR-019): offline SHELL only, never private data.
 * - Static assets (CSS, JS, fonts, icons) are cached and served stale-while-revalidate.
 * - Pages (navigations) always go to the network and are NEVER cached; if the network is down
 *   the cached offline page is shown instead. API/JSON/POST requests are not touched at all.
 * Scope: the folder this file is in (the app root), so subfolder installs work.
 */
'use strict';
var VERSION = 'gym-shell-4.0.0';
var SHELL = [
  'offline.html',
  'assets/css/app.css',
  'assets/js/app.js',
  'assets/js/theme.js',
  'assets/js/datepicker.js',
  'assets/fonts/Vazirmatn-Regular.woff2',
  'assets/fonts/Vazirmatn-Medium.woff2',
  'assets/fonts/Vazirmatn-Bold.woff2',
  'assets/img/favicon.svg',
  'assets/img/icon-192.png',
  'assets/img/icon-512.png'
];

self.addEventListener('install', function (event) {
  event.waitUntil(
    caches.open(VERSION).then(function (cache) {
      return cache.addAll(SHELL.map(function (p) { return new Request(p, { cache: 'reload' }); }));
    }).then(function () { return self.skipWaiting(); })
  );
});

self.addEventListener('activate', function (event) {
  event.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return k.indexOf('gym-shell-') === 0 && k !== VERSION; })
        .map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); })
  );
});

function isAsset(url) {
  return url.origin === self.location.origin && url.pathname.indexOf('/assets/') !== -1
    && /\.(css|js|woff2|png|svg)$/.test(url.pathname);
}

self.addEventListener('fetch', function (event) {
  var req = event.request;
  if (req.method !== 'GET') { return; }
  var url = new URL(req.url);
  if (url.origin !== self.location.origin) { return; }

  if (req.mode === 'navigate') {
    // Network only; private pages are never stored. Offline -> the static offline page.
    event.respondWith(fetch(req).catch(function () {
      return caches.match('offline.html');
    }));
    return;
  }

  if (isAsset(url)) {
    event.respondWith(caches.open(VERSION).then(function (cache) {
      return cache.match(req, { ignoreSearch: true }).then(function (hit) {
        var net = fetch(req).then(function (res) {
          if (res && res.ok && res.type === 'basic') { cache.put(req.url.split('?')[0], res.clone()); }
          return res;
        }).catch(function () { return hit; });
        return hit || net;
      });
    }));
  }
  // Everything else (index.php?r=..., photos, JSON, downloads) goes straight to the network.
});
