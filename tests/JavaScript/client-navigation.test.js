import assert from 'node:assert/strict';
import test from 'node:test';

let fixtureId = 0;

async function navigation(t, present = true, accountPresent = present, menuLabel = undefined) {
    const previousDocument = Object.getOwnPropertyDescriptor(globalThis, 'document');
    const previousWindow = Object.getOwnPropertyDescriptor(globalThis, 'window');
    const disclosure = () => {
        const attributes = new Map();
        const summary = { focused: false, setAttribute: (key, value) => attributes.set(key, value), focus() { this.focused = true; } };
        const menu = new EventTarget();
        let open = false;
        Object.defineProperty(menu, 'open', { get: () => open, set(value) {
            if (open === value) return;
            open = value;
            menu.dispatchEvent(new Event('toggle'));
        } });
        menu.querySelector = () => summary;
        menu.contains = (target) => target === summary;
        return { menu, summary, attributes };
    };
    const mobile = disclosure();
    mobile.menu.dataset = { menuLabel };
    const account = disclosure();
    const document = new EventTarget();
    document.querySelector = (selector) => selector === '[data-client-menu]'
        ? (present ? mobile.menu : null)
        : (accountPresent ? account.menu : null);
    const media = new EventTarget();
    globalThis.document = document;
    globalThis.window = { matchMedia(query) { assert.equal(query, '(min-width: 1100px)'); return media; } };
    t.after(() => {
        if (previousDocument) Object.defineProperty(globalThis, 'document', previousDocument);
        else delete globalThis.document;
        if (previousWindow) Object.defineProperty(globalThis, 'window', previousWindow);
        else delete globalThis.window;
    });
    await import(`../../resources/js/client.js?fixture=${++fixtureId}`);
    return { ...mobile, account, document, media };
}

test('client menu: opening and closing keep accessible state in sync', async (t) => {
    const { menu, attributes } = await navigation(t);
    menu.open = true;
    assert.equal(attributes.get('aria-expanded'), 'true');
    assert.equal(attributes.get('aria-label'), 'Cerrar menú del cliente');
    menu.open = false;
    assert.equal(attributes.get('aria-expanded'), 'false');
    assert.equal(attributes.get('aria-label'), 'Abrir menú del cliente');
});

test('admin menu: uses the configured accessible label', async (t) => {
    const { menu, attributes } = await navigation(t, true, true, 'administrador');
    menu.open = true;
    assert.equal(attributes.get('aria-label'), 'Cerrar menú del administrador');
    menu.open = false;
    assert.equal(attributes.get('aria-label'), 'Abrir menú del administrador');
});

test('client menu: Escape closes it and returns keyboard focus to the summary', async (t) => {
    const { menu, summary, document } = await navigation(t);
    menu.open = true;
    const event = new Event('keydown', { cancelable: true });
    Object.defineProperty(event, 'key', { value: 'Escape' });
    document.dispatchEvent(event);
    assert.equal(menu.open, false);
    assert.equal(summary.focused, true);
    assert.equal(event.defaultPrevented, true);
    const closedEvent = new Event('keydown', { cancelable: true });
    Object.defineProperty(closedEvent, 'key', { value: 'Escape' });
    document.dispatchEvent(closedEvent);
    assert.equal(closedEvent.defaultPrevented, false);
});

test('client menu: following a navigation link closes it without blocking navigation', async (t) => {
    const { menu } = await navigation(t);
    menu.open = true;
    const event = new Event('click', { cancelable: true });
    Object.defineProperty(event, 'target', { value: { closest: () => ({ href: '/cliente/perfil' }) } });
    menu.dispatchEvent(event);
    assert.equal(menu.open, false);
    assert.equal(event.defaultPrevented, false);
});

test('client menu: only outside clicks dismiss it', async (t) => {
    const { menu, summary, document } = await navigation(t);
    menu.open = true;
    const inside = new Event('click');
    Object.defineProperty(inside, 'target', { value: summary });
    document.dispatchEvent(inside);
    assert.equal(menu.open, true);
    document.dispatchEvent(new Event('click'));
    assert.equal(menu.open, false);
});

