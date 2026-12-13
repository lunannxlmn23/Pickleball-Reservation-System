(() => {
    const drawer = document.querySelector('.pr-drawer-toggle');
    const shell = drawer?.closest('.pr-dashboard-shell');
    const backdrop = shell?.querySelector('[data-drawer-backdrop]');

    if (shell && drawer) {
        const setMenu = (open) => {
            shell.classList.toggle('drawer-open', open);
            drawer.setAttribute('aria-expanded', String(open));
        };

        drawer.addEventListener('click', () => {
            setMenu(drawer.getAttribute('aria-expanded') !== 'true');
        });

        backdrop?.addEventListener('click', () => setMenu(false));

        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && drawer.getAttribute('aria-expanded') === 'true') {
                setMenu(false);
                drawer.focus();
            }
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
        const feedback = panel.querySelector('[data-notification-feedback]');
        panel.setAttribute('aria-busy', 'true');
        buttons.forEach(button => { button.disabled = true; });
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

    // Shared accessible <dialog> helpers
    const dialogTriggers = new WeakMap();
    document.querySelectorAll('[data-dialog-open]').forEach((trigger) => {
        trigger.addEventListener('click', () => {
            const id = trigger.getAttribute('data-dialog-open');
            const dialog = id ? document.getElementById(id) : null;
            if (!dialog || typeof dialog.showModal !== 'function') return;
            dialogTriggers.set(dialog, trigger);
            if (!dialog.open) dialog.showModal();
        });
    });

    document.querySelectorAll('dialog.pr-dialog').forEach((dialog) => {
        dialog.querySelectorAll('[data-dialog-close]').forEach((btn) => {
            btn.addEventListener('click', () => dialog.close());
        });
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
        dialog.addEventListener('close', () => {
            const trigger = dialogTriggers.get(dialog);
            if (trigger && typeof trigger.focus === 'function') trigger.focus();
        });
    });
})();
