document.addEventListener('DOMContentLoaded', () => {
    const eyeOpen = `
        <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
        <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />`;
    const eyeClosed = `
        <path d="M3 3L21 21" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
        <path d="M10.6 5.2C11.05 5.1 11.51 5 12 5c7 0 10.5 7 10.5 7-0.6 1.2-1.6 2.7-3 4.1" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
        <path d="M6.3 6.8C3.7 8.5 1.5 12 1.5 12s3.5 7 10.5 7c1.5 0 2.8-.3 4-.8" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />`;

    [['togglePassword', 'password', 'eyeIcon'], ['toggleConfirmPassword', 'confirm_password', 'confirmEyeIcon']].forEach(([buttonId, inputId, iconId]) => {
        const button = document.getElementById(buttonId);
        const input = document.getElementById(inputId);
        const icon = document.getElementById(iconId);
        button.addEventListener('click', () => {
            const hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            icon.innerHTML = hidden ? eyeClosed : eyeOpen;
            button.setAttribute('aria-label', hidden ? 'Hide password' : 'Show password');
            button.setAttribute('aria-pressed', String(hidden));
        });
    });

    const form = document.getElementById('registerForm');
    const submitButton = document.getElementById('registerButton');
    let registrationInProgress = false;

    const showAlert = (options) => {
        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire(options);
        } else {
            window.alert(options.text || options.title || 'Please try again.');
        }
    };

    // EVENT FLOW: account creation -> "userActionComplete" -> multiple handlers.
    // The CustomEvent detail object is the event data shared with every handler.
    function logRegistrationEvent(event) {
        console.info('Handler 1: Account registration completed.');
    }

    function showRegistrationStatus(event) {
        console.info(`Handler 2: Account status is ${event.detail.status}.`);
    }

    function prepareLoginPage(event) {
        console.info('Handler 3: Login page redirect is ready.');
    }

    document.addEventListener('userActionComplete', logRegistrationEvent);
    document.addEventListener('userActionComplete', showRegistrationStatus);
    document.addEventListener('userActionComplete', prepareLoginPage);

    // Anonymous arrow-function handler required for the activity.
    document.addEventListener('userActionComplete', (event) => {
        console.info('Registration event handlers completed.');
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (registrationInProgress) return;
        if (!form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const password = document.getElementById('password').value;
        const confirmPassword = document.getElementById('confirm_password').value;
        if (password !== confirmPassword) {
            showAlert({ icon: 'error', title: 'Passwords do not match', text: 'Please make sure both passwords are the same.' });
            return;
        }

        registrationInProgress = true;
        submitButton.disabled = true; submitButton.classList.add('is-loading');
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' }
            });
            let result;
            try {
                result = await response.json();
            } catch {
                throw new Error('The server returned an unexpected response. Please try again.');
            }
            if (!response.ok || result.success !== true) {
                showAlert({ icon: 'error', title: 'Registration failed', text: result.message || 'Please check your details and try again.' });
                return;
            }
            if (result.redirect !== 'login.php') {
                throw new Error('The server returned an invalid redirect. Please try again.');
            }

            document.dispatchEvent(new CustomEvent('userActionComplete', {
                detail: {
                    action: 'registration',
                    username: document.getElementById('username').value.trim(),
                    email: document.getElementById('email').value.trim(),
                    status: 'created',
                    completedAt: new Date().toLocaleString()
                }
            }));

            showAlert({ icon: 'success', title: 'Account created', text: result.message || 'Your account is ready.', timer: 1200, showConfirmButton: false });
            window.setTimeout(() => { window.location.assign(result.redirect); }, 1200);
        } catch {
            showAlert({ icon: 'error', title: 'Registration failed', text: 'Unable to complete the request. Please try again.' });
        } finally {
            registrationInProgress = false;
            submitButton.disabled = false; submitButton.classList.remove('is-loading');
        }
    });
});