test('client menu: switching to desktop closes an open mobile menu', async (t) => {
    const { menu, media } = await navigation(t);
    menu.open = true;
    const event = new Event('change');
    Object.defineProperty(event, 'matches', { value: true });
    media.dispatchEvent(event);
    assert.equal(menu.open, false);
});

test('client menu: safely skips pages without the client menu', async (t) => {
    await navigation(t, false);
});

test('account: opens and closes with synchronized accessible state', async (t) => {
    const { account: { menu, attributes } } = await navigation(t);
    assert.equal(attributes.get('aria-expanded'), 'false');
    menu.open = true;
    assert.equal(attributes.get('aria-expanded'), 'true');
    menu.open = false;
    assert.equal(attributes.get('aria-expanded'), 'false');
    assert.equal(attributes.has('aria-label'), false);
});

test('account: Escape closes it and restores focus without affecting a closed menu', async (t) => {
    const { account: { menu, summary }, document } = await navigation(t);
    menu.open = true;
    const event = new Event('keydown', { cancelable: true });
    Object.defineProperty(event, 'key', { value: 'Escape' });
    document.dispatchEvent(event);
    assert.equal(menu.open, false);
    assert.equal(summary.focused, true);
    assert.equal(event.defaultPrevented, true);
});

test('account: outside clicks dismiss it while clicks on the account keep it open', async (t) => {
    const { account: { menu, summary }, document } = await navigation(t);
    menu.open = true;
    const event = new Event('click');
    Object.defineProperty(event, 'target', { value: summary });
    document.dispatchEvent(event);
    assert.equal(menu.open, true);
    document.dispatchEvent(new Event('click'));
    assert.equal(menu.open, false);
});

test('account: selecting the profile closes it without cancelling navigation', async (t) => {
    const { account: { menu } } = await navigation(t);
    menu.open = true;
    const event = new Event('click', { cancelable: true });
    Object.defineProperty(event, 'target', { value: { closest: () => ({ href: '/cliente/perfil' }) } });
    menu.dispatchEvent(event);
    assert.equal(menu.open, false);
    assert.equal(event.defaultPrevented, false);
});

test('account and mobile: opening either closes the other', async (t) => {
    const { menu, account } = await navigation(t);
    menu.open = true;
    account.menu.open = true;
    assert.equal(menu.open, false);
    assert.equal(account.menu.open, true);
    menu.open = true;
    assert.equal(account.menu.open, false);
    assert.equal(account.attributes.get('aria-expanded'), 'false');
    assert.equal(menu.open, true);
});

test('account and mobile: moving focus outside closes them without moving focus back', async (t) => {
    const { menu, summary, account } = await navigation(t);
    for (const disclosure of [{ menu, summary }, account]) {
        disclosure.menu.open = true;
        const inside = new Event('focusout');
        Object.defineProperty(inside, 'relatedTarget', { value: disclosure.summary });
        disclosure.menu.dispatchEvent(inside);
        assert.equal(disclosure.menu.open, true);
        disclosure.menu.dispatchEvent(new Event('focusout'));
        assert.equal(disclosure.menu.open, false);
        assert.equal(disclosure.summary.focused, false);
    }
});

test('account: logout submit keeps its default behavior', async (t) => {
    const { account: { menu } } = await navigation(t);
    menu.open = true;
    const click = new Event('click', { cancelable: true });
    Object.defineProperty(click, 'target', { value: { closest: () => null } });
    menu.dispatchEvent(click);
    const submit = new Event('submit', { cancelable: true });
    menu.dispatchEvent(submit);
    assert.equal(click.defaultPrevented, false);
    assert.equal(submit.defaultPrevented, false);
    assert.equal(menu.open, true);
});

test('account: works when the mobile menu is absent', async (t) => {
    const { account: { menu, attributes } } = await navigation(t, false, true);
    menu.open = true;
    assert.equal(attributes.get('aria-expanded'), 'true');
});
