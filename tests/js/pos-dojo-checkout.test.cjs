const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pos = fs.readFileSync(path.join(__dirname, '../../public/js/pos.js'), 'utf8');
const fn = pos.slice(pos.indexOf('async function completePosDojoCheckout'), pos.indexOf('function reset_pos_form('));

async function checkout(statuses, { cancel, timeout, saveError } = {}) {
    const calls = [];
    let now = 0;
    let close;
    const modal = {
        html() { return this; },
        on(name, callback) { if (name.startsWith('hide.')) close = callback; return this; },
        off() { close = null; return this; },
        modal(action) { if (action === 'show' && cancel) close(); return this; },
        attr() { return ''; }
    };
    const $ = () => modal;
    $.ajax = async request => {
        calls.push(request);
        if (request.url.endsWith('/dojo-cancel-payment')) return { success: cancel !== 'racing' };
        if (request.url === '/pos/8') return { success: saveError ? 0 : 1 };
        const status = statuses.shift();
        if (status === 'offline') throw new Error('disconnected');
        return { success: 1, status };
    };
    const context = { $, base_path: '/public', Date: { now: () => now },
        setTimeout(cb) { now += timeout ? 121000 : 1500; cb(); } };
    vm.runInNewContext(fn, context);
    const result = await context.completePosDojoCheckout({
        dojo_checkout: 'token', modal: { payment_intent_id: 'pi', terminal_session_id: 'ts', modal_content: '' }
    }, '/pos/8', '_method=PUT&status=final&contact_id=6');
    return { calls, result };
}

test('decline, cancellation, expiry and timeout never submit the sale', async () => {
    for (const status of ['Canceled', 'Declined', 'Expired', 'SignatureVerificationRejected', 'Failed']) {
        const { calls, result } = await checkout([status]);
        assert.equal(result.success, 0);
        assert.equal(calls.length, 1);
        assert.equal(calls[0].data.dojo_checkout, 'token');
    }
    for (const options of [{ cancel: true }, { timeout: true }]) {
        const { calls, result } = await checkout([], options);
        assert.equal(result.success, 0);
        assert.deepEqual(calls.map(c => c.url), ['/public/dojo-cancel-payment']);
    }
});

test('only confirmed capture replays the original form once, including after a transient error', async () => {
    for (const options of [{}, { cancel: 'racing' }]) {
        const { calls, result } = await checkout(options.cancel ? ['Captured'] : ['offline', 'Pending', 'Captured'], options);
        assert.equal(result.success, 1);
        const saves = calls.filter(c => c.url === '/pos/8');
        assert.equal(saves.length, 1);
        assert.equal(saves[0].data, '_method=PUT&status=final&contact_id=6&dojo_checkout=token&pos_save_and_print=1');
    }
});

test('a failed save after capture warns the cashier and does not retry the charge', async () => {
    const { calls, result } = await checkout(['Captured'], { saveError: true });
    assert.equal(result.success, 0);
    assert.match(result.msg, /captured.*reference pi/);
    assert.equal(calls.length, 2);
});
