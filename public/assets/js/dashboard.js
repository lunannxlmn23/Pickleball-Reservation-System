(() => {
    const drawer = document.querySelector('.pr-drawer-toggle');
    const shell = drawer?.closest('.pr-dashboard-shell');
    const backdrop = shell?.querySelector('[data-drawer-backdrop]');
    const workspace = document.body.classList.contains('pr-workspace');

    if (shell && drawer) {
        const sidebar = document.getElementById(drawer.getAttribute('aria-controls'));
        const content = shell.querySelector('.pr-shell-body');
        const desktop = window.matchMedia('(min-width: 1024px)');
        const setMenu = (open, restoreFocus = false) => {
            shell.classList.toggle('drawer-open', open);
            drawer.setAttribute('aria-expanded', String(open));
            if (workspace) {
                if (content) content.inert = open;
                if (open) {
                    requestAnimationFrame(() => {
                        if (drawer.getAttribute('aria-expanded') !== 'true') return;
                        const activeLink = sidebar?.querySelector('[aria-current="page"]') ?? sidebar?.querySelector('a');
                        activeLink?.focus({ preventScroll: true });
                    });
                } else if (restoreFocus) {
                    drawer.focus();
                }
            }
        };

        drawer.addEventListener('click', () => {
            setMenu(drawer.getAttribute('aria-expanded') !== 'true');
        });

        backdrop?.addEventListener('click', () => setMenu(false, true));
        if (workspace) {
            desktop.addEventListener('change', ({ matches }) => {
                if (matches) setMenu(false);
                else if (sidebar?.contains(document.activeElement)) drawer.focus();
            });
        }

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && drawer.getAttribute('aria-expanded') === 'true') {
                setMenu(false);
                drawer.focus();
            }
        });
    }

    if (workspace) {
        const localTables = document.querySelectorAll('.pr-table-wrap');
        const refreshTable = (wrapper) => {
            if (wrapper.scrollWidth > wrapper.clientWidth) wrapper.tabIndex = 0;
            else wrapper.removeAttribute('tabindex');
        };
        const tableObserver = new ResizeObserver((entries) => {
            entries.forEach(({ target }) => refreshTable(target.closest('.pr-table-wrap')));
        });
        localTables.forEach((wrapper) => {
            const table = wrapper.querySelector('table');
            if (!table) return;
            tableObserver.observe(wrapper);
            tableObserver.observe(table);
        });
    }

    // Close open topbar popovers on outside click or Escape
    const popovers = Array.from(document.querySelectorAll('.pr-dashboard-tools details'));
    popovers.forEach((details) => {
        details.addEventListener('toggle', () => {
            if (details.open) {
                popovers.forEach((other) => {
                    if (other !== details) other.open = false;
                });
            }
        });
    });

    document.addEventListener('click', (event) => {
        popovers.forEach((details) => {
            if (details.open && !details.contains(event.target)) {
                details.open = false;
            }
        });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            popovers.forEach((details) => {
                if (details.open) {
                    details.open = false;
                    details.querySelector('summary')?.focus();
                }
            });
        }
    });

    document.querySelector('.pr-notification-panel')?.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!form.matches('.pr-notif-form')) return;
        event.preventDefault();
        const panel = event.currentTarget;
        if (panel.getAttribute('aria-busy') === 'true') return;
        const buttons = panel.querySelectorAll('.pr-notif-form button');
        const submitBtn = form.querySelector('button[type="submit"], button:not([type])');
        const feedback = panel.querySelector('[data-notification-feedback]');
        panel.setAttribute('aria-busy', 'true');
        buttons.forEach(button => { button.disabled = true; });
        submitBtn?.classList.add('is-loading');
        feedback.hidden = true;
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form),
            });
            const result = await response.json();
            if (!response.ok || !result.success) {
                feedback.textContent = result.message || 'Notifications could not be updated.';
            } else {
                window.location.reload();
                return;
            }
        } catch {
            feedback.textContent = 'Notifications could not be updated. Reload the page and try again.';
        }
        panel.removeAttribute('aria-busy');
        buttons.forEach(button => { button.disabled = false; });
        submitBtn?.classList.remove('is-loading');
        feedback.hidden = false;
    });

    // Shared per-input password visibility toggles
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        button.addEventListener('click', () => {
            const targetId = button.getAttribute('data-toggle-password');
            const input = targetId ? document.getElementById(targetId) : button.closest('.pr-password-wrap')?.querySelector('input');
            if (!input) return;
            const reveal = input.type === 'password';
            input.type = reveal ? 'text' : 'password';
            button.setAttribute('aria-pressed', String(reveal));
            button.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
            button.classList.toggle('is-revealed', reveal);
        });
    });

    // Shared accessible <dialog> helpers with smooth closing transition
    const dialogTriggers = new WeakMap();
    const prefersReducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const closeDialogSmoothly = (dialog) => {
        if (!dialog || !dialog.open || dialog.classList.contains('is-closing')) return;
        if (prefersReducedMotion()) {
            dialog.close();
            return;
        }
        dialog.classList.add('is-closing');
        const finish = () => {
            window.clearTimeout(fallback);
            dialog.removeEventListener('animationend', onAnimationEnd);
            dialog.classList.remove('is-closing');
            if (dialog.open) dialog.close();
        };
        const onAnimationEnd = (event) => {
            if (event.target === dialog && event.animationName === 'prDialogOut') finish();
        };
        const fallback = window.setTimeout(finish, 200);
        dialog.addEventListener('animationend', onAnimationEnd);
    };

    document.querySelectorAll('[data-dialog-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const id = trigger.getAttribute('data-dialog-open');
            const dialog = id ? document.getElementById(id) : null;
            if (!dialog || dialog.open || typeof dialog.showModal !== 'function') return;
            const previousDialog = trigger.matches('[data-dialog-close]') ? trigger.closest('dialog[open]') : null;
            const returnFocus = previousDialog ? dialogTriggers.get(previousDialog) : trigger;
            if (previousDialog) {
                dialogTriggers.delete(previousDialog);
                previousDialog.close();
            }
            if (returnFocus) dialogTriggers.set(dialog, returnFocus);
            dialog.showModal();
        });
    });

    document.querySelectorAll('dialog.pr-dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-dialog-close]').forEach((btn) => {
            btn.addEventListener('click', () => closeDialogSmoothly(dialog));
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) closeDialogSmoothly(dialog);
        });
        dialog.addEventListener('cancel', (event) => {
            if (prefersReducedMotion()) return;
            event.preventDefault();
            closeDialogSmoothly(dialog);
        });
        dialog.addEventListener('close', () => {
            dialog.classList.remove('is-closing');
            const trigger = dialogTriggers.get(dialog);
            if (trigger && typeof trigger.focus === 'function') trigger.focus();
        });
    });
})();
