import assert from 'node:assert/strict';
import test from 'node:test';
import { normalizeFiscalMoney, setupSimpleFiscalForm } from '../../resources/js/fiscal-simple.js';

function fixture(limit = 10) {
    const rows = [];
    const handlers = new Map();
    const add = { disabled: false, focused: false, focus() { this.focused = true; } };
    const count = { textContent: '' };
    function row(values = ['', '', '', '']) {
        const fields = ['annual_gross_income', 'isr_withheld', 'annual_bonus', 'vacation_premium'].map((field, index) => {
            const input = { id: 'template-' + field, name: '', value: values[index], dataset: { employerField: field }, attributes: {}, setAttribute(key, value) { this.attributes[key] = value; }, removeAttribute(key) { delete this.attributes[key]; }, setCustomValidity(message) { this.validationMessage = message; }, reportValidity() { this.reported = true; }, matches(selector) { return selector === '[data-fiscal-money]'; }, focus() { this.focused = true; } };
            input.label = { for: input.id, setAttribute(key, value) { this[key] = value; } };
            input.help = { id: input.id + '-help' };
            return input;
        });
        const label = { textContent: '' };
        const remove = { disabled: false, hidden: false, attributes: {}, setAttribute(key, value) { this.attributes[key] = value; } };
        const result = {
            fields, label, removeButton: remove,
            querySelectorAll: () => fields,
            querySelector(selector) {
                if (selector === '[data-employer-label]') return label;
                if (selector === '[data-remove-employer]') return remove;
                if (selector === 'input') return fields[0];
                return fields.find(input => selector === 'label[for="' + input.id + '"]')?.label
                    || fields.find(input => selector === '[id="' + input.help.id + '"]')?.help;
            },
            remove() { rows.splice(rows.indexOf(result), 1); },
        };
        remove.closest = () => result;
        return result;
    }
    rows.push(row());
    const container = { append(fragment) { rows.push(fragment); }, get lastElementChild() { return rows.at(-1); } };
    const form = {
        dataset: { maxEmployers: String(limit) },
        querySelectorAll(selector) {
            if (selector === '[data-fiscal-money]') return rows.flatMap(item => item.fields);
            if (selector === '[data-employer-field="annual_gross_income"]') return rows.map(item => item.fields[0]);
            return rows;
        },
        querySelector(selector) {
            return {
                '[data-add-employer]': add, '[data-employer-count]': count,
                '[data-simple-employers]': container,
                '[data-employer-template]': { content: { cloneNode: () => row() } },
            }[selector];
        },
        addEventListener(event, callback) { handlers.set(event, callback); },
    };
    const errors = { focused: false, focus() { this.focused = true; } };
    setupSimpleFiscalForm({ querySelector: selector => selector === '[data-simple-errors]' ? errors : form });
    const click = (selector, node) => handlers.get('click')({ target: { closest: match => match === selector ? node : null } });
    return { rows, add, count, errors, handlers, addRow: () => click('[data-add-employer]', add), removeRow: index => click('[data-remove-employer]', rows[index].removeButton) };
}

test('simple capture starts blank, focuses errors and protects the last employer', () => {
    const form = fixture();
    assert.equal(form.errors.focused, true);
    assert.deepEqual(form.rows[0].fields.map(input => input.value), ['', '', '', '']);
    assert.equal(form.rows[0].removeButton.hidden, true);
    form.removeRow(0);
    assert.equal(form.rows.length, 1);
});

test('adding and removing employers preserves a known zero and renumbers fields and accessible labels', () => {
    const form = fixture();
    form.addRow();
    form.rows[1].fields[0].value = '0';
    form.rows[1].fields[1].value = '100.25';
    form.removeRow(0);
    const input = form.rows[0].fields[0];
    assert.equal(input.value, '0');
    assert.equal(form.rows[0].fields[1].value, '100.25');
    assert.equal(input.name, 'employers[0][annual_gross_income]');
    assert.equal(input.label.for, input.id);
    assert.equal(input.attributes['aria-describedby'], input.help.id);
    assert.equal(form.add.focused, true);
});

test('the employer limit prevents extra rows and removing a row enables adding again', () => {
    const form = fixture(2);
    form.addRow();
    form.addRow();
    assert.equal(form.rows.length, 2);
    assert.equal(form.add.disabled, true);
    form.removeRow(1);
    assert.equal(form.add.disabled, false);
});

test('submitting keeps ordinary POST behavior, contiguous names and unique ids without changing amounts', () => {
    const form = fixture();
    form.addRow();
    form.addRow();
    form.rows[2].fields[2].value = '123.45';
    form.rows[2].fields[0].value = '200';
    form.removeRow(1);
    const event = { prevented: false, preventDefault() { this.prevented = true; } };
    form.handlers.get('submit')(event);
    assert.equal(event.prevented, false);
    assert.equal(form.rows[1].fields[2].value, '123.45');
    assert.equal(form.rows[1].fields[2].name, 'employers[1][annual_bonus]');
    const ids = form.rows.flatMap(row => row.fields.map(input => input.id));
    assert.equal(new Set(ids).size, ids.length);
});

test('monetary input accepts Mexican grouping and normalizes cents without floats', () => {
    for (const [input, expected] of [['', '0.00'], ['0', '0.00'], ['3400', '3400.00'], ['3,400', '3400.00'], ['3400.5', '3400.50'], ['.50', '0.50'], [' $ 1,250,000.99 ', '1250000.99']]) {
        assert.equal(normalizeFiscalMoney(input)?.decimal, expected);
    }
    for (const input of ['-1', '3,40', '3.400,50', '1e3', '1.001', '1..2', 'abc', '😀', '1000000000000']) {
        assert.equal(normalizeFiscalMoney(input), null);
    }
});

test('blur formats a valid amount and review blocks zero income or incoherent benefits', () => {
    const form = fixture();
    const gross = form.rows[0].fields[0];
    gross.value = ' $ 3,400.5 ';
    form.handlers.get('focusout')({ target: gross });
    assert.equal(gross.value, '3,400.50');
    gross.value = '';
    const event = { submitter: { value: 'review' }, prevented: false, preventDefault() { this.prevented = true; } };
    form.handlers.get('submit')(event);
    assert.equal(event.prevented, true);
    assert.equal(gross.focused, true);
    gross.value = '100';
    form.rows[0].fields[2].value = '101';
    const inconsistent = { submitter: { value: 'review' }, prevented: false, preventDefault() { this.prevented = true; } };
    form.handlers.get('submit')(inconsistent);
    assert.equal(inconsistent.prevented, true);
    assert.match(gross.validationMessage, /ya están incluidos/);
});

test('review and ordinary pages work without an editable employer form', () => {
    let focused = false;
    setupSimpleFiscalForm({ querySelector: selector => selector === '[data-simple-errors]' ? { focus() { focused = true; } } : null });
    assert.equal(focused, true);
});
