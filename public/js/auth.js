const resetConsole = document.querySelector('[data-password-reset-console]');
if (resetConsole) {
    if (resetConsole.dataset.resetUrl) {
        console.info('Wykresix — link do resetowania hasła:', resetConsole.dataset.resetUrl);
    } else {
        console.info('Wykresix — link nie został wygenerowany. Sprawdź, czy podano adres istniejącego konta, lub spróbuj ponownie później.');
    }
}

document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;

    button.hidden = false;
    button.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        button.setAttribute('aria-pressed', String(visible));
        button.setAttribute('aria-label', visible ? 'Ukryj hasło' : 'Pokaż hasło');
    });
});

document.querySelectorAll('form[data-submit-label]').forEach((form) => {
    form.addEventListener('submit', () => {
        const button = form.querySelector('button[type="submit"]');
        if (button) {
            button.disabled = true;
            button.textContent = form.dataset.submitLabel;
            form.setAttribute('aria-busy', 'true');
        }
    });
});
window.addEventListener('pageshow', (event) => {
    if (event.persisted) window.location.reload();
});
