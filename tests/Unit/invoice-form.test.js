import { test } from 'node:test';
import assert from 'node:assert/strict';
import { invoiceTotals, createPurchaseReturnEditor, createInvoiceEditor, createPaymentEditor } from '../../resources/js/invoice-form.js';
const line = (changes = {}) => ({ quantity: 2, gst_price: 3000, cash_price: 1000, tax_rate: 18, discount_mode: 'percent', discount_value: 0, ...changes });

test('GST inclusive prices remain exact for multiple quantities without adding tax twice', () => {
    for (const quantity of [1, 2, 3, 10, 499]) {
        const totals = invoiceTotals([line({ quantity })]);
        assert.equal(totals.total, quantity * 400000);
        assert.equal(totals.total, totals.taxable + totals.tax + totals.cash);
    }
});
test('changing GST rate changes tax while retaining the original taxable base', () => {
    const normal = invoiceTotals([line()]), higher = invoiceTotals([line({ tax_rate: 28 })]);
    assert.equal(normal.taxable, higher.taxable);
    assert.ok(higher.total > normal.total);
});
test('line and overall discounts allocate exactly and preserve the total breakup', () => {
    const totals = invoiceTotals([line({ discount_value: 10 }), line({ quantity: 1, gst_price: 1000, cash_price: 500, discount_mode: 'amount', discount_value: 100 })], 123.45);
    assert.equal(totals.total, totals.rows.reduce((sum, row) => sum + row.total, 0));
    assert.equal(totals.total, totals.taxable + totals.tax + totals.cash);
    assert.ok(totals.rows.every(row => row.taxable >= 0 && row.cash >= 0));
});
test('new rows keep separate prices and selecting a catalog item loads its saved split', () => {
    const editor = createInvoiceEditor({ items: { 1: { gst: 3000, cash: 1000 } } });
    editor.lines[0].item_id = 1;
    editor.chooseItem(editor.lines[0]);
    assert.equal(editor.lines[0].gst_price, 3000);
    assert.equal(editor.lines[0].cash_price, 1000);
    editor.addLine(); editor.lines[1].gst_price = 500;
    assert.equal(editor.lines[0].gst_price, 3000);
});
test('quantity creates one serial pair per unit and non-fuel types clear hidden RTO values', () => {
    const editor = createInvoiceEditor({ items: {} }), row = editor.lines[0];
    row.quantity = 10; editor.resize(row);
    assert.equal(row.serials.length, 10);
    row.serials[0].rto_serial_number = 'OLD-RTO'; row.item_type = 'electric'; editor.chooseType(row);
    assert.equal(row.serials[0].rto_serial_number, '');
});
test('full payment uses only the remaining invoice amount', () => {
    const editor = createPaymentEditor({});
    editor.invoices = [{ id: 1, total: 560000, paid: 60000, outstanding: 500000 }];
    editor.selected = '1'; editor.fullPayment();
    assert.equal(editor.amount, '5000.00');
});
test('late party response cannot overwrite another partys invoices', async (context) => {
    const editor = createPaymentEditor({ endpoint: '/options' });
    let finish;
    context.mock.method(globalThis, 'fetch', async url => url.endsWith('party_id=1') ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => [{ id: 1 }] }); }) : { ok: true, json: async () => [{ id: 2 }] });
    editor.party = 1; const first = editor.loadInvoices();
    editor.party = 2; await editor.loadInvoices(); finish(); await first;
    assert.deepEqual(editor.invoices, [{ id: 2 }]);
});

test('draft planning keeps quantities without generating mandatory serial rows', () => {
 const editor=createInvoiceEditor({draft:true, items:{}, lines:[{item_id:1,quantity:20,serials:[]}]});
 editor.init(); assert.equal(editor.lines[0].serials.length,0);
 editor.lines[0].quantity=30; editor.resize(editor.lines[0]); assert.equal(editor.lines[0].serials.length,0);
});
test('returns require matching quantities and use the original discounted credit', () => {
 const editor=createPurchaseReturnEditor({});
 editor.lines=[{line_id:7,purchased:3,returned:1,amount:10000,quantity:1,selected:['2']}];
 assert.deepEqual(editor.payload,[{line_id:7,quantity:1,stock_unit_ids:['2']}]); assert.equal(editor.credit,3334);
 let prevented=false; editor.lines[0].quantity=2; editor.submit({preventDefault(){prevented=true;}});
 assert.equal(prevented,true); assert.equal(editor.saving,false);
});


