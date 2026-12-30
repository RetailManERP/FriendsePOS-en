const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/app.js'), 'utf8');
const context = {
    $: row => row,
    __read_number: field => Number(field.val()),
    __number_uf: Number,
    __write_number: (field, value) => field.val(String(value)),
};
vm.runInNewContext(
    source.slice(source.indexOf('function canSaveContactPayment('), source.indexOf('function lockContactPaymentButtons(')) +
    source.slice(source.indexOf('function setContactPaymentInvoices('), source.indexOf('function refreshCustomerReceiptInvoices(')),
    context
);

function check(rows, { amount = '0.00', reload = false, locked = false, type = 'sell' } = {}) {
    const fields = {
        '#amount': amount, '#method': 'cash', '[name=due_payment_type]': type, '[name=is_reverse]': '0',
    };
    let loading = reload;
    let disabled = true;
    const form = {
        data: key => key === 'receipt-invoices-loading' ? loading : locked,
        removeData: () => { loading = false; },
        find(selector) {
            if (selector === '#save_btn, #save_and_print_btn') {
                return { prop(name, value) { assert.equal(name, 'disabled'); disabled = value; } };
            }
            if (selector === '#contact_type_due_location') return { html() {} };
            if (selector === '#invoice_total_due') return { attr: () => '0' };
            if (selector === '.due_invoices') {
                return { each(fn) {
                    for (const [type, value, due = value] of rows) {
                        const row = { data: key => key === 'invoice-type' ? type : false, val: () => value, defaultValue: due };
                        if (fn.call(row) === false) break;
                    }
                } };
            }
            return { val: value => value === undefined ? fields[selector] : (fields[selector] = value) };
        },
    };
    context.updateContactPaymentButtons(form);
    if (reload) {
        assert.ok(disabled);
        context.setContactPaymentInvoices(form, '');
    }
    return !disabled;
}

test('Save and Save and print allow matching sale returns on open and after reload', () => {
    const rows = [['sell', 100], ['sell_return', -100]];
    assert.ok(check(rows));
    assert.ok(check(rows, { amount: '50', reload: true }));
    assert.ok(check([['sell', 0.30], ['sell_return', -0.10], ['sell_return', -0.20]]));
    assert.ok(check([['sell', 50]], { amount: '50' }));
    assert.ok(!check(rows, { locked: true }));
});

test('supplier payments accept only balanced purchases and purchase returns', () => {
    const type = 'purchase';
    assert.ok(check([['purchase', 100], ['purchase_return', -100]], { type }));
    assert.ok(check([['purchase', 100], ['purchase_return', -60], ['purchase_return', -40]], { type, reload: true }));
    assert.ok(!check([['purchase', 100], ['purchase_return', -99]], { type }));
    assert.ok(!check([['purchase', 100], ['sell_return', -100]], { type }));
});

test('zero amount requires both signs and cannot exceed the outstanding amount', () => {
    for (const rows of [[], [['sell', 0], ['sell_return', 0]], [['sell', 100]],
        [['sell', 100], ['sell_return', -99.99]], [['sell', 100], ['sell_return', -100, -90]],
        [['sell', -100], ['sell_return', 100]], [['sell', 100], ['sell', -100]]]) {
        assert.ok(!check(rows));
    }
});
