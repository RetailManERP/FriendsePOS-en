const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = name => fs.readFileSync(path.join(__dirname, '../../public/js', name), 'utf8');
const display = source('pos-customer-display.js');
const pos = source('pos.js');
const opener = pos.slice(pos.indexOf('let miniPOSWindow = null;'), pos.indexOf('var last_keydown_search_product = 0;'));
const monitor = availLeft => ({ availLeft, availTop: 0, availWidth: 1366, availHeight: 768 });

function popup(store = new Map()) {
    const win = {
        screen: { ...monitor(0), isExtended: true },
        screenX: 0, screenY: 0, outerWidth: 800, outerHeight: 600,
        localStorage: {
            getItem: key => store.get(key) ?? null,
            setItem: (key, value) => store.set(key, value),
        },
        setInterval: callback => { win.tick = callback; },
        clearInterval: () => { win.tick = null; },
        addEventListener: (type, callback) => { win[type] = callback; },
        moveTo: (x, y) => { win.screenX = x; win.screenY = y; },
        getScreenDetails: async () => ({ screens: [monitor(-1366), monitor(0), monitor(1366)] }),
    };
    vm.runInNewContext(display, { window: win });
    return win;
}

function dragged(x = 1600, y = 42) {
    const store = new Map();
    const win = popup(store);
    win.PosCustomerDisplay.track(5);
    win.tick();
    assert.equal(store.size, 0);
    win.moveTo(x, y);
    win.tick();
    win.pagehide();
    assert.equal(win.tick, null);
    return store;
}

test('POS opens only when enabled and preserves business size and local placement', () => {
    const win = popup(dragged());
    const calls = [];
    win.open = (...args) => calls.push(args);
    let enabled = false;
    const $ = selector => ({
        length: Number(enabled && selector === '#enable_customer_display'),
        attr: () => '5',
        val: () => selector === '#customer_display_width' ? '850' : '580',
    });
    vm.runInNewContext(opener, { window: win, $, base_path: '/app', setTimeout() {} });
    win.onload();
    assert.equal(calls.length, 0);
    enabled = true;
    win.onload();
    assert.deepEqual(calls, [['/app/pos/second-display', 'MiniPOS', 'width=850,height=580,left=1600,top=42']]);
    assert.equal(win.PosCustomerDisplay.placement(6), '');
});

test('restores a left monitor after browser clamping and saves a final drag on close', async () => {
    const store = dragged(-1220, 0);
    const win = popup(store);
    win.PosCustomerDisplay.track(5);
    await new Promise(setImmediate);
    assert.deepEqual([win.screenX, win.screenY], [-1220, 0]);
    win.tick();
    win.moveTo(1500, 10);
    win.pagehide();
    assert.equal(popup(store).PosCustomerDisplay.placement(5), ',left=1500,top=10');
});

test('closing POS saves a last-second drag before closing the popup, even without popup pagehide', async () => {
    const store = new Map();
    const cashier = popup(store);
    const child = popup(store);
    const settings = [];
    child.close = () => {
        assert.equal(child.tick, null);
        assert.equal(cashier.PosCustomerDisplay.placement(5), ',left=1600,top=38');
        child.closed = true;
        child.moveTo(0, 0);
    };
    cashier.open = (url, name, features) => {
        settings.push(features);
        return child;
    };
    const $ = () => ({ length: 1, attr: () => '5', val: () => '600' });
    vm.runInNewContext(opener, { window: cashier, $, base_path: '/app', setTimeout() {} });
    cashier.onload();
    child.PosCustomerDisplay.track(5);
    child.moveTo(1600, 38);
    cashier.pagehide();
    assert.equal(child.closed, true);
    child.pagehide(); // Late event must not replace saved coordinates with teardown values.
    cashier.onload();
    assert.equal(settings[1], 'width=600,height=600,left=1600,top=38');

    const reopened = popup(store);
    reopened.screenX = 548; // Chrome initially placed the window at the edge of screen 1.
    reopened.navigator = { permissions: { query: async () => ({ state: 'granted' }) } };
    reopened.PosCustomerDisplay.track(5, { hidden: true });
    await new Promise(setImmediate);
    assert.deepEqual([reopened.screenX, reopened.screenY], [1600, 38]);
});

test('denied permission, missing screens and disconnection preserve saved placement', async () => {
    const store = dragged();
    for (const mode of ['denied', 'missing', 'disconnected']) {
        const win = popup(store);
        if (mode === 'denied') win.getScreenDetails = async () => { throw Error('Denied'); };
        if (mode === 'missing') win.getScreenDetails = async () => ({ screens: [monitor(0), monitor(-1366)] });
        if (mode === 'disconnected') {
            win.screen.isExtended = false;
            assert.equal(win.PosCustomerDisplay.placement(5), '');
        }
        win.PosCustomerDisplay.track(5);
        await new Promise(setImmediate);
        assert.equal(win.screenX, 0);
        win.pagehide();
        assert.equal(popup(store).PosCustomerDisplay.placement(5), ',left=1600,top=42');
    }
});

test('dragging while permission is pending takes precedence over restoration', async () => {
    const win = popup(dragged());
    win.PosCustomerDisplay.track(5);
    win.moveTo(120, 10);
    await new Promise(setImmediate);
    win.tick();
    win.moveTo(-32000, -32000);
    win.pagehide();
    assert.equal(win.PosCustomerDisplay.placement(5), ',left=120,top=10');
});

test('first-time Chrome permission waits for a click, then places the clamped popup', async () => {
    const win = popup(dragged());
    const button = { hidden: true };
    const notice = { hidden: true, dataset: { prompt: 'Choose Allow' } };
    let requests = 0;
    win.navigator = { permissions: { query: async () => ({ state: 'prompt' }) } };
    win.getScreenDetails = async () => {
        requests++;
        return { screens: [monitor(0), monitor(1366)] };
    };
    win.PosCustomerDisplay.track(5, button, notice);
    await new Promise(setImmediate);
    assert.equal(requests, 0);
    assert.equal(button.hidden, false);
    assert.equal(notice.textContent, 'Choose Allow');
    assert.equal(notice.hidden, false);
    await button.onclick();
    assert.equal(requests, 1);
    assert.equal(button.hidden, true);
    assert.equal(notice.hidden, true);
    assert.deepEqual([win.screenX, win.screenY], [1600, 42]);
});

test('blocked placement explains the permission and keeps the saved screen through another close', async () => {
    const store = dragged();
    const win = popup(store);
    const button = { hidden: true };
    const notice = { hidden: true, dataset: { denied: 'Allow Window management' } };
    win.navigator = { permissions: { query: async () => ({ state: 'denied' }) } };
    win.PosCustomerDisplay.track(5, button, notice);
    await new Promise(setImmediate);
    assert.equal(button.hidden, true);
    assert.equal(notice.textContent, 'Allow Window management');
    win.PosCustomerDisplay.saveBeforeClose();
    assert.equal(win.PosCustomerDisplay.placement(5), ',left=1600,top=42');
});

test('invalid or blocked local storage does not prevent opening or dragging', () => {
    const win = popup();
    win.localStorage.getItem = () => '{"left":"1,width=1","top":0}';
    assert.equal(win.PosCustomerDisplay.placement(5), '');
    Object.defineProperty(win, 'localStorage', { get() { throw Error('Blocked'); } });
    assert.equal(win.PosCustomerDisplay.placement(5), '');
    win.PosCustomerDisplay.track(5);
    win.moveTo(1500, 20);
    win.pagehide();
});
