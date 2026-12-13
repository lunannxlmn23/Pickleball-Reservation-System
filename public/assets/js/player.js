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

const hold = document.querySelector('[data-hold-expires]');
const holdForm = document.querySelector('[data-hold-form]');
function holdExpired() {
    return Boolean(hold) && Date.now() >= Number(hold.dataset.holdExpires) * 1000;
}
if (hold && holdForm) {
    const expire = () => {
        holdForm.querySelector('button[type=submit], button:not([type])').disabled = true;
        showFeedback('This court slot is no longer held. Choose a new time to continue.', true);
    };
    setTimeout(expire, Math.max(0, Number(hold.dataset.holdExpires) * 1000 - Date.now()));
}

document.querySelectorAll('[data-player-action]').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const button = form.querySelector('button[type=submit], button:not([type])');
        if (!button || button.disabled) return;
        if (form.dataset.playerConfirm && !window.confirm(form.dataset.playerConfirm)) return;
        button.disabled = true;
        button.classList.add('is-loading');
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
        button.classList.remove('is-loading');
        button.disabled = form === holdForm && holdExpired();
    });
});

const paymentForm = document.querySelector('[data-paymongo-checkout]');
if (paymentForm) {
    const cardFields = paymentForm.querySelector('[data-card-fields]');
    const cardNumber = paymentForm.querySelector('[data-card-number]');
    const cardExpiry = paymentForm.querySelector('[data-card-expiry]');
    const cardCvc = paymentForm.querySelector('[data-card-cvc]');
    const payButton = paymentForm.querySelector('button[type=submit]');
    const buttonLabel = payButton.querySelector('[data-payment-button-label]');
    const payLabel = buttonLabel.dataset.cardLabel;
    const walletInstructions = paymentForm.querySelector('[data-wallet-instructions]');
    const walletName = paymentForm.querySelector('[data-wallet-name]');
    const walletLabels = {gcash: 'GCash', paymaya: 'Maya'};
    const paymentFeedback = paymentForm.querySelector('[data-payment-feedback]');
    const testCards = new Set([
        '4343434343434345', '4571736000000075', '5555444444444457', '4120000000000007', '5123000000000001',
        '4200000000000018', '4300000000000017', '5100000000000198', '4400000000000016'
    ]);
    const selectedMethod = () => paymentForm.querySelector('[name=checkout_method]:checked').value;
    const syncPaymentMethod = () => {
        const wallet = walletLabels[selectedMethod()];
        cardFields.hidden = Boolean(wallet);
        cardFields.disabled = cardFields.hidden;
        walletInstructions.hidden = !wallet;
        if (wallet) walletName.textContent = wallet;
        if (!payButton.disabled) buttonLabel.textContent = wallet ? 'Continue to ' + wallet : payLabel;
    };
    const showPaymentError = message => {
        paymentFeedback.textContent = message;
        paymentFeedback.hidden = false;
        paymentFeedback.focus();
    };
    paymentForm.querySelectorAll('[name=checkout_method]').forEach(option => {
        option.addEventListener('change', () => {
            syncPaymentMethod();
            paymentFeedback.hidden = true;
        });
    });
    syncPaymentMethod();

    cardNumber.addEventListener('input', () => {
        cardNumber.value = cardNumber.value.replace(/\D/g, '').slice(0, 16).match(/.{1,4}/g)?.join(' ') || '';
    });
    cardExpiry.addEventListener('input', () => {
        const digits = cardExpiry.value.replace(/\D/g, '').slice(0, 4);
        cardExpiry.value = digits.length > 2 ? digits.slice(0, 2) + ' / ' + digits.slice(2) : digits;
    });
    cardCvc.addEventListener('input', () => {
        cardCvc.value = cardCvc.value.replace(/\D/g, '').slice(0, 3);
    });

    const callPayMongo = async (path, attributes) => {
        const response = await fetch('https://api.paymongo.com/v1/' + path, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                Authorization: 'Basic ' + btoa(paymentForm.dataset.publicKey + ':'),
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({data: {attributes}})
        });
        const result = await response.json().catch(() => null);
        if (!response.ok || !result?.data) {
            throw new Error('PayMongo could not process this payment. Check your details and try again.');
        }
        return result.data;
    };
    const continuePayment = (status, nextUrl, returnUrl) => {
        if (status === 'awaiting_next_action' && nextUrl && new URL(nextUrl).protocol === 'https:') {
            window.location.assign(nextUrl);
            return true;
        }
        if (status === 'succeeded' || status === 'processing') {
            window.location.assign(returnUrl);
            return true;
        }
        return false;
    };

    paymentForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (payButton.disabled || holdExpired()) return;
        paymentFeedback.hidden = true;
        const method = selectedMethod();
        const wallet = walletLabels[method];
        const attributes = {type: method};
        if (method === 'card') {
            const number = cardNumber.value.replace(/\s+/g, '');
            const expiry = cardExpiry.value.match(/^\s*(\d{2})\s*\/?\s*(\d{2})\s*$/);
            if (!testCards.has(number)) {
                showPaymentError('This card could not be used. Check the number and try again.');
                return;
            }
            if (!expiry || Number(expiry[1]) < 1 || Number(expiry[1]) > 12 || !/^\d{3}$/.test(cardCvc.value)) {
                showPaymentError('Enter the expiry date as MM / YY and a three-digit security code.');
                return;
            }
            attributes.details = {card_number: number, exp_month: Number(expiry[1]),
                exp_year: 2000 + Number(expiry[2]), cvc: cardCvc.value};
        }

        payButton.disabled = true;
        payButton.classList.add('is-loading');
        buttonLabel.textContent = wallet ? 'Opening ' + wallet + '…' : 'Processing…';
        paymentForm.setAttribute('aria-busy', 'true');
        let navigating = false;
        try {
            const fields = new FormData();
            for (const name of ['action', 'csrf_token', 'reservation_id']) {
                fields.set(name, paymentForm.elements.namedItem(name).value);
            }
            fields.set('checkout_method', method);
            const response = await fetch(paymentForm.getAttribute('action'), {
                method: 'POST', headers: {Accept: 'application/json'}, body: fields
            });
            const checkout = await response.json().catch(() => null);
            if (!checkout) {
                const message = response.redirected || response.status === 401 || response.status === 403
                    ? 'Your session may have expired. Sign in again and reopen the reservation.'
                    : 'Checkout could not connect to the reservation. Reload the page and try again.';
                throw new Error(message);
            }
            if (!response.ok || !checkout.success) throw new Error(checkout.message || 'Payment setup failed.');
            if (checkout.redirect) {
                navigating = true;
                window.location.assign(checkout.redirect);
                return;
            }
            navigating = continuePayment(checkout.status, checkout.next_url, checkout.return_url);
            if (navigating) return;
            if (checkout.status !== 'awaiting_payment_method' || !checkout.client_key || holdExpired()) {
                throw new Error('This payment cannot continue. Check the reservation status and try again.');
            }
            const paymentMethod = await callPayMongo('payment_methods', attributes);
            if (holdExpired()) throw new Error('Your reservation hold has expired.');
            const intent = await callPayMongo('payment_intents/' + encodeURIComponent(checkout.intent_id) + '/attach', {
                payment_method: paymentMethod.id, client_key: checkout.client_key, return_url: checkout.return_url
            });
            const result = intent.attributes;
            navigating = continuePayment(result.status, result.next_action?.redirect?.url, checkout.return_url);
            if (!navigating) throw new Error(wallet
                ? 'The wallet payment didn’t complete. Try again or choose another method.'
                : 'The card payment didn’t complete. Check your details or choose another method.');
        } catch (error) {
            showPaymentError(error instanceof TypeError
                ? 'The payment service could not be reached. Check your connection and try again.'
                : error.message);
        } finally {
            payButton.disabled = navigating || holdExpired();
            if (!navigating) {
                payButton.classList.remove('is-loading');
                buttonLabel.textContent = wallet ? 'Continue to ' + wallet : payLabel;
                paymentForm.removeAttribute('aria-busy');
                syncPaymentMethod();
            }
        }
    });
}

