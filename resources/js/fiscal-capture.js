const form = document.querySelector('[data-fiscal-form]');

export function knownAmount(state) {
    return state === 'known';
}

export function remainingDeductions(count, limit) {
    return Math.max(0, limit - count);
}

if (form) {
    document.querySelector('[data-fiscal-errors]')?.focus();
    const refreshAmounts = () => {
        for (const group of form.querySelectorAll('[data-fiscal-amount-group]')) {
            const input = group.querySelector('[data-fiscal-amount]');
            input.disabled = !knownAmount(group.querySelector('input[type=radio]:checked')?.value);
        }
    };
    const section = form.querySelector('[data-deductions-section]');
    const rowInputs = (row) => row.querySelectorAll('[data-row-field]');
    const renumber = () => {
        let index = 0;
        for (const row of form.querySelectorAll('[data-deduction-row]')) {
            for (const input of rowInputs(row)) {
                const oldId = input.id;
                input.name = `deductions[${index}][${input.dataset.rowField}]`;
                if (oldId) {
                    const newId = `fiscal-deductions-${index}-${input.dataset.rowField.replaceAll('_', '-')}`;
                    row.querySelector(`label[for="${oldId}"]`)?.setAttribute('for', newId);
                    const help = row.querySelector(`[id="${oldId}-help"]`);
                    if (help) {
                        help.id = `${newId}-help`;
                        input.setAttribute('aria-describedby', help.id);
                    }
                    input.id = newId;
                }
            }
            index++;
        }
    };
    const refreshDeductions = () => {
        if (!section) return;
        const has = form.querySelector('[name=has_deductions]:checked')?.value === '1';
        section.hidden = !has;
        for (const toggle of section.querySelectorAll('[data-category-toggle]')) {
            toggle.disabled = !has;
            const group = section.querySelector(`[data-category-section="${toggle.value}"]`);
            group.hidden = !has || !toggle.checked;
            for (const input of group.querySelectorAll('[data-row-field]')) input.disabled = group.hidden;
        }
        const activeRows = [...section.querySelectorAll('[data-deduction-row]')].filter(row => !row.closest('[data-category-section]').hidden);
        const remaining = remainingDeductions(activeRows.length, Number(form.dataset.maxDeductions));
        section.querySelector('[data-deduction-count]')?.replaceChildren(`${activeRows.length} registros de ${form.dataset.maxDeductions}.`);
        for (const button of section.querySelectorAll('[data-add-deduction]')) button.disabled = remaining === 0;
        renumber();
    };
    form.addEventListener('change', event => {
        refreshAmounts();
        refreshDeductions();
        if (event.target.name === 'scope_confirmed') {
            form.querySelector('[data-fiscal-scope-warning]').hidden = event.target.value !== '0';
        }
    });
    form.addEventListener('click', event => {
        const add = event.target.closest('[data-add-deduction]');
        if (add && !add.disabled) {
            const group = add.closest('[data-category-section]');
            const fragment = group.querySelector('template').content.cloneNode(true);
            group.querySelector('[data-deduction-rows]').append(fragment);
            refreshDeductions();
            group.querySelector('[data-deduction-row]:last-child input:not([type=hidden])')?.focus();
        }
        const remove = event.target.closest('[data-remove-deduction]');
        if (remove) {
            const group = remove.closest('[data-category-section]');
            remove.closest('[data-deduction-row]').remove();
            refreshDeductions();
            group.querySelector('[data-add-deduction]')?.focus();
        }
    });
    form.addEventListener('submit', () => {
        // Only selected rows participate; names are contiguous even after removals.
        for (const row of form.querySelectorAll('[data-deduction-row]')) {
            if (row.closest('[data-category-section]').hidden) row.remove();
        }
        renumber();
    });
    refreshAmounts();
    refreshDeductions();
}
