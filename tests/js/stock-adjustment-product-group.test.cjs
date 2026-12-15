const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/js/stock_adjustment.js'), 'utf8');

function setup({ existing = [], getVariations = () => [], getRow } = {}) {
    const groupRequests = [];
    const rowRequests = [];
    const appended = [];
    const messages = [];
    let rowIndex = existing.length;
    let totalUpdates = 0;

    function $(selector) {
        if (typeof selector === 'object') return selector;
        switch (selector) {
            case 'select#location_id': return { val: () => '3' };
            case 'select#adjustment_type': return { val: () => 'stock_take' };
            case '#product_row_index': return { val(value) {
                if (value === undefined) return rowIndex;
                rowIndex = value;
            } };
            case 'table#stock_adjustment_product_table tbody': return {
                find() { return { each(fn) { existing.forEach(id => fn.call({ value: String(id) })); } }; },
                append(html) { appended.push(html); },
            };
        }
        throw new Error(`Unexpected selector ${selector}`);
    }
    $.getJSON = async (url, data) => {
        groupRequests.push({ url, ...data });
        return getVariations();
    };
    $.ajax = async ({ data }) => {
        rowRequests.push({ ...data });
        return getRow ? getRow(data) : `<tr>${data.variation_id}</tr>`;
    };

    const sandbox = vm.createContext({
        $, toastr: { error: msg => messages.push(msg), warning: msg => messages.push(msg) },
        LANG: { something_went_wrong: 'Request failed', no_products_found: 'No products found' },
        update_table_total() { totalUpdates++; },
        update_table_sr_number() {},
    });
    vm.runInContext(source.slice(0, source.indexOf('$(document).ready(')), sandbox);
    vm.runInContext(source.slice(source.indexOf('function stock_adjustment_product_row('), source.indexOf('var ascending = true;')), sandbox);
    const selectStart = source.indexOf('select: function (event, ui)');
    const selectEnd = source.indexOf('\n                },', selectStart);
    const select = vm.runInContext('(' + source.slice(selectStart, selectEnd).replace('select: ', '') + '\n})', sandbox);

    return {
        groupRequests, rowRequests, appended, messages,
        get totalUpdates() { return totalUpdates; },
        select(item) { return select.call({ val() {} }, null, { item }); },
        group: sandbox.stock_adjustment_product_group,
        changeContext() {
            vm.runInContext('stockAdjustmentRowContext = { pendingVariations: new Set(), pendingGroups: new Set() }', sandbox);
        },
    };
}

test('Group (All) uses the complete server list and keeps a previously entered variation', async () => {
    const state = setup({ existing: [7], getVariations: () => [7, 8, 9, 9] });
    assert.equal(state.select({ product_id: 33, variation_id: 0, variations: [7, 8] }), false);
    await new Promise(resolve => setImmediate(resolve));

    assert.deepEqual(state.groupRequests, [{ url: '/stock-adjustments/product-group-variations', product_id: 33, location_id: '3' }]);
    assert.deepEqual(state.rowRequests, [
        { row_index: 1, variation_id: '8', location_id: '3', adjustment_type: 'stock_take' },
        { row_index: 2, variation_id: '9', location_id: '3', adjustment_type: 'stock_take' },
    ]);
    assert.deepEqual(state.appended, ['<tr>8</tr><tr>9</tr>']);
    assert.equal(state.totalUpdates, 1);
});

test('a single variation still uses the normal adjustment row request', async () => {
    const state = setup();
    state.select({ product_id: 33, variation_id: 8, variations: [] });
    await new Promise(resolve => setImmediate(resolve));

    assert.equal(state.groupRequests.length, 0);
    assert.deepEqual(state.appended, ['<tr>8</tr>']);
});

test('a failed row leaves the group unadded and allows it to be retried', async () => {
    let fail = true;
    const state = setup({ getVariations: () => [7, 8], getRow: ({ variation_id }) => {
        if (fail && variation_id === '8') throw new Error('Request failed');
        return `<tr>${variation_id}</tr>`;
    } });

    await state.group(33);
    assert.deepEqual(state.appended, []);
    assert.deepEqual(state.messages, ['Request failed']);

    fail = false;
    await state.group(33);
    assert.deepEqual(state.appended, ['<tr>7</tr><tr>8</tr>']);
});

test('a pending group is requested once and its rows are discarded after a context change', async () => {
    let resolveRow;
    const state = setup({ getVariations: () => [7], getRow: () => new Promise(resolve => { resolveRow = resolve; }) });
    const loading = state.group(33);
    await state.group(33);
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(state.groupRequests.length, 1);
    assert.equal(state.rowRequests.length, 1);

    state.changeContext();
    resolveRow('<tr>7</tr>');
    await loading;
    assert.deepEqual(state.appended, []);
});
