const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const read = file => fs.readFileSync(path.join(__dirname, '../..', file), 'utf8');
const panel = read('resources/views/sale_pos/partials/big_buttons_panels.blade.php');
const pos = read('public/js/pos.js');

test('editing a draft mounts Big Buttons and payment inside the edit form outside the hidden layout', () => {
    const edit = read('resources/views/sale_pos/edit.blade.php');
    const form = edit.slice(edit.indexOf('Form::open'), edit.indexOf('Form::close'));
    const panels = form.indexOf("@include('sale_pos.partials.big_buttons_panels', ['edit' => true])");
    const layout = form.indexOf('<div class="row mb-12 pos-create-layout');
    assert.ok(layout > 0 && panels > layout);
    const beforePanels = form.slice(layout, panels);
    assert.equal((beforePanels.match(/<div\b/g) || []).length, (beforePanels.match(/<\/div>/g) || []).length);
    const bigButtons = beforePanels.slice(beforePanels.lastIndexOf('@if($is_big_buttons_interface)'));
    assert.match(bigButtons, /id="pos_redirect_url"/);
    assert.match(bigButtons, /@include\('sale_pos\.partials\.payment_modal'\)/);
    assert.match(form, /@if\(!\$is_big_buttons_interface\)\s+@include\('sale_pos\.partials\.payment_modal'\)/);
});

test('Big Buttons shows the standard draft caption only for an available action', () => {
    const mount = panel.slice(panel.indexOf('var $draft ='), panel.indexOf('// Totals row.'));
    assert.match(panel, /bb-footer-draft d-none" id="bb-draft"/);
    for (const available of [false, true]) {
        let visible = false, caption;
        const proxy = {
            removeClass(name) { visible = name === 'd-none'; return this; },
            attr() { return this; },
            find() { return { text(value) { caption = value; } }; },
        };
        vm.runInNewContext(mount, {
            $(selector) {
                if (selector === '#bb-draft') return proxy;
                assert.equal(selector, '#pos-draft:not(.hide):not(:disabled)');
                return { length: Number(available), find: () => ({ text: () => ' Hold Ticket ' }) };
            },
        });
        assert.equal(visible, available);
        assert.equal(caption, available ? 'Hold Ticket' : undefined);
    }
});

test('footer opens the draft tab for an empty cart and saves a populated cart once', () => {
    let rows = 0, opened = false, click;
    const requests = [];
    const context = {
        document: {}, window: {}, pos_manual_draft_save_in_progress: false,
        pos_draft_auto_save_timer: null, clearTimeout() {},
        get_current_pos_form_obj: () => ({ length: 1 }),
        ensure_pos_customer_selected() {}, isValidPosForm: () => true,
        wait_for_pos_draft_before_submit: () => false,
        sync_pos_discount_hidden_fields() {}, sync_sell_line_submit_guard() {},
        serialize_pos_draft_form: () => 'products[0][quantity]=1',
        get_pos_is_inclusive_param: () => '', get_draft_auto_save_url: () => '/draft',
        disable_pos_form_actions() {},
        $(selector) {
            if (selector === context.document) return { on(event, target, handler) { click = handler; } };
            if (selector === '#pos-draft') return {
                filter() { return this; }, first() { return this; }, length: 1,
                trigger() { context.save_pos_draft_from_button({ preventDefault() {} }); },
            };
            if (selector === 'table#pos_table tbody') return { find: () => ({ length: rows }) };
            if (selector === '#recent_transactions_modal') return { modal(action) { opened = action === 'show'; } };
            if (selector === 'input#sell_id') return { val: () => '' };
            throw Error('Unexpected selector ' + selector);
        },
    };
    context.$.ajax = options => requests.push(options);
    vm.createContext(context);
    vm.runInContext(pos.slice(pos.indexOf('function save_pos_draft_from_button('), pos.indexOf("$(document).off('click.posDraft'")), context);
    vm.runInContext(panel.slice(panel.indexOf('function bbClick('), panel.indexOf('function bbFindExpressFinalize(')), context);
    vm.runInContext(panel.split('\n').find(line => line.includes("on('click', '#bb-draft'")), context);
    click();
    assert.equal(opened, true);
    assert.equal(context.window.recent_transactions_default_tab, 'draft');
    assert.equal(requests.length, 0);
    rows = 1;
    click();
    click();
    assert.equal(requests.length, 1);
    assert.match(requests[0].data, /&status=draft&manual_draft_save=1/);
});
