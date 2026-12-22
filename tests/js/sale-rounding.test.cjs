const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const Decimal = require('../../resources/plugins/decimal.min.js');

function loadFunction(file, name) {
    const source = fs.readFileSync(__dirname + '/../../public/js/' + file, 'utf8');
    const start = source.indexOf('function ' + name + '(');
    assert.ok(start >= 0);
    return source.slice(start, source.indexOf('\n}', start) + 2);
}

const roundSource = loadFunction('functions.js', '__round');
const round = vm.runInNewContext(roundSource + '\n__round', { Decimal });

test('all sale rounding increments handle exact multiples, halfway values and signed adjustments', () => {
    for (const cents of [5, 10, 25, 50, 100, 1000, 10000]) {
        const step = cents / 100;
        for (const method of ['', 'nearest', 'up', 'down']) {
            const original = 2.5 * step;
            const expected = method === '' ? original : (method === 'down' ? 2 : 3) * cents / 100;
            const result = round(original, step, method);
            assert.equal(result.number, expected);
            assert.equal(result.diff, method === '' ? 0 : (method === 'down' ? -1 : 1) * cents / 200);
            assert.equal(round(step, step, method).diff, 0);
        }
    }
});

test('floating point boundaries, negative totals and older forms', () => {
    assert.equal(round(0.1 + 0.2, 0.1, 'up').number, 0.3);
    assert.equal(round(0.3 - 0.1, 0.1, 'down').number, 0.2);
    assert.equal(round(-12.13, 0.25, 'up').number, -12);
    assert.equal(round(-12.13, 0.25, 'down').number, -12.25);
    assert.equal(round(12.49, 5).number, 10);
    assert.equal(round(12.50, 5).number, 15);
    assert.equal(round(14.99, -5).number, 10);
    assert.equal(round(12.34, 0).number, 12.34);
});

test('switching locations replaces the rule and clears the prior round-off', () => {
    const state = {};
    const $ = selector => ({
        attr(key, value) { state[key] = value; return this; },
        val(value) { state[selector] = value; },
        text(value) { state[selector] = value; },
        prop(key, value) { state[key] = value; }
    });
    const apply = vm.runInNewContext(loadFunction('pos.js', 'apply_location_rounding') +
        '\napply_location_rounding', { $ });
    apply({ attr: key => key === 'data-rounding-method' ? 'down' : '0.50' });
    assert.equal(state['data-method'], 'down');
    assert.equal(state['#amount_rounding_method'], '0.50');
    assert.equal(state.hidden, false);
    state['#round_off_amount'] = -0.32;
    apply({ attr: () => '' });
    assert.equal(state['#amount_rounding_method'], '');
    assert.equal(state['#round_off_amount'], 0);
    assert.equal(state.hidden, true);
});

test('billing applies rounding after discount, tax and shipping and writes the signed difference', () => {
    const values = {};
    const $ = selector => ({
        length: 0,
        val(value) {
            if (selector === '#amount_rounding_method') return '0.25';
            if (value !== undefined) values[selector] = value;
            return values[selector];
        },
        attr: key => key === 'data-method' ? 'up' : undefined,
        first() { return this; },
        each(cb) { cb.call(selector); },
        text() {}, trigger() {},
        selector
    });
    const ctx = {
        $, Decimal, document: {}, pos_discount: () => 1, pos_order_tax: () => 2,
        __read_number: el => el.selector === 'input#shipping_charges' ? 0.13 : 0,
        __write_number: (el, val) => { values[el.selector] = val; },
        __currency_trans_from_en: n => n,
        update_total_receivable_with_previous() {}, calculate_balance_due() {}
    };
    vm.runInNewContext(roundSource + '\n' + loadFunction('pos.js', 'calculate_billing_details') +
        '\ncalculate_billing_details(10);', ctx);
    assert.equal(values['input#round_off_amount'], 0.12);
    assert.equal(values['input[id="final_total_input"]'], 11.25);
    assert.equal(values['.payment-amount'], 11.25);
});
