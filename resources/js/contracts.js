const dialog = document.querySelector('[data-contract-dialog]');
let pendingForm = null;
let opener = null;

if (dialog) {
    const title = dialog.querySelector('#contract-dialog-title');
    const description = dialog.querySelector('#contract-dialog-description');
    const cancel = dialog.querySelector('[data-contract-cancel]');
    const accept = dialog.querySelector('[data-contract-accept]');

    document.querySelectorAll('[data-contract-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === 'true') return;
            if (!form.reportValidity()) return;
            event.preventDefault();
            pendingForm = form;
            opener = event.submitter || form.querySelector('[type=submit]');
            title.textContent = form.dataset.confirmTitle || 'Confirmar acción';
            description.textContent = form.dataset.confirmDescription || '¿Deseas continuar?';
            dialog.showModal();
            cancel.focus();
        });
    });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    dialog.addEventListener('close', () => {
        opener?.focus();
        pendingForm = null;
    });
    accept.addEventListener('click', () => {
        if (!pendingForm) return;
        const form = pendingForm;
        form.dataset.confirmed = 'true';
        accept.disabled = true;
        form.requestSubmit(opener);
    });
}

document.querySelectorAll('[data-contract-copy]').forEach((button) => {
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.contractCopy);
            const original = button.textContent;
            button.textContent = 'Copiado';
            setTimeout(() => { button.textContent = original; }, 1800);
        } catch {
            button.textContent = 'No se pudo copiar';
        }
    });
});

const fileInput = document.querySelector('[data-contract-file]');
if (fileInput) {
    const container = document.querySelector('[data-contract-file-preview]');
    const name = document.querySelector('[data-contract-file-name]');
    const size = document.querySelector('[data-contract-file-size]');
    const image = document.querySelector('[data-contract-image-preview]');
    const pdf = document.querySelector('[data-contract-pdf-preview]');
    const error = document.querySelector('[data-contract-file-error]');
    const zone = document.querySelector('[data-contract-dropzone]');
    const openButton = document.querySelector('[data-contract-file-open]');
    const changeButton = document.querySelector('[data-contract-file-change]');
    let objectUrl = null;
    let dragDepth = 0;
    const showError = (message = '') => {
        error.textContent = message;
        error.hidden = !message;
        fileInput.setAttribute('aria-invalid', message ? 'true' : 'false');
    };
    const reset = () => {
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = null;
        image.hidden = true;
        image.removeAttribute('src');
        pdf.hidden = true;
        name.textContent = '';
        size.textContent = '';
        container.hidden = true;
    };
    const validFile = (file) => {
        const extension = file.name.split('.').pop()?.toLowerCase();
        const types = { pdf: 'application/pdf', jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png' };
        return Object.hasOwn(types, extension) && (!file.type || file.type === types[extension]);
    };
    fileInput.addEventListener('invalid', () => {
        if (!fileInput.files?.length) showError('Adjunta un comprobante antes de continuar.');
    });
    fileInput.addEventListener('change', () => {
        reset();
        showError();
        const file = fileInput.files?.[0];
        if (!file) return;
        if (!validFile(file)) {
            fileInput.value = '';
            showError('Selecciona un archivo PDF, JPG, JPEG o PNG válido.');
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            fileInput.value = '';
            showError('El archivo supera el límite de 5 MB. Selecciona uno más pequeño.');
            return;
        }
        name.textContent = file.name;
        size.textContent = file.size < 1024
            ? `${file.size} B`
            : file.size < 1024 * 1024
                ? `${(file.size / 1024).toLocaleString('es-MX', { maximumFractionDigits: 1 })} KB`
                : `${(file.size / 1024 / 1024).toLocaleString('es-MX', { maximumFractionDigits: 2 })} MB`;
        container.hidden = false;
        if (['image/jpeg', 'image/png'].includes(file.type)) {
            objectUrl = URL.createObjectURL(file);
            image.src = objectUrl;
            image.hidden = false;
        } else if (file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf')) {
            pdf.hidden = false;
        }
    });
    openButton.addEventListener('click', () => fileInput.click());
    changeButton.addEventListener('click', () => fileInput.click());
    document.querySelector('[data-contract-file-clear]').addEventListener('click', () => {
        fileInput.value = '';
        reset();
        showError();
        openButton.focus();
    });
    zone.addEventListener('dragenter', (event) => {
        event.preventDefault();
        dragDepth += 1;
        zone.classList.add('is-dragging');
    });
    zone.addEventListener('dragover', (event) => {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
    });
    zone.addEventListener('dragleave', (event) => {
        event.preventDefault();
        dragDepth = Math.max(0, dragDepth - 1);
        if (!dragDepth) zone.classList.remove('is-dragging');
    });
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        dragDepth = 0;
        zone.classList.remove('is-dragging');
        const file = event.dataTransfer.files?.[0];
        if (!file) return;
        const transfer = new DataTransfer();
        transfer.items.add(file);
        fileInput.files = transfer.files;
        fileInput.dispatchEvent(new Event('change', { bubbles: true }));
    });
}
