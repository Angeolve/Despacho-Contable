import assert from 'node:assert/strict';
import test from 'node:test';

let sequence = 0;

async function fixture(t, action = 'deactivate') {
    const previousDocument = Object.getOwnPropertyDescriptor(globalThis, 'document');
    const type = new EventTarget(); type.value = 'individual';
    const priceType = new EventTarget(); priceType.value = 'fixed';
    const packageInputs = [{ disabled: false }];
    const fixedInputs = [{ disabled: false }];
    const packageSection = { hidden: false, querySelectorAll: () => packageInputs };
    const fixedSection = { hidden: false, querySelectorAll: () => fixedInputs };
    const catalogForm = {
        querySelector: selector => selector === '[data-catalog-type]' ? type : priceType,
        querySelectorAll: selector => selector === '[data-catalog-package]' ? [packageSection] : [fixedSection],
    };
    const classes = new Set();
    const classList = { add: name => classes.add(name), remove: name => classes.delete(name), toggle: (name, enabled) => enabled ? classes.add(name) : classes.delete(name), contains: name => classes.has(name) };
    const document = { activeElement: null, body: { classList: { add() {}, remove() {} } } };
    const focusable = () => Object.assign(new EventTarget(), { focus() { document.activeElement = this; } });
    const opener = focusable();
    const cancel = focusable();
    const accept = focusable();
    const dialog = new EventTarget();
    const title = { textContent: '' };
    const description = { textContent: '' };
    const lock = { hidden: false };
    const shield = { hidden: true };
    const elements = {
        '[role="dialog"]': dialog, '#catalog-modal-title': title, '#catalog-modal-description': description,
        '[data-catalog-lock]': lock, '[data-catalog-shield]': shield,
        '[data-catalog-cancel]': cancel, '[data-catalog-accept]': accept,
    };
    const modal = { hidden: true, classList, querySelector: selector => elements[selector] };
    let submitted = 0;
    const stateForm = new EventTarget();
    stateForm.dataset = { catalogName: 'Servicio de prueba', catalogAction: action };
    stateForm.querySelector = () => opener;
    stateForm.requestSubmit = () => {
        const event = new Event('submit', { cancelable: true });
        stateForm.dispatchEvent(event);
        if (!event.defaultPrevented) submitted++;
    };
    document.querySelector = selector => selector === '[data-catalog-form]' ? catalogForm : selector === '[data-catalog-modal]' ? modal : null;
    document.querySelectorAll = selector => selector === '[data-catalog-confirm]' ? [stateForm] : [];
    globalThis.document = document;
    t.after(() => {
        if (previousDocument) Object.defineProperty(globalThis, 'document', previousDocument); else delete globalThis.document;
    });
    await import(`../../resources/js/admin-catalog.js?fixture=${++sequence}`);
    const key = (name, shiftKey = false) => {
        const event = new Event('keydown', { cancelable: true });
        Object.defineProperties(event, { key: { value: name }, shiftKey: { value: shiftKey } });
        dialog.dispatchEvent(event);
    };
    return { type, priceType, packageSection, fixedSection, packageInputs, fixedInputs, stateForm, modal, title, description, lock, shield, cancel, accept, opener, document, key, submitted: () => submitted };
}

test('catalog form shows relevant package and fixed-price controls', async t => {
    const state = await fixture(t);
    assert.equal(state.packageSection.hidden, true);
    assert.ok(state.packageInputs.every(input => input.disabled));
    state.type.value = 'package'; state.type.dispatchEvent(new Event('change'));
    assert.equal(state.packageSection.hidden, false);
    state.priceType.value = 'quote'; state.priceType.dispatchEvent(new Event('change'));
    assert.equal(state.fixedSection.hidden, true);
    assert.ok(state.fixedInputs.every(input => input.disabled));
});

test('cancel leaves the publication unchanged and restores focus', async t => {
    const state = await fixture(t);
    state.stateForm.requestSubmit();
    assert.equal(state.submitted(), 0);
    assert.equal(state.modal.hidden, false);
    assert.equal(state.document.activeElement, state.cancel);
    assert.equal(state.title.textContent, 'Desactivar publicación');
    assert.match(state.description.textContent, /Servicio de prueba/);
    state.cancel.dispatchEvent(new Event('click'));
    assert.equal(state.modal.hidden, true);
    assert.equal(state.submitted(), 0);
    assert.equal(state.document.activeElement, state.opener);
});

test('activation submits only after confirmation', async t => {
    const state = await fixture(t, 'activate');
    state.stateForm.requestSubmit();
    assert.equal(state.title.textContent, 'Activar publicación');
    assert.equal(state.modal.classList.contains('catalog-modal-activate'), true);
    assert.equal(state.lock.hidden, true);
    assert.equal(state.shield.hidden, false);
    assert.equal(state.submitted(), 0);
    state.accept.dispatchEvent(new Event('click'));
    assert.equal(state.modal.hidden, true);
    assert.equal(state.submitted(), 1);
});

test('Escape cancels and Tab stays inside the dialog', async t => {
    const state = await fixture(t);
    state.stateForm.requestSubmit();
    state.key('Tab', true);
    assert.equal(state.document.activeElement, state.accept);
    state.key('Tab');
    assert.equal(state.document.activeElement, state.cancel);
    state.key('Escape');
    assert.equal(state.modal.hidden, true);
    assert.equal(state.document.activeElement, state.opener);
    assert.equal(state.submitted(), 0);
});
