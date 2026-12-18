export function normalizeFiscalMoney(value) {
    if (typeof value !== 'string') return null;
    let raw = value.trim();
    if (raw.startsWith('$')) raw = raw.slice(1).trimStart();
    if (raw === '') return { decimal: '0.00', display: '', cents: 0n, blank: true };
    if (!/^(?:\d+|\d{1,3}(?:,\d{3})+)(?:\.\d{1,2})?$|^\.\d{1,2}$/.test(raw)) return null;
    const plain = raw.replaceAll(',', '').replace(/^\./, '0.');
    const [whole, fraction = ''] = plain.split('.');
    if (whole.length > 12) return null;
    const normalizedWhole = whole.replace(/^0+(?=\d)/, '');
    const decimal = `${normalizedWhole}.${fraction.padEnd(2, '0')}`;
    return {
        decimal,
        display: `${normalizedWhole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${fraction.padEnd(2, '0')}`,
        cents: BigInt(normalizedWhole) * 100n + BigInt(fraction.padEnd(2, '0')),
        blank: false,
    };
}

const moneyError = 'Usa pesos no negativos, comas de miles correctas y máximo dos decimales. Evita formatos ambiguos.';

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
    const moneyInputs = () => [...form.querySelectorAll('[data-fiscal-money]')];
    const mark = (input, message) => {
        input.setCustomValidity?.(message);
        if (message) input.setAttribute?.('aria-invalid', 'true');
        else input.removeAttribute?.('aria-invalid');
    };
    form.addEventListener('focusout', event => {
        const input = event.target;
        if (!input.matches?.('[data-fiscal-money]')) return;
        const parsed = normalizeFiscalMoney(input.value);
        mark(input, parsed ? '' : moneyError);
        if (parsed && !parsed.blank) input.value = parsed.display;
    });
    form.addEventListener('input', event => {
        if (event.target.matches?.('[data-fiscal-money]')) mark(event.target, '');
    });
    form.addEventListener('submit', event => {
        refresh();
        let firstInvalid = null;
        const parsed = new Map();
        for (const input of moneyInputs()) {
            const amount = normalizeFiscalMoney(input.value);
            if (!amount) {
                mark(input, moneyError);
                firstInvalid ??= input;
            } else {
                mark(input, '');
                parsed.set(input, amount);
                if (!amount.blank) input.value = amount.display;
            }
        }
        if (!firstInvalid) {
            for (const row of form.querySelectorAll('[data-simple-employer]')) {
                const fields = [...row.querySelectorAll('[data-employer-field]')];
                const byName = Object.fromEntries(fields.map(input => [input.dataset.employerField, parsed.get(input)?.cents ?? 0n]));
                if (byName.annual_bonus + byName.vacation_premium > byName.annual_gross_income) {
                    firstInvalid = fields.find(input => input.dataset.employerField === 'annual_gross_income');
                    mark(firstInvalid, 'El aguinaldo y la prima vacacional ya están incluidos en el ingreso bruto; su suma no puede superarlo.');
                    break;
                }
            }
        }
        if (!firstInvalid && event.submitter?.value === 'review') {
            const grossInputs = [...form.querySelectorAll('[data-employer-field="annual_gross_income"]')];
            if (!grossInputs.some(input => (parsed.get(input)?.cents ?? 0n) > 0n)) {
                firstInvalid = grossInputs[0];
                mark(firstInvalid, 'Ingresa ingresos anuales positivos de al menos un patrón.');
            }
        }
        if (firstInvalid) {
            event.preventDefault();
            firstInvalid.focus?.();
            firstInvalid.reportValidity?.();
        }
    });
    refresh();
}

if (typeof document !== 'undefined') setupSimpleFiscalForm(document);

