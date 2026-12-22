const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const pos = fs.readFileSync(path.join(__dirname, '../../public/js/pos.js'), 'utf8');
const functions = pos.slice(pos.indexOf('function apply_customer_tax_mode'), pos.indexOf('function prompt_required_pos_customer'))
    + pos.slice(pos.indexOf('function pos_each_row('), pos.indexOf('function update_inline_profit_percentage'));

function till(initial, selected) {
    let checked = false;
    const checkbox = {
        attr: () => initial,
        prop(key, value) {
            if (value !== undefined) checked = value;
            return checked;
        },
    };
    const context = {
        $: selector => selector.includes('option:selected') ? { attr: () => selected } : checkbox,
        checked: () => checked,
        calculate_discounted_unit_price: row => row.price,
        calculate_discount: () => 0,
        __calculate_amount: (_, rate, price) => rate * price / 100,
        __currency_decimal_separator: '.',
        __currency_trans_from_en: value => value,
        __read_number: input => input.val(),
        __write_number: (input, value) => input.val(value),
        update_pos_line_subtotal_text() {}, update_inline_profit_percentage() {}, validate_inline_discount_field() {},
    };
    vm.runInNewContext(functions, context);
    return context;
}

function line(till, taxType, price, quantity = 1) {
    const fields = { 'input.item_tax_type': taxType, 'input.pos_quantity': quantity };
    const row = {
        price,
        find(key) {
            return {
                find() { return this; },
                data: name => name === 'rate' ? 20 : 'percentage',
                text() {},
                val(value) {
                    if (value !== undefined) fields[key] = value;
                    return fields[key];
                },
            };
        },
    };
    till.pos_each_row(row);
    return fields;
}

test('a non-inclusive walk-in customer cannot turn off the POS location setting', () => {
    const pos = till('1');
    pos.apply_customer_tax_mode('0');
    const result = line(pos, 'none', 1.89);
    assert.equal(result['input.pos_line_total'], 1.89);
    assert.ok(Math.abs(Number(result['input.item_tax']) - 0.315) < 1e-8);
    assert.equal(line(pos, 'none', 1.89, 2)['input.pos_line_total'], 3.78);
    assert.equal(line(pos, 'exclusive', 10)['input.pos_line_total'], 12);
});

test('selected branch overrides initial branch and explicit inclusive items keep their price', () => {
    const pos = till('1', '0');
    pos.apply_customer_tax_mode(0);
    assert.equal(line(pos, 'none', 10)['input.pos_line_total'], 12);
    assert.equal(line(pos, 'inclusive', 10)['input.pos_line_total'], 10);
    pos.apply_customer_tax_mode(1);
    assert.equal(pos.checked(), true);
    const other = till('0', '1');
    other.apply_customer_tax_mode(null);
    assert.equal(other.checked(), true);
});

test('forms without the new POS flag retain their previous tax mode handling', () => {
    const edit = till(undefined, '1');
    edit.apply_customer_tax_mode(0);
    assert.equal(edit.checked(), false);
    edit.apply_customer_tax_mode('1');
    assert.equal(edit.checked(), true);
});
