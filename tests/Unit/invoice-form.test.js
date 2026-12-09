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
