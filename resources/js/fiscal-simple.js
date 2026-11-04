export function renumberEmployers(form) {
    const rows = [...form.querySelectorAll('[data-simple-employer]')];
    rows.forEach((row, index) => {
        row.querySelector('[data-employer-label]').textContent = `Patrón ${index + 1}`;
        row.querySelectorAll('[data-employer-field]').forEach(input => {
            const oldId = input.id;
            const newId = `simple-employers-${index}-${input.dataset.employerField.replaceAll('_', '-')}`;
            input.name = `employers[${index}][${input.dataset.employerField}]`;
            row.querySelector(`label[for="${oldId}"]`)?.setAttribute('for', newId);
            const help = row.querySelector(`[id="${oldId}-help"]`);
            if (help) help.id = `${newId}-help`;
            input.id = newId;
            input.setAttribute('aria-describedby', `${newId}-help`);
        });
        const remove = row.querySelector('[data-remove-employer]');
        remove.disabled = rows.length === 1;
        remove.hidden = rows.length === 1;
        remove.setAttribute('aria-label', `Retirar patrón ${index + 1}`);
    });
    form.querySelector('[data-add-employer]').disabled = rows.length >= Number(form.dataset.maxEmployers);
    form.querySelector('[data-employer-count]').textContent = `${rows.length} de ${form.dataset.maxEmployers} patrones.`;
    return rows.length;
}

export function setupSimpleFiscalForm(document) {
    document.querySelector('[data-simple-errors]')?.focus();
    const form = document.querySelector('[data-simple-fiscal-form]');
    if (!form) return;
    const refresh = () => renumberEmployers(form);
    form.addEventListener('click', event => {
        const add = event.target.closest('[data-add-employer]');
        if (add && !add.disabled && form.querySelectorAll('[data-simple-employer]').length < Number(form.dataset.maxEmployers)) {
            const fragment = form.querySelector('[data-employer-template]').content.cloneNode(true);
            form.querySelector('[data-simple-employers]').append(fragment);
            refresh();
            form.querySelector('[data-simple-employers]').lastElementChild.querySelector('input')?.focus();
        }
        const remove = event.target.closest('[data-remove-employer]');
        if (remove && !remove.disabled && form.querySelectorAll('[data-simple-employer]').length > 1) {
            remove.closest('[data-simple-employer]').remove();
            refresh();
            form.querySelector('[data-add-employer]').focus();
        }
    });
    form.addEventListener('submit', refresh);
    refresh();
}

if (typeof document !== 'undefined') setupSimpleFiscalForm(document);