document.querySelector('[data-slot-form]')?.addEventListener('change', event => {
    if (!event.target.matches('[data-time]')) return;
    const summary = document.querySelector('[data-slot-summary]');
    if (summary) {
        summary.textContent = event.target.dataset.time;
        summary.classList.remove('is-updated');
        void summary.offsetWidth;
        summary.classList.add('is-updated');
    }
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

document.querySelectorAll('[data-carousel]').forEach(carousel => {
    const track = carousel.querySelector('[data-carousel-track]');
    const slides = track ? Array.from(track.children) : [];
    if (slides.length <= 1) return;
    let index = 0;
    const counter = carousel.querySelector('[data-carousel-counter]');
    const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
    const thumbs = Array.from(carousel.querySelectorAll('[data-carousel-thumb]'));

    const goTo = next => {
        index = (next + slides.length) % slides.length;
        track.style.transform = `translateX(-${index * 100}%)`;
        if (counter) counter.textContent = `${index + 1} / ${slides.length}`;
        dots.forEach((d, i) => d.setAttribute('aria-selected', String(i === index)));
        thumbs.forEach((t, i) => t.setAttribute('aria-selected', String(i === index)));
    };

    carousel.querySelector('[data-carousel-prev]')?.addEventListener('click', () => goTo(index - 1));
    carousel.querySelector('[data-carousel-next]')?.addEventListener('click', () => goTo(index + 1));
    dots.forEach((d, i) => d.addEventListener('click', () => goTo(i)));
    thumbs.forEach((t, i) => t.addEventListener('click', () => goTo(i)));

    carousel.addEventListener('keydown', event => {
        if (event.key === 'ArrowLeft') {
            event.preventDefault();
            goTo(index - 1);
        } else if (event.key === 'ArrowRight') {
            event.preventDefault();
            goTo(index + 1);
        }
    });

    let touchStartX = null;
    const viewport = carousel.querySelector('.pr-carousel-viewport');
    viewport?.addEventListener('touchstart', event => {
        touchStartX = event.touches[0]?.clientX ?? null;
    }, { passive: true });
    viewport?.addEventListener('touchend', event => {
        if (touchStartX === null) return;
        const endX = event.changedTouches[0]?.clientX ?? touchStartX;
        const diff = touchStartX - endX;
        touchStartX = null;
        if (Math.abs(diff) > 36) goTo(diff > 0 ? index + 1 : index - 1);
    }, { passive: true });
});

const starLabels = {
    1: '1 / 5 · Poor',
    2: '2 / 5 · Fair',
    3: '3 / 5 · Good',
    4: '4 / 5 · Very Good',
    5: '5 / 5 · Excellent',
};

document.querySelectorAll('[data-star-field]').forEach(field => {
    const caption = field.querySelector('[data-star-caption]');
    const inputs = Array.from(field.querySelectorAll('input[name="rating"]'));
    const options = Array.from(field.querySelectorAll('[data-star-value]'));
    if (!caption || !inputs.length) return;

    const selectedText = () => {
        const checked = inputs.find(input => input.checked);
        return checked ? (starLabels[Number(checked.value)] || `${checked.value} / 5`) : 'Select a rating';
    };

    inputs.forEach(input => input.addEventListener('change', () => {
        caption.textContent = selectedText();
    }));

    options.forEach(option => {
        option.addEventListener('mouseenter', () => {
            const val = Number(option.dataset.starValue);
            caption.textContent = starLabels[val] || `${val} / 5`;
        });
    });

    field.querySelector('.pr-star-picker')?.addEventListener('mouseleave', () => {
        caption.textContent = selectedText();
    });
});
