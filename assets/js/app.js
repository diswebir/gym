/* سامانه مدیریت باشگاه — اسکریپت‌های رابط کاربری */
(function () {
    'use strict';

    var html = document.documentElement;

    /* ---------------------------------------------------------------- منوی موبایل */
    function openSidebar() {
        var s = document.getElementById('sidebar');
        var b = document.querySelector('.sidebar-backdrop');
        if (s) s.classList.add('open');
        if (b) b.classList.add('open');
    }

    function closeSidebar() {
        var s = document.getElementById('sidebar');
        var b = document.querySelector('.sidebar-backdrop');
        if (s) s.classList.remove('open');
        if (b) b.classList.remove('open');
    }

    document.querySelectorAll('[data-sidebar-open]').forEach(function (el) {
        el.addEventListener('click', openSidebar);
    });
    document.querySelectorAll('[data-sidebar-close]').forEach(function (el) {
        el.addEventListener('click', closeSidebar);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeSidebar();
    });

    /* ---------------------------------------------------------------- پیام‌ها */
    document.querySelectorAll('.flash').forEach(function (flash) {
        var close = flash.querySelector('.flash-close');
        if (close) {
            close.addEventListener('click', function () {
                flash.style.opacity = '0';
                flash.style.transform = 'translateY(-4px)';
                setTimeout(function () { flash.remove(); }, 180);
            });
        }
        if (flash.classList.contains('flash-success')) {
            setTimeout(function () {
                flash.style.transition = 'opacity .4s ease';
                flash.style.opacity = '0';
                setTimeout(function () { flash.remove(); }, 400);
            }, 6000);
        }
    });

    /* ---------------------------------------------------------------- تأیید عملیات */
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            if (!window.confirm(el.getAttribute('data-confirm'))) {
                e.preventDefault();
                e.stopPropagation();
            }
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (e) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                e.preventDefault();
            }
        });
    });

    /* ---------------------------------------------------------------- نمایش رمز عبور */
    document.querySelectorAll('[data-toggle-password-btn]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = btn.parentElement.querySelector('input');
            if (!input) return;
            var isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.style.color = isPassword ? 'var(--emerald)' : '';
        });
    });

    /* ---------------------------------------------------------------- پیش‌نمایش تصویر */
    document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
        input.addEventListener('change', function () {
            var target = document.querySelector(input.getAttribute('data-preview'));
            if (!target || !input.files || !input.files[0]) return;
            var file = input.files[0];
            if (!/^image\//.test(file.type)) return;
            var reader = new FileReader();
            reader.onload = function (ev) {
                target.innerHTML = '<img src="' + ev.target.result + '" alt="">';
                target.style.background = '#fff';
            };
            reader.readAsDataURL(file);
        });
    });

    /* ---------------------------------------------------------------- فیلتر خودکار */
    document.querySelectorAll('[data-auto-submit]').forEach(function (el) {
        el.addEventListener('change', function () {
            var form = el.closest('form');
            if (form) form.submit();
        });
    });

    /* ---------------------------------------------------------------- تاریخ شمسی */
    document.querySelectorAll('input[data-jalali]').forEach(function (input) {
        input.addEventListener('input', function () {
            var v = input.value
                .replace(/[۰-۹]/g, function (d) { return String(d.charCodeAt(0) - 1728); })
                .replace(/[٠-٩]/g, function (d) { return String(d.charCodeAt(0) - 1632); })
                .replace(/[^0-9\/]/g, '');
            if (v.length === 4 && input.value.length === 4 && input.value.indexOf('/') === -1) {
                v = v + '/';
            } else if (v.length === 7 && v.indexOf('/') > -1 && v.split('/')[1].length === 2) {
                v = v + '/';
            }
            input.value = v;
        });
    });

    document.querySelectorAll('[data-today]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.querySelector(btn.getAttribute('data-today'));
            if (input) {
                input.value = btn.getAttribute('data-today-value') || '';
                input.focus();
            }
        });
    });

    /* ---------------------------------------------------------------- حضور و غیاب گروهی */
    document.querySelectorAll('[data-mark-all]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var status = btn.getAttribute('data-mark-all');
            document.querySelectorAll('.att-options input[value="' + status + '"]').forEach(function (input) {
                input.checked = true;
            });
        });
    });

    /* ---------------------------------------------------------------- انتخاب همه */
    document.querySelectorAll('[data-check-all]').forEach(function (master) {
        var targetSelector = master.getAttribute('data-check-all');
        master.addEventListener('change', function () {
            document.querySelectorAll(targetSelector).forEach(function (box) {
                box.checked = master.checked;
            });
        });
    });

    /* ---------------------------------------------------------------- چاپ */
    document.querySelectorAll('[data-print]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            window.print();
        });
    });

    /* ---------------------------------------------------------------- تب‌ها */
    document.querySelectorAll('[data-tab-target]').forEach(function (tab) {
        tab.addEventListener('click', function (e) {
            e.preventDefault();
            var targetId = tab.getAttribute('data-tab-target');
            document.querySelectorAll('[data-tab-pane]').forEach(function (pane) {
                pane.hidden = pane.getAttribute('data-tab-pane') !== targetId;
            });
            document.querySelectorAll('[data-tab-target]').forEach(function (t) {
                t.classList.remove('active');
            });
            tab.classList.add('active');
        });
    });

    /* ---------------------------------------------------------------- دکمه کلید ترکیبی */
    document.addEventListener('keydown', function (e) {
        if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
            var search = document.querySelector('.topbar-search input');
            if (search) {
                e.preventDefault();
                search.focus();
            }
        }
    });
})();
