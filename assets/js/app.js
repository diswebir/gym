/* باشگاه · بهبودهای سبک رابط کاربری (بدون وابستگی خارجی) */
(function () {
    'use strict';

    var toggle = document.getElementById('menuToggle');
    var sidebar = document.getElementById('sidebar');
    var overlay = document.getElementById('sidebarOverlay');

    function closeMenu() {
        if (sidebar) sidebar.classList.remove('open');
        if (overlay) overlay.classList.remove('show');
    }
    if (toggle) {
        toggle.addEventListener('click', function () {
            if (sidebar) sidebar.classList.toggle('open');
            if (overlay) overlay.classList.toggle('show');
        });
    }
    if (overlay) overlay.addEventListener('click', closeMenu);

    document.addEventListener('click', function (e) {
        var close = e.target.closest('.alert-close');
        if (close) {
            var box = close.closest('.alert');
            if (box) box.remove();
        }
        if (e.target.closest('[data-print]')) {
            window.print();
        }
        var del = e.target.closest('[data-confirm]');
        if (del && !window.confirm(del.getAttribute('data-confirm'))) {
            e.preventDefault();
        }
    });

    // فیلتر سریع ردیف‌های جدول
    var searchInputs = document.querySelectorAll('[data-table-search]');
    searchInputs.forEach(function (input) {
        var target = document.querySelector(input.getAttribute('data-table-search'));
        if (!target) return;
        input.addEventListener('input', function () {
            var q = input.value.trim().toLowerCase();
            target.querySelectorAll('tbody tr').forEach(function (row) {
                row.style.display = row.textContent.toLowerCase().indexOf(q) !== -1 ? '' : 'none';
            });
        });
    });

    // انتخاب/لغو انتخاب همه چک‌باکس‌های داخل یک جدول
    var checkAll = document.querySelectorAll('[data-check-all]');
    checkAll.forEach(function (master) {
        master.addEventListener('change', function () {
            var scope = document.querySelector(master.getAttribute('data-check-all'));
            if (!scope) return;
            scope.querySelectorAll('input[type=checkbox]').forEach(function (cb) {
                cb.checked = master.checked;
            });
        });
    });
})();
