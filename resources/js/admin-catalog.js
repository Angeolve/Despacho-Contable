const catalogForm = document.querySelector('[data-catalog-form]');

if (catalogForm) {
    const type = catalogForm.querySelector('[data-catalog-type]');
    const priceType = catalogForm.querySelector('[data-catalog-price-type]');
    const sync = () => {
        for (const section of catalogForm.querySelectorAll('[data-catalog-package]')) {
            const visible = type.value === 'package';
            section.hidden = !visible;
            section.querySelectorAll('input').forEach(input => { input.disabled = !visible; });
        }
        for (const section of catalogForm.querySelectorAll('[data-catalog-fixed]')) {
            const visible = priceType.value === 'fixed';
            section.hidden = !visible;
            section.querySelectorAll('input, select').forEach(input => { input.disabled = !visible; });
        }
    };
    type.addEventListener('change', sync);
    priceType.addEventListener('change', sync);
    sync();
}

const catalogModal = document.querySelector('[data-catalog-modal]');
if (catalogModal) {
    const dialog = catalogModal.querySelector('[role="dialog"]');
    const title = catalogModal.querySelector('#catalog-modal-title');
    const description = catalogModal.querySelector('#catalog-modal-description');
    const lockIcon = catalogModal.querySelector('[data-catalog-lock]');
    const shieldIcon = catalogModal.querySelector('[data-catalog-shield]');
    const cancel = catalogModal.querySelector('[data-catalog-cancel]');
    const accept = catalogModal.querySelector('[data-catalog-accept]');
    let pendingForm = null;
    let opener = null;
    let confirmedForm = null;

    const close = (restoreFocus = true) => {
        catalogModal.hidden = true;
        document.body.classList.remove('catalog-modal-open');
        pendingForm = null;
        if (restoreFocus) opener?.focus();
        opener = null;
    };

    for (const form of document.querySelectorAll('[data-catalog-confirm]')) {
        form.addEventListener('submit', event => {
            if (confirmedForm === form) {
                confirmedForm = null;
                return;
            }
            event.preventDefault();
            pendingForm = form;
            opener = event.submitter || form.querySelector('button[type="submit"]');
            const activating = form.dataset.catalogAction === 'activate';
            title.textContent = activating ? 'Activar publicación' : 'Desactivar publicación';
            description.textContent = `¿Deseas ${activating ? 'activar' : 'desactivar'} “${form.dataset.catalogName}”? ${activating ? 'La publicación volverá a mostrarse como activa.' : 'La publicación quedará inactiva.'}`;
            lockIcon.hidden = activating;
            shieldIcon.hidden = !activating;
            catalogModal.classList.toggle('catalog-modal-activate', activating);
            catalogModal.hidden = false;
            document.body.classList.add('catalog-modal-open');
            cancel.focus();
        });
    }

    cancel.addEventListener('click', () => close());
    accept.addEventListener('click', () => {
        const form = pendingForm;
        if (!form) return;
        close(false);
        confirmedForm = form;
        form.requestSubmit();
    });
    dialog.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
        if (event.key === 'Tab') {
            const first = cancel;
            const last = accept;
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });
}
