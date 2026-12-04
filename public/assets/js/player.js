const feedback = document.getElementById('player-feedback');
const feedbackText = feedback?.querySelector('[data-feedback-text]') || feedback;

function showFeedback(message, failed) {
    if (!feedback) return;
    if (feedbackText) feedbackText.textContent = message;
    feedback.hidden = false;
    feedback.classList.toggle('pr-notice--error', failed);
    feedback.classList.toggle('pr-notice--success', !failed);
    feedback.classList.remove('pr-notice--info');
    feedback.tabIndex = -1;
    feedback.focus();
}

const countdown = document.querySelector('[data-hold-expires]');
const receiptForm = document.querySelector('[data-receipt-form]');
function holdExpired() {
    return countdown && Date.now() >= Number(countdown.dataset.holdExpires) * 1000;
}
if (countdown) {
    const update = () => {
        const seconds = Math.max(0, Math.ceil(Number(countdown.dataset.holdExpires) - Date.now() / 1000));
        countdown.textContent = seconds ? Math.floor(seconds / 60) + ':' + String(seconds % 60).padStart(2, '0') : 'Expired';
        if (!seconds && receiptForm) {
            const btn = receiptForm.querySelector('button[type=submit], button:not([type])');
            if (btn) btn.disabled = true;
        }
    };
    update();
    setInterval(update, 1000);
}

document.querySelectorAll('[data-player-action]').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button[type=submit], button:not([type])');
        if (!button || button.disabled) return;
        button.disabled = true;
        try {
            const response = await fetch(form.getAttribute('action'), {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body: new FormData(form)
            });
            const result = await response.json();
            if (response.ok && result.success && result.redirect) {
                window.location.assign(result.redirect);
                return;
            }
            showFeedback(result.message || 'The request could not be completed. Try again.', !response.ok || !result.success);
        } catch {
            showFeedback('The request could not be completed. Try again.', true);
        }
        button.disabled = form === receiptForm && holdExpired();
    });
});

document.querySelector('[data-slot-form]')?.addEventListener('change', event => {
    if (!event.target.matches('[data-time]')) return;
    const summary = document.querySelector('[data-slot-summary]');
    if (summary) summary.textContent = event.target.dataset.time;
});

document.querySelector('[data-copy]')?.addEventListener('click', async event => {
    const button = event.currentTarget;
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        showFeedback('Reservation reference copied to clipboard.', false);
    } catch {
        showFeedback('Select the reservation reference to copy it.', true);
    }
});

document.querySelector('[data-password-toggle]')?.addEventListener('change', event => {
    event.target.form.querySelectorAll('[autocomplete$="password"]').forEach(input => {
        input.type = event.target.checked ? 'text' : 'password';
    });
});
