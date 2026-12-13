document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('loginForm');
    const container = document.getElementById('loginContainer');
    const loginButton = document.getElementById('loginButton');
    const usernameInput = document.getElementById('username');
    const passwordInput = document.getElementById('password');
    const passwordHint = document.getElementById('passwordHint');
    const toggleButton = document.getElementById('togglePassword');
    const eyeIcon = document.getElementById('eyeIcon');
    const dashboardRoutes = {
        admin: 'admin/dashboard.php',
        player: 'player/dashboard.php',
        owner: 'owner/dashboard.php'
    };
    let loginInProgress = false;

    const showAlert = (title, icon = 'info') => {
        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({ icon, title });
        } else {
            window.alert(title);
        }
    };

    const showValidationLoading = () => {
        if (!window.Swal || typeof window.Swal.fire !== 'function') return;

        window.Swal.fire({
            title: 'Validating credentials...',
            text: 'Please wait...',
            allowEscapeKey: false,
            allowOutsideClick: false,
            showConfirmButton: false,
            didOpen: () => window.Swal.showLoading()
        });
    };

    const keepLoadingVisible = async (startedAt) => {
        const remainingLoadingTime = 500 - (Date.now() - startedAt);
        if (remainingLoadingTime > 0) {
            await new Promise((resolve) => setTimeout(resolve, remainingLoadingTime));
        }
    };

    // EVENT FLOW: successful login -> "userActionComplete" -> multiple handlers.
    // The CustomEvent detail object is the event data shared with every handler.
    //#2
    function logLoginEvent(event) {
        console.info('Handler 1: Login event recorded.');
    }

    function showLoginStatus(event) {
        console.info(`Handler 2: Login completed for the ${event.detail.role} role.`);
    }

    function prepareLoginRedirect(event) {
        console.info('Handler 3: Dashboard redirect is ready.');
    }

    document.addEventListener('userActionComplete', logLoginEvent);
    document.addEventListener('userActionComplete', showLoginStatus);
    document.addEventListener('userActionComplete', prepareLoginRedirect);

    // Anonymous arrow-function handler required for the activity.
    document.addEventListener('userActionComplete', (event) => {
        console.info('Login event handlers completed.');
    });

    // Capturing runs container → button; bubbling runs button → container.
    container.addEventListener('click', (event) => {
        if (event.target === loginButton) console.info('Login click captured: container → button');
    }, true);
    container.addEventListener('click', (event) => {
        if (event.target === loginButton) console.info('Login click bubbled: button → container');
    });

    async function handleLogin() {
        if (loginInProgress) return;

        if (!usernameInput.value.trim() || !passwordInput.value) {
            showAlert('Please enter all fields', 'error');
            return;
        }

        loginInProgress = true;
        loginButton.disabled = true;

        // SweetAlert opens before the request and remains visible long enough to be seen.
        showValidationLoading();
        const loadingStartedAt = Date.now();

        try {
            // fetch is asynchronous: the browser is not blocked while it waits for the server.
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form)
            });
            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error('The server returned an unexpected response. Please try again.');
            }

            if (!response.ok || result.success !== true) {
                await keepLoadingVisible(loadingStartedAt);
                showAlert(result.message || 'Invalid username or password.', 'error');
                return;
            }

            const ownerApplication = form.elements.namedItem('owner_onboarding')?.value === '1'
                && ['player', 'owner'].includes(result.role) && result.redirect === 'owner/application.php';
            if (!ownerApplication && (!Object.hasOwn(dashboardRoutes, result.role) || dashboardRoutes[result.role] !== result.redirect)) {
                showAlert('Invalid dashboard redirect.', 'error');
                return;
            }

            await keepLoadingVisible(loadingStartedAt);
            //#1 event dispatch: triggers all handlers listening for the "userActionComplete" event.

            document.dispatchEvent(new CustomEvent('userActionComplete', {
                //#4 event data
                detail: {
                    action: 'login',
                    username: usernameInput.value.trim(),
                    role: result.role,
                    completedAt: new Date().toLocaleString()
                }
            }));

            showAlert(result.message, 'success');
            setTimeout(() => {
                window.location.href = result.redirect;
            }, 1500);
        } catch (error) {
            await keepLoadingVisible(loadingStartedAt);
            showAlert(error instanceof Error ? error.message : 'Unable to contact the server. Please try again.', 'error');
        } finally {
            loginInProgress = false;
            loginButton.disabled = false;
        }
    }

    // Mouse event: clicking the login button triggers the login form.
    loginButton.addEventListener('click', (event) => {
        event.preventDefault();
        form.requestSubmit();
    });

    // Form event: prevent browser submission, then validate and handle it here.
    form.addEventListener('submit', (event) => {
        event.preventDefault();
        handleLogin();
    });

    // Keyboard event: Enter uses the same login handler.
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter') {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    // Focus/blur event: show a small password hint while the field is active.
    // passwordInput.addEventListener('focus', () => {
    //     passwordHint.textContent = 'Enter the password for this account.';
    // });
    passwordInput.addEventListener('blur', () => {
        passwordHint.textContent = '';
    });

    toggleButton.addEventListener('click', () => {
        const hidden = passwordInput.type === 'password';
        passwordInput.type = hidden ? 'text' : 'password';
        eyeIcon.innerHTML = hidden
            ? '<path d="M3 3L21 21" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" /><path d="M10.6 5.2C11.05 5.1 11.51 5 12 5c7 0 10.5 7 10.5 7-0.6 1.2-1.6 2.7-3 4.1" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" /><path d="M6.3 6.8C3.7 8.5 1.5 12 1.5 12s3.5 7 10.5 7c1.5 0 2.8-.3 4-.8" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />'
            : '<path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" /><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />';
        toggleButton.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
        toggleButton.setAttribute('aria-pressed', String(hidden));
    });
});
