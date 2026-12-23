document.querySelectorAll('[data-payment-open]').forEach((button) => {
    const dialog = document.getElementById(button.dataset.paymentOpen);
    if (!dialog) return;
    button.addEventListener('click', () => {
        dialog.showModal();
        (dialog.querySelector('input:not([type=hidden]), textarea') || dialog.querySelector('[data-payment-close]'))?.focus();
    });
    dialog.querySelector('[data-payment-close]')?.addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => button.focus());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.querySelector('form')?.addEventListener('submit', (event) => {
        if (!event.currentTarget.reportValidity()) return;
        const submit = event.currentTarget.querySelector('[type=submit]');
        requestAnimationFrame(() => { submit.disabled = true; });
    });
});
