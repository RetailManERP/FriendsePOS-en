const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/pos.js'), 'utf8').replace(/\r\n/g, '\n');
const start = source.indexOf('function refresh_pos_menu_profit(');
const refresh = source.slice(start, source.indexOf('\n}\n', start) + 2);

function menuProfit(rows) {
    let result;
    const display = { length: 1, text: value => { result = value; } };
    function $(selector) {
        if (selector === '#pos_total_profit_display') return display;
        if (selector === 'table#pos_table tbody tr.product_row') {
            return { each: callback => rows.every(row => callback.call(row) !== false) };
        }
        return {
            find: key => ({
                val: () => selector[key.slice(6)],
                data: name => selector[name],
            }),
        };
    }
    vm.runInNewContext(refresh + '\nrefresh_pos_menu_profit()', {
        $,
        __read_number: input => Number((input.val() || '0').replaceAll(',', '')),
        __currency_trans_from_en: value => value.toFixed(2),
    });
    return result;
}

test('POS sidebar excludes GST and deducts the tax-exclusive purchase cost', () => {
    const line = { pos_quantity: '1', pos_unit_price_inc_tax: '6,250.00', item_tax: '953.40', pos_profit_cost: '3474.6000' };
    assert.equal(menuProfit([line]), '1822.00');
    assert.equal(menuProfit([{ ...line, pos_quantity: '2', unitTax: 953.4 }]), '3644.00');
    assert.equal(menuProfit([{ ...line, pos_quantity: '-1' }]), '-1822.00');
});

test('discounted sale price, packs and free units contribute once across rows', () => {
    const pack = { pos_quantity: '1.5', base_unit_multiplier: '4', pos_profit_cost: '10',
        pos_unit_price_inc_tax: '59', item_tax: '9', foc_quantity: '1', foc_base_unit_multiplier: '2' };
    const item = { pos_quantity: '2', pos_profit_cost: '6', pos_unit_price_inc_tax: '10', item_tax: '0' };
    assert.equal(menuProfit([pack]), '-5.00');
    assert.equal(menuProfit([pack, item]), '3.00');
});

test('missing costs do not report revenue as profit, and zero cost is valid', () => {
    const item = { pos_quantity: '1', pos_unit_price_inc_tax: '50', item_tax: '0' };
    assert.equal(menuProfit([item, item]), '—');
    assert.equal(menuProfit([{ ...item, pos_profit_cost: '0' }]), '50.00');
    assert.equal(menuProfit([]), '0.00');
});
