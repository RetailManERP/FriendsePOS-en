const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const view = fs.readFileSync(path.join(__dirname, '../../resources/views/contact/show.blade.php'), 'utf8');
function section(start, end) {
    const from = view.indexOf(start);
    const to = view.indexOf(end, from);
    assert.ok(from >= 0 && to > from);
    return view.slice(from, to);
}
const source = [
    section('function ledgerDiscount3PurchaseIds(', 'function syncLedgerDiscount3EditSelection('),
    section("$(document).on('submit', 'form#add_discount3_form", "$(document).on('click', 'button#view_ledger_discounts3_modal"),
].join('\n');

function submit(rows, options, reindex) {
    let handler, request, error;
    const document = {};
    const table = {
        find(selector) {
            assert.equal(selector, 'tbody tr[data-purchase-id]');
            return { map: callback => ({ get: () => rows.map(id => callback.call({ getAttribute: () => id })) }) };
        },
    };
    const form = {
        attr: () => '/ledger-discount3/update/42',
        data: () => false,
        find: () => ({ val: () => reindex, removeAttr() {} }),
        serializeArray: () => [
            { name: '_method', value: 'PUT' },
            { name: 'reindex_after_submit', value: reindex },
            ...options.map(value => ({ name: 'purchase_ids[]', value })),
        ],
    };
    const $ = element => element === document ? { on: (event, selector, fn) => { handler = fn; } } : element;
    $.ajax = opts => { request = opts.data; };
    vm.runInNewContext(source, {
        $, document, getLedgerDiscount3Elements: () => ({ table }),
        toastr: { error: message => { error = message; } },
    });
    handler.call(form, { preventDefault() {} });
    return { request, error };
}

test('edit submits the displayed invoices exactly once while the picker loads or has stale values', () => {
    for (const flag of ['0', '1']) {
        for (const options of [[], [''], ['12', '13'], ['12', '99']]) {
            const { request } = submit(['12', '13'], options, flag);
            const params = new URLSearchParams(request.map(field => [field.name, field.value]));
            assert.deepEqual(params.getAll('purchase_ids[]'), ['12', '13']);
            assert.equal(params.get('_method'), 'PUT');
            assert.equal(params.get('reindex_after_submit'), flag);
        }
    }
});

test('removing the last invoice prevents submission even with a stale selection', () => {
    const { request, error } = submit([], ['12'], '1');
    assert.equal(request, undefined);
    assert.equal(error, 'Select at least one invoice.');
});
