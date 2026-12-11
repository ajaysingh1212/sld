import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createSalesReturnEditor } from '../../resources/js/sales-return-form.js';

function editor() {
    const editor = createSalesReturnEditor({ endpoint: '/options' });
    editor.party = '4'; editor.invoice = '9'; editor.revision = 1;
    editor.lines = [{
        line_id: 7, sold: 3, returned: 0, available: 2, quantity: 1, selected: [], search: '',
        serials: [
            { id: 1, serial_number: 'DEVICE-001', rto_serial_number: 'RTO-001', available: true, credit_paise: 10001 },
            { id: 2, serial_number: 'DEVICE-002', rto_serial_number: null, available: true, credit_paise: 10000 },
            { id: 3, serial_number: 'DEVICE-003', available: false, credit_paise: 10000 },
        ],
    }];
    return editor;
}

test('return quantity is capped by original invoice availability and selected serials cannot exceed it', () => {
    const state = editor(), line = state.lines[0];
    state.toggle(line, line.serials[0], true);
    assert.equal(state.canSelect(line, line.serials[1]), false);
    state.toggle(line, line.serials[1], true);
    state.toggle(line, line.serials[2], true);
    assert.deepEqual(line.selected, [1]);
    line.quantity = 9; state.changeQuantity(line); assert.equal(line.quantity, 2);
    state.toggle(line, line.serials[1], true); assert.deepEqual(line.selected, [1, 2]);
    line.quantity = 1; state.changeQuantity(line); assert.deepEqual(line.selected, [1]);
    line.quantity = -4; state.changeQuantity(line); assert.equal(line.quantity, 0); assert.deepEqual(line.selected, []);
});

test('return credit uses selected original serial prices including the exact paise remainder', () => {
    const state = editor(), line = state.lines[0];
    line.quantity = 2;
    state.toggle(line, line.serials[0], true); state.toggle(line, line.serials[1], true);
    assert.equal(state.credit, 20001);
    assert.deepEqual(state.payload, [{ line_id: 7, quantity: 2, stock_unit_ids: [1, 2] }]);
    state.toggle(line, line.serials[0], false);
    assert.equal(state.credit, 10000);
    assert.equal(state.availableQuantity, 2); assert.equal(state.soldQuantity, 3);
    line.search = 'rto-001'; assert.deepEqual(state.filteredSerials(line).map(serial => serial.id), [1]);
});

test('submission requires exactly the return quantity in unique available serials', () => {
    const state = editor(), line = state.lines[0];
    let prevented = false; const event = { preventDefault() { prevented = true; } };
    state.submit(event); assert.equal(prevented, true); assert.match(state.error, /exactly/);
    prevented = false; line.selected = [3]; state.submit(event); assert.equal(prevented, true); assert.match(state.error, /available/);
    prevented = false; line.quantity = 2; line.selected = [1, 1]; state.submit(event); assert.equal(prevented, true);
    prevented = false; line.selected = [1, 2]; state.submit(event); assert.equal(prevented, false); assert.equal(state.saving, true);
});

test('changing party clears invoice selection and discards late party responses', async context => {
    const state = editor(); let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('party_id=4')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => [{ id: 9 }] }); })
        : { ok: true, json: async () => [{ id: 11 }] });
    const old = state.loadInvoices();
    assert.equal(state.invoice, ''); assert.deepEqual(state.lines, []);
    state.party = '5'; await state.loadInvoices();
    finish(); await old;
    assert.deepEqual(state.invoices, [{ id: 11 }]); assert.equal(state.loading, false);
});

test('only the latest selected invoice response can populate serials', async context => {
    const state = editor(); let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('invoice_id=9')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => ({ revision: 1, lines: [{ line_id: 7 }] }) }); })
        : { ok: true, json: async () => ({ revision: 3, date: '2026-12-10', outstanding: 100, lines: [{ line_id: 8 }] }) });
    const old = state.loadLines();
    state.invoice = '10'; await state.loadLines();
    finish(); await old;
    assert.equal(state.revision, 3); assert.equal(state.lines[0].line_id, 8); assert.equal(state.loading, false);
});

test('validation reload restores eligible selections and drops serials that are no longer available', async context => {
    const state = createSalesReturnEditor({ endpoint: '/options', party: 4, invoice: 9,
        lines: [{ line_id: 7, quantity: 2, stock_unit_ids: [1, 3] }] });
    const line = editor().lines[0];
    context.mock.method(globalThis, 'fetch', async url => ({ ok: true, json: async () => url.includes('invoice_id')
        ? { revision: 2, date: '2026-12-11', outstanding: 20001, lines: [line] } : [{ id: 9 }] }));
    await state.init();
    assert.equal(state.invoice, '9'); assert.equal(state.revision, 2);
    assert.equal(state.lines[0].quantity, 2); assert.deepEqual(state.lines[0].selected, [1]);
});

test('failed stock lookup cannot leave a stale invoice revision ready for posting', async context => {
    const state = editor();
    context.mock.method(globalThis, 'fetch', async () => ({ ok: false }));
    await state.loadLines();
    assert.equal(state.revision, ''); assert.deepEqual(state.lines, []); assert.match(state.error, /Unable to load/);
    assert.equal(state.loading, false);
});
