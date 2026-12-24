import 'bootstrap';
import Alpine from 'alpinejs';

window.Alpine = Alpine;
Alpine.start();

document.addEventListener('change', (event) => {
    const form = event.target.closest('form[data-auto-submit]');

    if (form) {
        form.requestSubmit();
    }
});

document.addEventListener('click', (event) => {
    const moduleAction = event.target.closest('[data-permission-module-action]');

    if (moduleAction) {
        const moduleId = moduleAction.dataset.permissionModule;
        const shouldSelect = moduleAction.dataset.permissionModuleAction === 'select';

        document.querySelectorAll(`[data-permission-checkbox][data-permission-module-id="${CSS.escape(moduleId)}"]`)
            .forEach((checkbox) => {
                if (!checkbox.disabled) {
                    checkbox.checked = shouldSelect;
                }
            });
        updatePermissionCounts();
        return;
    }

    const button = event.target.closest('[data-password-toggle]');

    if (!button) {
        return;
    }

    const input = document.getElementById(button.dataset.passwordToggle);

    if (!(input instanceof HTMLInputElement)) {
        console.error('Password toggle input was not found.');
        return;
    }

    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    button.textContent = isPassword ? 'Hide' : 'Show';
    button.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
    button.setAttribute('aria-pressed', isPassword.toString());
});

document.addEventListener('change', (event) => {
    if (event.target.matches('[data-permission-checkbox]')) {
        updatePermissionCounts();
    }
});

document.addEventListener('input', (event) => {
    if (!event.target.matches('[data-permission-search]')) {
        return;
    }

    const term = event.target.value.trim().toLowerCase();

    document.querySelectorAll('[data-permission-module-row]').forEach((module) => {
        let visiblePermissions = 0;

        module.querySelectorAll('[data-permission-row]').forEach((row) => {
            const matches = term === ''
                || row.dataset.permissionCode.includes(term)
                || module.dataset.moduleName.includes(term);
            row.hidden = !matches;
            visiblePermissions += Number(matches);
        });

        module.hidden = visiblePermissions === 0;
    });
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (form instanceof HTMLFormElement && form.dataset.confirm) {
        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }
    }

    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-loading-form')) {
        return;
    }

    const button = event.submitter;

    if (!(button instanceof HTMLButtonElement) || !button.hasAttribute('data-loading-button')) {
        return;
    }

    button.disabled = true;

    if (!button.querySelector('[data-loading-spinner]')) {
        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm me-2';
        spinner.setAttribute('role', 'status');
        spinner.setAttribute('aria-hidden', 'true');
        spinner.setAttribute('data-loading-spinner', '');
        button.prepend(spinner);
    }

    const label = button.querySelector('[data-button-label]');
    if (label) {
        label.textContent = button.dataset.loadingText || 'Working…';
    }
});

function updatePermissionCounts() {
    const checkboxes = [...document.querySelectorAll('[data-permission-checkbox]')];
    const selected = checkboxes.filter((checkbox) => checkbox.checked);
    const total = document.querySelector('[data-permission-selected-count]');

    if (total) {
        total.textContent = selected.length.toString();
    }

    document.querySelectorAll('[data-permission-module-count]').forEach((counter) => {
        const moduleId = counter.dataset.permissionModuleCount;
        counter.textContent = checkboxes
            .filter((checkbox) => checkbox.dataset.permissionModuleId === moduleId && checkbox.checked)
            .length
            .toString();
    });
}
