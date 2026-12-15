import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createContactsEditor, createPartyWizard } from '../../resources/js/party-form.js';

test('contacts can be added repeatedly and removed without changing remaining values or keys', () => {
    const wizard = createPartyWizard({ contacts: [{ role: 'Owner', name: 'Amit', phone: '09876543210' }] });
    wizard.addContact();
    wizard.addContact();
    wizard.contacts[2].name = 'Neha';
    wizard.removeContact(wizard.contacts[1].key);
    wizard.addContact();

    assert.deepEqual(wizard.contacts.map(contact => contact.key), [0, 2, 3]);
    assert.equal(wizard.contacts[0].phone, '09876543210');
    assert.equal(wizard.contacts[1].name, 'Neha');
    for (const contact of [...wizard.contacts]) { wizard.removeContact(contact.key); }
    assert.deepEqual(wizard.contacts, []);
});

test('contact validation errors stay with their row after another row is removed', () => {
    const wizard = createPartyWizard({
        contacts: [{ role: 'Owner', name: 'Amit', phone: '9876543210' }, { role: 'Manager', name: '', phone: 'invalid' }],
        contactErrors: { 'contacts.1.phone': ['Enter a valid number.'] },
    });
    wizard.removeContact(0);
    assert.equal(wizard.contacts[0].errors.phone, 'Enter a valid number.');
    assert.equal(wizard.contacts[0].phone, 'invalid');
});

test('buyer skips login while a role party has four steps', () => {
    const wizard = createPartyWizard({ type: 'buyer' });
    assert.equal(wizard.totalSteps, 3);
    wizard.type = 'party';
    assert.equal(wizard.totalSteps, 4);
});

test('continue validates the form panel when Alpine current element is the clicked button', () => {
    const wizard = createPartyWizard({ type: 'buyer' });
    const name = { disabled: false, checkValidity: () => true };
    wizard.$el = { querySelector: () => null };
    wizard.$root = {
        querySelector(selector) {
            assert.equal(selector, '[data-step="1"]');
            return { querySelectorAll: () => [name] };
        },
    };

    wizard.next();

    assert.equal(wizard.step, 2);
});

test('final save finds invalid earlier fields through the form root', () => {
    const wizard = createPartyWizard({ type: 'buyer' });
    wizard.step = 3;
    let reported = false;
    const invalidName = { disabled: false, checkValidity: () => false, reportValidity() { reported = true; } };
    wizard.$el = { querySelector: () => null };
    wizard.$root = { querySelector: () => ({ querySelectorAll: () => [invalidName] }) };
    wizard.$nextTick = callback => callback();
    let prevented = false;

    wizard.submit({ preventDefault() { prevented = true; } });

    assert.equal(prevented, true);
    assert.equal(wizard.step, 1);
    assert.equal(reported, true);
});

test('enter on an earlier step advances without prematurely saving the party', () => {
    const wizard = createPartyWizard({ type: 'buyer' });
    wizard.validateStep = () => true;
    let prevented = false;
    wizard.submit({ preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(wizard.step, 2);
});

test('invalid fields and pending location data prevent advancing', () => {
    const wizard = createPartyWizard({});
    wizard.validateStep = () => false;
    wizard.next();
    assert.equal(wizard.step, 1);
    wizard.step = 2;
    wizard.loading = true;
    assert.equal(createPartyWizard({}).validateStep.call(wizard, 2), false);
});

test('changing district clears a stale city and uses the district endpoint', async (context) => {
    const wizard = createPartyWizard({ district: 'Patna', city: 'Danapur', endpoint: '/locations' });
    context.mock.method(globalThis, 'fetch', async (url) => {
        assert.equal(url, '/locations?district=Gaya');
        return { ok: true, json: async () => ['Gaya', 'Bodh Gaya'] };
    });
    wizard.district = 'Gaya';
    await wizard.loadCities();
    assert.equal(wizard.city, '');
    assert.deepEqual(wizard.cities, ['Gaya', 'Bodh Gaya']);
    assert.equal(wizard.loading, false);
});

test('a slower previous district response cannot overwrite the current district cities', async (context) => {
    const wizard = createPartyWizard({ district: 'Patna', endpoint: '/locations' });
    let finishPatna;
    context.mock.method(globalThis, 'fetch', async (url) => {
        if (url.endsWith('Patna')) {
            return new Promise(resolve => { finishPatna = () => resolve({ ok: true, json: async () => ['Patna'] }); });
        }
        return { ok: true, json: async () => ['Gaya'] };
    });
    const firstRequest = wizard.loadCities();
    wizard.district = 'Gaya';
    await wizard.loadCities();
    finishPatna();
    await firstRequest;
    assert.deepEqual(wizard.cities, ['Gaya']);
});

test('failed location requests expose a retry state instead of permitting stale city selection', async (context) => {
    const wizard = createPartyWizard({ district: 'Patna', city: 'Danapur', endpoint: '/locations' });
    context.mock.method(globalThis, 'fetch', async () => ({ ok: false }));
    await wizard.loadCities();
    assert.equal(wizard.locationError, true);
    assert.equal(wizard.city, '');
    assert.deepEqual(wizard.cities, []);
    assert.equal(wizard.loading, false);
});

test('city search keeps the selected location available while filtering other options', () => {
    const wizard = createPartyWizard({ city: 'Danapur', cities: ['Patna', 'Danapur', 'Bihta'] });
    wizard.citySearch = 'PAT';
    assert.deepEqual(wizard.filteredCities, ['Patna', 'Danapur']);
});

test('standalone party group contacts restore validation errors and add and remove rows without a wizard', () => {
    const editor = createContactsEditor({
        contacts: [{role:'Owner',name:'Amit',phone:'09876543210'},{role:'',name:'Neha',phone:'invalid'}],
        contactErrors: {'contacts.1.role':['Enter a role.'],'contacts.1.phone':['Enter a valid number.']},
    });
    editor.removeContact(0);
    editor.addContact();
    assert.deepEqual(editor.contacts.map(contact=>contact.key),[1,2]);
    assert.equal(editor.contacts[0].errors.role,'Enter a role.');
    assert.equal(editor.contacts[0].errors.phone,'Enter a valid number.');
    assert.equal(editor.contacts[0].name,'Neha');
    editor.removeContact(1);
    editor.removeContact(2);
    assert.deepEqual(editor.contacts,[]);
});

test('malformed party group contact input restores safely and permits a new contact', () => {
    const editor = createContactsEditor({contacts:'invalid'});
    assert.deepEqual(editor.contacts,[]);
    editor.addContact();
    assert.equal(editor.contacts[0].key,0);
    assert.equal(editor.contacts[0].phone,'');
});