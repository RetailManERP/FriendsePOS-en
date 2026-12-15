const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '../..', file), 'utf8');

test('the required customer dialog stays in the sale form outside the layout hidden by Big Buttons', () => {
    const page = read('resources/views/sale_pos/create.blade.php');
    const layout = page.indexOf('<div class="row mb-12 pos-create-layout');
    const prompt = page.indexOf("@include('sale_pos.partials.select_customer_modal')");
    assert.ok(layout > page.indexOf('Form::open') && prompt > layout && prompt < page.indexOf('Form::close'));
    const beforePrompt = page.slice(layout, prompt);
    assert.equal((beforePrompt.match(/<div\b/g) || []).length, (beforePrompt.match(/<\/div>/g) || []).length);
    assert.match(beforePrompt, /require_customer_always/);
    assert.match(beforePrompt, /id="require_customer_id" name="contact_id"/);
    assert.doesNotMatch(read('resources/views/sale_pos/partials/pos_form.blade.php'), /select_customer_modal/);
});

test('each required sale prompts for a new customer even without a default customer', () => {
    const pos = read('public/js/pos.js');
    const code = pos.slice(pos.indexOf('function prompt_required_pos_customer'), pos.indexOf('function set_default_supplier'));
    let enabled = true;
    let defaultId = '1';
    const events = [];
    const context = {
        get_location_default_customer_setting: () => defaultId,
        __currency_trans_from_en() {}, update_sell_advance_payment_options() {}, fbr_statl_status() {},
        $(selector) {
            return {
                length: Number(enabled && selector === '#require_customer_always'),
                val(value) {
                    if (!arguments.length) return '';
                    if (selector.includes('#require_customer_id')) events.push(['reset', value]);
                    return this;
                },
                empty() {}, text() {}, trigger(type) { if (type === 'focus') events.push(['focus', selector]); },
                one(type, fn) { this.shown = fn; return this; },
                modal(action) { events.push([action, selector]); this.shown(); },
            };
        },
    };
    vm.runInNewContext(code, context);
    for (defaultId of ['1', '0']) {
        context.require_customer_always = true;
        context.set_default_customer();
        assert.equal(context.require_customer_always, false);
        assert.deepEqual(events.splice(0), [
            ['reset', ''], ['show', '#require_customer_modal'], ['focus', '#require_customer'],
        ]);
    }
    enabled = false;
    context.set_default_customer();
    assert.deepEqual(events, []);
});

test('customer search offers both matching businesses and submits the chosen customer', () => {
    const pos = read('public/js/pos.js');
    const start = pos.lastIndexOf('$(function () {', pos.indexOf("const input = $('#require_customer');"));
    const buttons = [];
    const handlers = {};
    let selected;
    let query;
    const input = {
        length: 1, val: () => '  market  ',
        on(type, handler) { handlers[type] = handler; return this; },
    };
    const results = { empty() { buttons.length = 0; }, on() {}, children: () => buttons };
    const select = {
        find() { return this; }, filter() { return this; }, remove() {}, append() { return this; },
        prop() { return this; }, trigger() { return this; },
    };
    const fields = {
        '#require_customer': input, '#require_customer_results': results,
        '#require_customer_modal': { on() {}, one() { return this; }, modal() {} },
        '#require_customer_status': { empty() {} }, '#location_id': { val: () => '8' },
        '#require_customer_id': { val: id => { selected = id; } }, 'select#customer_id': select,
    };
    function $(selector) {
        if (typeof selector === 'function') return selector();
        if (fields[selector]) return fields[selector];
        return {
            label: '',
            text(value) { this.label = value; return this; },
            on(type, handler) { this[type] = handler; return this; },
            appendTo(parent) {
                if (parent === results) buttons.push(this);
                else parent.label += this.label;
            },
        };
    }
    $.getJSON = (url, data) => {
        query = data;
        return {
            done(fn) {
                fn([1, 2].map(id => ({ id, supplier_business_name: 'Market ' + id, text: 'Sam', exact_code: 0 })));
                return this;
            },
            fail() { return this; }, abort() {},
        };
    };
    vm.runInNewContext(pos.slice(start, pos.indexOf('function get_draft_auto_save_url', start)), {
        $, require_customer_always: false, Option: class {}, clearTimeout() {}, setTimeout(fn) { fn(); },
    });
    handlers.input();
    assert.equal(query.q, 'market');
    assert.equal(query.location_id, '8');
    assert.equal(query.suggestions, 1);
    assert.deepEqual(buttons.map(b => b.label), ['Market 1Sam', 'Market 2Sam']);
    assert.equal(selected, undefined);
    buttons[1].click();
    assert.equal(selected, 2);
});
