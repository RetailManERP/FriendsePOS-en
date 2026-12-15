const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/pos.js'), 'utf8');
const handlerSource = source.slice(source.indexOf('    function getSellSubmitButtons()'),
    source.indexOf('    //REPAIR MODULE:check if repair module field'));

function setup(options = {}) {
    const messages = [], requests = [], document = {}, data = {};
    const window = {};
    const buttons = [{ id: options.button || 'submit-sell', disabled: false, data: {} }, { disabled: false, data: {} }];
    let nativeSubmits = 0;
    let saveAndPrint = 0;
    let handler;
    function collection(selector, items = []) {
        return {
            0: items[0],
            length: items.length,
            each(fn) { items.forEach(item => fn.call(item)); return this; },
            find(s) { return collection(s, s === '.product_row' ? [{}] : []); },
            val(value) {
                if (selector === '#is_save_and_print' && value !== undefined) { saveAndPrint = value; return this; }
                if (selector === 'select#status' || selector === 'input#status') return items.length ? (options.status || 'final') : undefined;
                if (selector === '#customer_id') return options.customerId === undefined ? 1 : options.customerId;
                if (selector === '#default_customer_id') return options.defaultCustomerId || '';
                return 1;
            },
            attr(key) { return key === 'id' ? items[0].id : (options.copy ? '/pos' : '/pos/123'); },
            prop(key, value) {
                if (value === undefined) return items[0]?.[key];
                items.forEach(item => item[key] = value); return this;
            },
            data(key, value) {
                if (value === undefined) return items[0]?.data[key];
                items[0].data[key] = value; return this;
            },
            removeData(key) { delete items[0].data[key]; return this; },
            on(event, selector, fn) { if (event === 'click') handler = fn; return this; },
            trigger() { nativeSubmits++; return this; },
            removeAttr() { return this; }, hide() { return this; },
        };
    }
    function $(selector) {
        if (typeof selector === 'object' && selector !== document) return collection('', [selector]);
        if (selector === '.sell_submit_action, button#submit-sell, button#save-and-print, button#save-and-new-invoice') return collection('', buttons);
        const active = options.copy ? ['input#status', 'form#add_sell_form'] : ['select#status', 'form#edit_sell_form'];
        return collection(selector, active.includes(selector) ? [{}] : []);
    }
    $.each = (object, fn) => Object.entries(object).forEach(([key, value]) => fn(key, value));
    $.isArray = Array.isArray;
    $.Event = () => ({ isDefaultPrevented: () => false });
    $.ajax = async config => {
        requests.push(config);
        if (config.method === 'GET') {
            if (options.creditError) throw options.creditError;
            config.success({ msg: options.creditMessage || null });
        } else if (options.saveError) {
            config.error(options.saveError, 'timeout');
        } else {
            config.success({ success: 1, msg: 'Saved', url: options.redirect });
        }
    };
    const form = collection('', [{ data, elements: options.fields || [] }]);
    form.valid = () => options.valid !== false;
    class FormData {
        constructor(form) { this.form = form; }
    }
    vm.runInNewContext(handlerSource, {
        $, document, sell_form: form, sell_form_validator: { focusInvalid() {} },
        base_path: 'http://localhost/workstation',
        get_out_of_stock_positive_qty_skus() {
            if (options.pageError) throw new Error('Broken row');
            return [];
        },
        __read_number: () => 100, sync_sell_line_submit_guard() {},
        serialize_form_to_nested_object: () => options.copy ? { status: options.status || 'final', is_save_and_print: saveAndPrint } : { _method: 'PUT' },
        window, FormData, setTimeout(fn) { fn(); }, console: { error() {} },
        toastr: Object.fromEntries(['error', 'warning', 'success'].map(key => [key, message => messages.push(message)])),
    });
    return { buttons, messages, requests, data, window,
        get nativeSubmits() { return nativeSubmits; },
        click: () => handler.call(buttons[0], { preventDefault() {} }) };
}

