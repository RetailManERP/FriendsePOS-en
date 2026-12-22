const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const source = fs.readFileSync(require('node:path').join(__dirname, '../../public/js/pos.js'), 'utf8');
function harness() {
    const requests = [];
    const context = {
        pos_product_search_request: null, pos_server_search_timer: null, pos_search_box_speed: 300,
        window: {}, scanGeneration: 0, ignoreEmptyResponse: false, scalePrefix: '',
    };
    context.$ = () => ({ length: 1, val: () => '1', each() {} });
    context.$.getJSON = (url, data, response) => {
        let failed;
        const xhr = {
            url, data, aborted: false,
            abort() { this.aborted = true; failed(); },
            fail(fn) { failed = fn; return this; },
            reject() { failed(); },
            resolve: response,
        };
        requests.push(xhr);
        return xhr;
    };
    const start = source.indexOf('source: function (request, response)', source.indexOf('var pos_product_search_request'));
    const end = source.indexOf('minLength: 2', start);
    const fn = source.slice(start + 'source: '.length, end).trim().replace(/,$/, '');
    vm.createContext(context);
    vm.runInContext('var search = ' + fn, context);
    return { context, requests };
}
test('new product search cancels the preceding request and settles its callback', () => {
    const h = harness();
    let settled = 0;
    h.context.search({ term: 'sw' }, rows => { assert.equal(rows.length, 0); settled++; });
    let result;
    h.context.search({ term: 'sweet' }, rows => { result = rows; });
    assert.equal(h.requests[0].aborted, true);
    assert.equal(settled, 1);
    assert.equal(h.requests[1].data.term, 'sweet');
    h.requests[1].resolve([{ variation_id: 5 }]);
    assert.equal(result[0].variation_id, 5);
});
test('failed product search settles autocomplete instead of leaving it pending', () => {
    const h = harness();
    let settled = 0;
    h.context.search({ term: 'sweet' }, rows => { assert.equal(rows.length, 0); settled++; });
    h.requests[0].reject();
    assert.equal(settled, 1);
});

test('a late search after a scan warning settles without returning an item or another warning', () => {
    const { context, requests } = harness();
    let result;
    context.search({ term: '123' }, rows => {
        result = rows;
        assert.equal(context.ignoreEmptyResponse, true);
    });
    context.scanGeneration++;
    requests[0].resolve([{ variation_id: 5 }]);
    assert.equal(result.length, 0);
    assert.equal(context.ignoreEmptyResponse, false);
});

test('a missing SKU discards queued scans and requires OK before the next scan', async () => {
    const button = {};
    const dialog = new EventTarget();
    dialog.querySelector = () => button;
    dialog.showModal = () => { dialog.open = true; };
    dialog.close = () => { dialog.open = false; };
    const window = new EventTarget();
    const requests = [];
    const added = [];
    let focused;
    let keypress;
    const sku = {
        length: 1,
        on(type, fn) { if (type === 'keypress') keypress = fn; },
        val() { return this.value; },
        focus() { focused = this; },
    };
    function $(selector) {
        if (selector === '#search_product_sku' || selector === sku) return sku;
        return { length: 0, on() { return this; }, text() {}, val: () => '', autocomplete() {} };
    }
    $.getJSON = (url, { term }) => new Promise(resolve => requests.push({ term, resolve }));
    const start = source.indexOf('const scanDialog =');
    const end = source.indexOf('//Update line total and check for quantity', start);
    vm.runInNewContext(source.slice(start, end), {
        $, window, document: { getElementById: () => dialog }, LANG: { no_products_found: 'Missing' },
        is_sell_return_negative_qty_allowed: () => false, pos_product_row: id => added.push(id),
    });
    function scan(value) {
        sku.value = value;
        keypress.call(sku, { which: 13, preventDefault() {} });
    }
    scan('missing');
    scan('queued');
    requests[0].resolve(null);
    await new Promise(setImmediate);
    assert.equal(dialog.open, true);
    assert.equal(button.textContent, 'OK');
    assert.equal(dialog.dispatchEvent(new Event('cancel', { cancelable: true })), false);
    for (const type of ['keydown', 'keypress', 'keyup', 'paste', 'beforeinput']) {
        assert.equal(window.dispatchEvent(new Event(type, { cancelable: true })), false);
    }
    scan('while-blocked');
    assert.equal(requests.length, 1);
    button.onclick();
    assert.equal(dialog.open, false);
    assert.equal(focused, sku);
    assert.equal(window.dispatchEvent(new Event('keydown', { cancelable: true })), true);
    scan('valid');
    assert.equal(requests[1].term, 'valid');
    requests[1].resolve({ enable_stock: 0, variation_id: 17 });
    await new Promise(setImmediate);
    assert.deepEqual(added, [17]);
});
