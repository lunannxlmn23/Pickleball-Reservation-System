const eyeOpen = `
    <path d="M1.5 12S5 5 12 5s10.5 7 10.5 7-3.5 7-10.5 7S1.5 12 1.5 12Z" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" />
    <circle cx="12" cy="12" r="3" stroke="currentColor" stroke-width="1.75" />`;
const eyeClosed = `
    <path d="M3 3L21 21" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
    <path d="M10.6 5.2C11.05 5.1 11.51 5 12 5c7 0 10.5 7 10.5 7-0.6 1.2-1.6 2.7-3 4.1" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />
    <path d="M6.3 6.8C3.7 8.5 1.5 12 1.5 12s3.5 7 10.5 7c1.5 0 2.8-.3 4-.8" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" />`;

for (const [buttonId, inputId, iconId] of [
    ['togglePassword', 'password', 'eyeIcon'],
    ['toggleConfirmPassword', 'confirm_password', 'confirmEyeIcon']
]) {
    const button = document.getElementById(buttonId);
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    if (!button || !input) continue;
    button.addEventListener('click', () => {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        if (icon) icon.innerHTML = show ? eyeClosed : eyeOpen;
        button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        button.setAttribute('aria-pressed', String(show));
    });
}
