document.addEventListener('DOMContentLoaded', () => {
    const body = document.body;
    const openSidebar = () => body.classList.add('sidebar-open');
    const closeSidebar = () => body.classList.remove('sidebar-open');
    document.querySelectorAll('[data-sidebar-open]').forEach(button => button.addEventListener('click', openSidebar));
    document.querySelectorAll('[data-sidebar-close]').forEach(button => button.addEventListener('click', closeSidebar));

    document.querySelectorAll('[data-dismiss]').forEach(button => {
        button.addEventListener('click', () => button.closest('.flash')?.remove());
    });
    window.setTimeout(() => {
        document.querySelectorAll('.flash-success').forEach(flash => flash.remove());
    }, 7000);

    document.querySelectorAll('form[data-confirm]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm(form.dataset.confirm)) event.preventDefault();
        });
    });

    document.querySelectorAll('[data-toggle-target]').forEach(button => {
        button.addEventListener('click', () => {
            const target = document.getElementById(button.dataset.toggleTarget);
            if (!target) return;
            target.hidden = !target.hidden;
            if (!target.hidden) target.querySelector('input, select, textarea')?.focus();
        });
    });

    document.querySelectorAll('[data-demo-fill]').forEach(button => {
        button.addEventListener('click', () => {
            const form = button.closest('.auth-form-wrap')?.querySelector('form');
            if (!form) return;
            form.querySelector('[name="username"]').value = 'admin';
            form.querySelector('[name="password"]').value = 'admin1234';
            form.querySelector('[name="password"]').focus();
        });
    });

    const driver = document.querySelector('[data-db-driver]');
    const toggleDriverFields = () => {
        if (!driver) return;
        const sqlite = driver.value === 'sqlite';
        document.querySelectorAll('[data-mysql-fields]').forEach(fields => {
            fields.hidden = sqlite;
            fields.querySelectorAll('input, select, textarea').forEach(field => field.disabled = sqlite);
        });
        document.querySelectorAll('[data-sqlite-fields]').forEach(fields => {
            fields.hidden = !sqlite;
            fields.querySelectorAll('input, select, textarea').forEach(field => field.disabled = !sqlite);
        });
    };
    driver?.addEventListener('change', toggleDriverFields);
    toggleDriverFields();

    document.querySelectorAll('.row-settings').forEach(details => {
        details.addEventListener('toggle', () => {
            if (!details.open) return;
            document.querySelectorAll('.row-settings[open]').forEach(other => {
                if (other !== details) other.open = false;
            });
        });
    });
});
