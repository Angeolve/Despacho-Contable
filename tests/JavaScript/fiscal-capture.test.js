import assert from 'node:assert/strict';
import test from 'node:test';

let fixture = 0;

async function setup(t, present = true) {
    const previous = Object.getOwnPropertyDescriptor(globalThis, 'document');
    const amount = { value: '0.00', disabled: false };
    let state;
    const group = { querySelector(selector) { return selector === '[data-fiscal-amount]' ? amount : state === undefined ? null : { value: state }; } };
    const warning = { hidden: true };
    const errors = { focused: false, focus() { this.focused = true; } };
    const form = new EventTarget();
    form.querySelectorAll = selector => selector === '[data-fiscal-amount-group]' ? [group] : [];
    form.querySelector = selector => selector === '[data-fiscal-scope-warning]' ? warning : null;
    globalThis.document = { querySelector(selector) { return selector === '[data-fiscal-form]' ? (present ? form : null) : errors; } };
    t.after(() => {
        if (previous) Object.defineProperty(globalThis, 'document', previous);
        else delete globalThis.document;
    });
    await import(`../../resources/js/fiscal-capture.js?fixture=${++fixture}`);
    const change = target => {
        const event = new Event('change');
        Object.defineProperty(event, 'target', { value: target });
        form.dispatchEvent(event);
    };
    return { amount, warning, errors, form, setState(value) { state = value; change({ name: 'isr_state', value }); }, change };
}

test('fiscal form: unknown, unanswered and non-applicable amounts are excluded from submission; known zero is preserved', async t => {
    const { amount, setState } = await setup(t);
    assert.equal(amount.disabled, true);
    setState('known');
    assert.equal(amount.disabled, false);
    assert.equal(amount.value, '0.00');
    setState('unknown');
    assert.equal(amount.disabled, true);
    setState('not_applicable');
    assert.equal(amount.disabled, true);
    setState('known');
    assert.equal(amount.disabled, false);
    assert.equal(amount.value, '0.00');
});

test('fiscal form: changing scope displays professional-attention guidance without enabling a calculation', async t => {
    const { warning, change } = await setup(t);
    change({ name: 'scope_confirmed', value: '0' });
    assert.equal(warning.hidden, false);
    change({ name: 'scope_confirmed', value: '1' });
    assert.equal(warning.hidden, true);
});

test('fiscal form: validation summary receives focus', async t => {
    const { errors } = await setup(t);
    assert.equal(errors.focused, true);
});

test('fiscal form: leaves ordinary submit behavior intact', async t => {
    const { form } = await setup(t);
    const event = new Event('submit', { cancelable: true });
    form.dispatchEvent(event);
    assert.equal(event.defaultPrevented, false);
});

test('fiscal form: safely skips ordinary pages without a fiscal form', async t => {
    await setup(t, false);
});