for (const [name, error, message] of [
    ['network failure', { status: 0 }, /not submitted/],
    ['expired session', { status: 419 }, /session has expired/],
    ['server failure', { status: 500 }, /not submitted/],
]) {
    test(name + ' restores Update buttons without saving', async () => {
        const state = setup({ creditError: error });
        await state.click();
        assert.equal(state.requests.length, 1);
        assert.match(state.messages[0], message);
        assert.ok(state.buttons.every(button => !button.disabled));
        assert.equal(state.data.sell_submit_locked, undefined);
    });
}

test('page exception restores Update buttons and reports the failure', async () => {
    const state = setup({ pageError: true });
    await state.click();
    assert.equal(state.requests.length, 0);
    assert.match(state.messages[0], /page error/);
    assert.ok(state.buttons.every(button => !button.disabled));
});

test('credit limit rejection remains enforced', async () => {
    const state = setup({ creditMessage: 'Credit limit exceeded' });
    await state.click();
    assert.equal(state.requests.length, 1);
    assert.equal(state.messages[0], 'Credit limit exceeded');
    assert.ok(state.buttons.every(button => !button.disabled));
});

test('missing customer is reported before checking credit limit', async () => {
    const state = setup({ customerId: '0' });
    await state.click();
    assert.equal(state.requests.length, 0);
    assert.equal(state.messages[0], 'Please select a customer before saving a final sale.');
    assert.ok(state.buttons.every(button => !button.disabled));
});

test('credit limit validation error uses server message', async () => {
    const state = setup({
        creditError: {
            status: 422,
            responseJSON: { errors: { contact_id: ['The selected customer is invalid.'] } },
        },
    });
    await state.click();
    assert.equal(state.requests.length, 1);
    assert.equal(state.messages[0], 'The selected customer is invalid.');
    assert.ok(state.buttons.every(button => !button.disabled));
});

test('successful update uses application URL and prevents a duplicate click', async () => {
    const state = setup();
    await state.click();
    await state.click();
    assert.equal(state.requests.length, 2);
    assert.equal(state.requests[0].url, 'http://localhost/workstation/contacts/check-credit-limit');
    assert.equal(state.requests[0].timeout, 30000);
    assert.equal(state.requests[1].url, '/pos/123');
    assert.ok(state.buttons.every(button => button.disabled));
});

test('save timeout reports uncertain outcome and restores buttons', async () => {
    const state = setup({ saveError: { status: 0 } });
    await state.click();
    assert.match(state.messages[0], /Check the Sales List before trying again/);
    assert.ok(state.buttons.every(button => !button.disabled));
});

test('copied invoice with a hidden final status checks credit and redirects after saving', async () => {
    const redirect = 'http://localhost/workstation/sells';
    const state = setup({ copy: true, redirect });
    await state.click();
    assert.deepEqual(state.requests.map(request => request.method), ['GET', 'POST']);
    assert.equal(state.requests[1].url, '/pos');
    assert.deepEqual(JSON.parse(state.requests[1].data), { status: 'final', is_save_and_print: 0 });
    assert.equal(state.nativeSubmits, 0);
    assert.equal(state.window.location, redirect);
});

test('copied invoice with an attachment uses multipart and follows the print URL', async () => {
    const redirect = 'http://localhost/workstation/invoice/token?print_on_load=true';
    const attachment = { type: 'file', files: [{ name: 'document.pdf' }] };
    const state = setup({ copy: true, button: 'save-and-print', fields: [attachment], redirect });
    await state.click();
    assert.equal(state.requests[1].contentType, false);
    assert.equal(state.requests[1].data.form.elements[0], attachment);
    assert.equal(state.nativeSubmits, 0);
    assert.equal(state.window.location, redirect);
});

test('non-final sales still use the form submission', async () => {
    const state = setup({ status: 'quotation' });
    await state.click();
    assert.equal(state.requests.length, 0);
    assert.equal(state.nativeSubmits, 1);
});
