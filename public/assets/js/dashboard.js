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
})();
