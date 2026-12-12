import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createReplacementWizard } from '../../resources/js/replacement-form.js';

const oldDevice = { unit: { id: 1 }, fingerprint: 'verified', sale: { amount_paise: 25000 }, party: { id: 3 } };
const newDevice = { id: 2, name: 'Fuel device', item_type: 'fuel', serial_number: 'NEW-2', rto_serial_number: 'RTO-2' };

test('steps require a verified original and replacement plus a reason and device image', () => {
    const wizard = createReplacementWizard({});
    assert.equal(wizard.validateStep(1), false);
    wizard.source = oldDevice; assert.equal(wizard.validateStep(1), true);
    assert.equal(wizard.validateStep(2), false);
    wizard.newDevice = newDevice; assert.equal(wizard.validateStep(2), true);
    wizard.reason = '  '; wizard.hasPhoto = true; assert.equal(wizard.validateStep(3), false);
    wizard.reason = 'Power fault'; wizard.hasPhoto = false; assert.equal(wizard.validateStep(3), false);
    wizard.hasPhoto = true; assert.equal(wizard.validateStep(3), true);
});

test('editing original lookup clears old identity and replacement selections', () => {
    const wizard = createReplacementWizard({ type: 'fuel', serial: 'OLD-1' });
    wizard.source = oldDevice; wizard.newId = '2'; wizard.newDevice = newDevice; wizard.step = 3;
    wizard.clearSource();
    assert.equal(wizard.source, null); assert.equal(wizard.newId, ''); assert.equal(wizard.newDevice, null); assert.equal(wizard.step, 1);
});

test('a late serial lookup cannot overwrite a newer original device choice', async context => {
    const wizard = createReplacementWizard({ lookupEndpoint: '/lookup', type: 'fuel', serial: 'OLD-1' });
    let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('OLD-1')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => oldDevice }); })
        : { ok: true, json: async () => ({ ...oldDevice, unit: { id: 5 } }) });
    const first = wizard.lookup(); wizard.serial = 'OLD-5'; await wizard.lookup();
    finish(); await first;
    assert.equal(wizard.source.unit.id, 5); assert.equal(wizard.loading, false);
});

test('only a current own-stock verification can select the outgoing serial', async context => {
    const wizard = createReplacementWizard({ stockEndpoint: '/stock', type: 'fuel' });
    wizard.source = oldDevice; wizard.newId = '2'; let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('verify_id=2')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => newDevice }); })
        : { ok: true, json: async () => ({ ...newDevice, id: 3 }) });
    const first = wizard.verifyNew(); wizard.newId = '3'; await wizard.verifyNew();
    finish(); await first;
    assert.equal(wizard.newDevice.id, 3); assert.equal(wizard.verifying, false);
    assert.match(wizard.label(newDevice), /RTO-2/);
});

test('changing type invalidates pending stock results and wrong-type devices are refused', async context => {
    const wizard = createReplacementWizard({ stockEndpoint: '/stock', type: 'fuel' });
    wizard.source = oldDevice; wizard.newId = '2';
    context.mock.method(globalThis, 'fetch', async () => ({ ok: true, json: async () => ({ ...newDevice, item_type: 'electric' }) }));
    await wizard.verifyNew();
    assert.equal(wizard.newDevice, null); assert.match(wizard.error, /same type/);
    wizard.clearSource(); assert.deepEqual(wizard.units, []);
});

test('submission validates earlier hidden steps and never posts a half-reviewed exchange', () => {
    const wizard = createReplacementWizard({});
    wizard.step = 3; wizard.reason = 'Broken'; wizard.hasPhoto = true;
    let prevented = false; const event = { preventDefault() { prevented = true; } };
    wizard.submit(event); assert.equal(prevented, true); assert.equal(wizard.step, 1);
    prevented = false; wizard.source = oldDevice; wizard.newDevice = newDevice; wizard.step = 3;
    wizard.submit(event); assert.equal(prevented, false); assert.equal(wizard.saving, true);
    wizard.submit(event); assert.equal(prevented, true);
});

test('device evidence accepts supported images and rejects wrong types and oversized files', context => {
    const wizard = createReplacementWizard({});
    context.mock.method(URL, 'createObjectURL', () => 'blob:test-image');
    const revoked = []; context.mock.method(URL, 'revokeObjectURL', url => revoked.push(url));
    const event = file => ({ target: { files: [file], value: 'selected' } });
    wizard.chooseImage(event({ name: 'device.png', type: 'image/png', size: 1024 }));
    assert.equal(wizard.hasPhoto, true); assert.equal(wizard.photo, 'blob:test-image');
    const bad = event({ name: 'device.svg', type: 'image/svg+xml', size: 100 });
    wizard.chooseImage(bad); assert.equal(wizard.hasPhoto, false); assert.equal(bad.target.value, '');
    assert.deepEqual(revoked, ['blob:test-image']);
    wizard.chooseImage(event({ name: 'big.png', type: 'image/png', size: 6 * 1024 * 1024 }));
    assert.equal(wizard.hasPhoto, false);
});
