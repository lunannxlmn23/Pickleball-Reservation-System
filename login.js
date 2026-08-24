document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('loginForm');
    const container = document.getElementById('loginContainer');
    const loginButton = document.getElementById('loginButton');
    const usernameInput = document.getElementById('username');
    const passwordInput = document.getElementById('password');
    const passwordHint = document.getElementById('passwordHint');
    const toggleButton = document.getElementById('togglePassword');
    const eyeIcon = document.getElementById('eyeIcon');

    const showAlert = (title, icon = 'info') => {
        Swal.fire({
            icon,
            title
        });
    };

    const showValidationLoading = () => {
        Swal.fire({
            title: 'Validating credentials...',
            text: 'Please wait...',
            allowEscapeKey: false,
            allowOutsideClick: false,
            showConfirmButton: false,
            didOpen: () => Swal.showLoading()
        });
    };

    const keepLoadingVisible = async (startedAt) => {
        const remainingLoadingTime = 500 - (Date.now() - startedAt);
        if (remainingLoadingTime > 0) {
            await new Promise((resolve) => setTimeout(resolve, remainingLoadingTime));
        }
    };

    // Capturing runs container → button; bubbling runs button → container.
    container.addEventListener('click', (event) => {
        if (event.target === loginButton) console.info('Login click captured: container → button');
    }, true);
    container.addEventListener('click', (event) => {
        if (event.target === loginButton) console.info('Login click bubbled: button → container');
    });

    async function handleLogin() {
        if (!usernameInput.value.trim() || !passwordInput.value) {
            showAlert('Please enter all fields', 'error');
            return;
        }

        // SweetAlert opens before the request and remains visible long enough to be seen.
        showValidationLoading();
        const loadingStartedAt = Date.now();

        try {
            // fetch is asynchronous: the browser is not blocked while it waits for the server.
            const response = await fetch('login_process.php', {
                method: 'POST',
                body: new FormData(form)
            });
            const result = await response.json();
            await keepLoadingVisible(loadingStartedAt);

            if (!result.success) {
                showAlert(result.message, 'error');
                return;
            }

            showAlert(result.message, 'success');
            setTimeout(() => {
                window.location.href = result.role === 'admin' ? 'admin/dashboard.php' : 'player/dashboard.php';
            }, 1500);
        } catch (error) {
            console.error('Login error:', error);
            await keepLoadingVisible(loadingStartedAt);
            showAlert('Unable to contact the server. Please try again.', 'error');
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
            ? '<path d="M3 3L21 21" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" /><path d="M10.6 5.2C11.05 5.1 11.51 5 12 5c7 0 10.5 7 10.5 7-0.6 1.2-1.6 2.7-3 4.1" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" /><path d="M6.3 6.8C3.7 8.5 1.5 12 1.5 12s3.5 7 10.5 7c1.5 0 2.8-.3 4-.8" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />'
            : '<path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" /><circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.6" />';
        toggleButton.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
        toggleButton.setAttribute('aria-pressed', String(hidden));
    });
});
