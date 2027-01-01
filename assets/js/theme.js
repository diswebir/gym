// Applied before first paint: saved theme ("light" | "dark"), otherwise follows the OS.
// Also marks the document as JS-capable so enhancements (toasts, dialog) can style themselves.
(function () {
  var root = document.documentElement;
  root.classList.add('js');
  try {
    var t = localStorage.getItem('gym-theme');
    if (t === 'light' || t === 'dark') { root.setAttribute('data-theme', t); }
  } catch (e) { /* storage blocked: follow system */ }
})();