test('sales serial selection never exceeds quantity or repeats another lines serial', () => {
    const editor = createInvoiceEditor({ sale: true, items: { 1: { stock: { electric: 5 } } } });
    const row = editor.lines[0]; row.item_id = 1; row.item_type = 'electric'; row.quantity = 2;
    editor.toggleSerial(row, { id: 1 }, true); editor.toggleSerial(row, { id: 2 }, true); editor.toggleSerial(row, { id: 3 }, true);
    assert.deepEqual(row.stock_unit_ids, ['1', '2']);
    assert.equal(editor.serialDisabled(row, { id: 3 }), true);
    editor.addLine(); const second = editor.lines[1]; second.item_id = 1; second.item_type = 'electric';
    assert.equal(editor.serialDisabled(second, { id: 1 }), true);
    editor.toggleSerial(second, { id: 1 }, true); assert.deepEqual(second.stock_unit_ids, []);
    assert.equal(editor.available(second), 3);
    row.quantity = 1; editor.resize(row); assert.deepEqual(row.stock_unit_ids, ['1']);
    editor.toggleSerial(row, { id: 1 }, false); assert.deepEqual(row.stock_unit_ids, []);
});

test('downstream serials stay selected when quantity is reduced and UI metadata is never posted', () => {
    const editor = createInvoiceEditor({ sale: true, items: {}, lines: [{ id: 4, quantity: 2, stock_unit_ids: [1, 2], locked_ids: [2] }] });
    const row = editor.lines[0]; row.quantity = 1; editor.resize(row);
    assert.deepEqual(row.stock_unit_ids, ['2']);
    editor.toggleSerial(row, { id: 2 }, false); assert.deepEqual(row.stock_unit_ids, ['2']);
    assert.equal('locked_ids' in editor.payload[0], false);
    assert.equal('options' in editor.payload[0], false);
});

test('only the most recent serial search response updates options and edit requests carry the invoice context', async context => {
    const editor = createInvoiceEditor({ sale: true, invoiceId: 42, items: {}, serialEndpoint: '/serials/__ITEM__' });
    const row = editor.lines[0]; row.item_id = 1; row.item_type = 'electric';
    let finish, firstUrl;
    context.mock.method(globalThis, 'fetch', async url => {
        if (url.includes('search=old')) { firstUrl = url; return new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => [{ id: 1 }] }); }); }
        return { ok: true, json: async () => [{ id: 2 }] };
    });
    row.search = 'old'; const first = editor.loadSerials(row);
    row.search = 'new'; await editor.loadSerials(row); finish(); await first;
    assert.deepEqual(row.options, [{ id: 2 }]);
    assert.match(firstUrl, /invoice_id=42/);
    assert.equal(row.loading, false);
});

test('searchable dropdowns search labels and option groups without hiding disabled choices or treating markup as code', async () => {
    const { matchingOptions } = await import('../../resources/js/searchable-select.js');
    const options = [{ label: 'Device A · Qty: 10', group: 'Electric' }, { label: '<script>Device B</script>', disabled: true }, { label: 'Hidden device', hidden: true }];
    assert.deepEqual(matchingOptions(options, '  ELECTRIC '), [options[0]]);
    assert.deepEqual(matchingOptions(options, 'qty: 10'), [options[0]]);
    assert.deepEqual(matchingOptions(options, 'device b'), [options[1]]);
    assert.deepEqual(matchingOptions(options, 'missing'), []);
});

test('sales drafts omit serial fields and never fetch serials while retaining planned quantity', () => {
    const editor = createInvoiceEditor({sale:true,draft:true,items:{1:{stock:{fuel:1}}},lines:[{item_id:1,item_type:'fuel',quantity:25}]});
    editor.init();
    assert.equal(editor.payload[0].quantity,25);
    assert.equal('serials' in editor.payload[0],false);
    assert.equal('stock_unit_ids' in editor.payload[0],false);
    editor.$root={querySelectorAll:()=>[]};
    let prevented=false;
    editor.submit({preventDefault(){prevented=true;}});
    assert.equal(prevented,false);
    assert.equal(editor.saving,true);
});

test('sales conversion submits selected stock ids without blank purchase serial rows', () => {
    const editor=createInvoiceEditor({sale:true,items:{},lines:[{item_id:1,item_type:'fuel',quantity:1,stock_unit_ids:[10]}]});
    assert.equal('serials' in editor.payload[0],false);
    assert.deepEqual(editor.payload[0].stock_unit_ids,['10']);
});