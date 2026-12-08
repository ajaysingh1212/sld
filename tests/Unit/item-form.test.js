import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createItemWizard, createStockEntry } from '../../resources/js/item-form.js';

test('purchase and sales totals sum the GST inclusive and cash portions once', () => {
    const wizard = createItemWizard({ purchaseGst: 3000, purchaseCash: 1000, salesGst: 4500.50, salesCash: 499.50, openingQuantity: 10 });
    wizard.init();
    assert.equal(wizard.purchaseTotal, 400000);
    assert.equal(wizard.salesTotal, 500000);
    assert.equal(wizard.openingValue, 4000000);
    assert.equal(wizard.units.length, 10);
});

test('price math rounds each entered amount to paise', () => {
    const wizard = createItemWizard({ purchaseGst: '0.10', purchaseCash: '0.20' });
    assert.equal(wizard.purchaseTotal, 30);
});

test('temporarily reducing the opening quantity retains typed serial drafts', () => {
    const wizard = createItemWizard({ openingQuantity: 10 });
    wizard.init();
    wizard.units[9].serial_number = 'KEEP-001';
    wizard.openingQuantity = 2;
    wizard.syncUnits();
    assert.equal(wizard.units.length, 2);
    wizard.openingQuantity = 10;
    wizard.syncUnits();
    assert.equal(wizard.units[9].serial_number, 'KEEP-001');
});

test('bulk selecting Electric or CNG clears RTO serials', () => {
    const wizard = createItemWizard({ openingQuantity: 2 });
    wizard.init();
    wizard.bulkType = 'fuel'; wizard.applyType();
    wizard.units[0].rto_serial_number = 'RTO-001';
    wizard.bulkType = 'electric'; wizard.applyType();
    assert.equal(wizard.units[0].rto_serial_number, '');
    assert.equal(wizard.units[1].item_type, 'electric');
});

test('invalid or oversized quantities do not create uncontrolled serial rows', () => {
    const wizard = createItemWizard({ openingQuantity: 1 });
    wizard.init();
    for (const count of [-1, 2.5, 999999]) {
        wizard.openingQuantity = count; wizard.syncUnits();
        assert.equal(wizard.units.length, 1);
    }
});

test('Continue uses the form root and advances all four steps', () => {
    const wizard = createItemWizard();
    wizard.$el = { querySelector: () => null };
    wizard.$root = { querySelector: () => ({ querySelectorAll: () => [{ willValidate: true, checkValidity: () => true }] }) };
    wizard.next(); assert.equal(wizard.step, 2);
    wizard.next(); assert.equal(wizard.step, 3);
    wizard.next(); assert.equal(wizard.step, 4);
    wizard.goTo(1); assert.equal(wizard.step, 1);
});

test('required fields block advancement and final save returns to the invalid step', () => {
    const wizard = createItemWizard();
    let reported = 0;
    wizard.$root = { querySelector: () => ({ querySelectorAll: () => [{ willValidate: true, checkValidity: () => false, reportValidity() { reported++; } }] }) };
    wizard.next(); assert.equal(wizard.step, 1);
    wizard.step = 4;
    wizard.$nextTick = callback => callback();
    let prevented = false;
    wizard.submitForm({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(wizard.step, 1);
    assert.equal(reported, 2);
});

test('Enter on a pricing step advances rather than saving early', () => {
    const wizard = createItemWizard();
    wizard.invalidField = () => undefined;
    let prevented = false;
    wizard.submitForm({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(wizard.step, 2);
});

test('transaction rows resize with quantity and identify serialized catalog items', () => {
    const editor = createStockEntry({ items: { 10: { serial_tracking: true } }, incoming: true });
    editor.itemId = '10'; editor.quantity = 3; editor.resize();
    assert.equal(editor.tracked, true);
    assert.equal(editor.rows.length, 3);
});
