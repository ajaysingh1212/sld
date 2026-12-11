import { test } from 'node:test';
import assert from 'node:assert/strict';
import { activationExpiry, createActivationWizard } from '../../resources/js/activation-form.js';

test('activation validity is exactly 365 calendar days including leap days', () => {
    assert.equal(activationExpiry('2024-02-29'), '2025-02-28');
    assert.equal(activationExpiry('2023-03-01'), '2024-02-29');
    assert.equal(activationExpiry('2028-02-29'), '2029-02-28');
    assert.equal(activationExpiry('2024-02-30'), '');
    assert.equal(activationExpiry(''), '');
});

test('non administrator stock queries always use the server assigned party', () => {
    const wizard = createActivationWizard({ admin: false, party: 99, role: 1, search: '' });
    const params = wizard.stockParams();
    assert.equal(params.has('party_id'), false);
    assert.equal(params.has('role_id'), false);
    wizard.activationDate = '2024-02-29'; assert.equal(wizard.expiry, '2025-02-28');
    wizard.activationDate = '2028-02-29'; assert.equal(wizard.expiry, '2029-02-28');
});

test('changing party clears the selected device and ignores a late previous ownership verification', async context => {
    const wizard = createActivationWizard({ admin: true, role: 1, party: 2, serial: 7, serialsEndpoint: '/serials' });
    let finish;
    context.mock.method(globalThis, 'fetch', async () => new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => ({ id: 7, serial_number: 'OLD' }) }); }));
    const verifying = wizard.verifySerial();
    wizard.party = '3'; wizard.clearDevice();
    finish(); await verifying;
    assert.equal(wizard.serial, '');
    assert.equal(wizard.serialVerified, false);
    assert.equal(wizard.checkingSerial, false);
    assert.equal(wizard.device, null);
});

test('only the latest stock search can change available device options', async context => {
    const wizard = createActivationWizard({ admin: true, role: 1, party: 2, serialsEndpoint: '/serials' });
    let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('search=old')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => ({ count: 1, serials: [{ id: 1 }] }) }); })
        : { ok: true, json: async () => ({ count: 1, serials: [{ id: 2 }] }) });
    wizard.search = 'old'; const old = wizard.loadSerials(false);
    wizard.search = 'new'; await wizard.loadSerials(false);
    finish(); await old;
    assert.deepEqual(wizard.serials, [{ id: 2 }]);
    assert.equal(wizard.loadingSerials, false);
});

test('role changes cannot load parties from a stale role response', async context => {
    const wizard = createActivationWizard({ admin: true, partiesEndpoint: '/parties' });
    let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('role_id=1')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => [{ id: 10 }] }); })
        : { ok: true, json: async () => [{ id: 20 }] });
    wizard.role = '1'; const first = wizard.loadParties();
    wizard.role = '2'; await wizard.loadParties();
    finish(); await first;
    assert.deepEqual(wizard.parties, [{ id: 20 }]);
    assert.equal(wizard.loadingParties, false);
});

test('serial choices include both fuel serial identities and retain the selected option during search', () => {
    const wizard = createActivationWizard({ admin: false, serial: 7, device: { id: 7, item_name: 'SLD Fuel', type: 'Fuel', serial_number: 'SKU-7', rto_serial_number: 'RTO-7' } });
    assert.match(wizard.serialLabel(wizard.device), /SKU-7.*RTO-7/);
    wizard.serials = [{ id: 8 }]; assert.equal(wizard.serialOptions.length, 2);
    wizard.serials = [{ id: 7 }]; assert.equal(wizard.serialOptions.length, 1);
});

test('the step form blocks unverified stock and invalid RC and validates earlier hidden steps on submit', () => {
    const wizard = createActivationWizard({ editing: false });
    wizard.$nextTick = callback => callback();
    let invalidStep = 0, reports = 0;
    wizard.$root = { querySelector(selector) {
        const step = Number(selector.match(/"(\d+)"/)[1]);
        return { querySelectorAll() { return [{ willValidate: true, checkValidity: () => step !== invalidStep, reportValidity() { reports++; } }]; } };
    } };
    wizard.next(); assert.equal(wizard.step, 1);
    wizard.serialVerified = true; wizard.next(); assert.equal(wizard.step, 2);
    wizard.next(); assert.equal(wizard.step, 3);
    invalidStep = 3;
    let prevented = false;
    wizard.submit({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true); assert.equal(wizard.saving, false);
    invalidStep = 2; wizard.step = 3; wizard.submit({ preventDefault() {} }); assert.equal(wizard.step, 2);
    assert.equal(reports, 2);
    invalidStep = 0; wizard.step = 3; wizard.submit({ preventDefault() {} }); assert.equal(wizard.saving, true);
});

test('failed ownership checks block progression and failed city requests cannot leave stale cities', async context => {
    const wizard = createActivationWizard({ admin: false, serial: 7, serialsEndpoint: '/serials', citiesEndpoint: '/cities' });
    context.mock.method(globalThis, 'fetch', async () => ({ ok: false }));
    await wizard.verifySerial();
    assert.equal(wizard.serialVerified, false); assert.ok(wizard.serialError);
    wizard.district = 'Patna'; wizard.city = 'Old city'; wizard.cities = ['Old city']; await wizard.loadCities();
    assert.equal(wizard.city, ''); assert.deepEqual(wizard.cities, []); assert.ok(wizard.cityError);
});
