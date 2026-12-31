// Applied before first paint: saved theme ("light" | "dark"), otherwise follows the OS.
(function () {
  try {
    var t = localStorage.getItem('gym-theme');
    if (t === 'light' || t === 'dark') { document.documentElement.setAttribute('data-theme', t); }
  } catch (e) { /* storage blocked: follow system */ }
})();
