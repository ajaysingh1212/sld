import { test } from 'node:test';
import assert from 'node:assert/strict';
import { createDashboardExplorer } from '../../resources/js/dashboard.js';
import { createTerritoryExplorer } from '../../resources/js/territory-dashboard.js';

const initial = () => ({ filters: { period: 'all', metric: 'activations' }, metric: 'activations', money: false, cards: [{ key: 'activations', label: 'Total activations' }], series: [{ label: '<script>alert(1)</script>', value: 3, open: 0, close: 3, low: 0, high: 3 }], distribution: [{ label: '<img src=x onerror=alert(1)>', value: 3 }] });

test('every chart renders finite geometry and escapes server labels', () => {
    const explorer = createDashboardExplorer(initial(), '/dashboard');
    for (const chart of ['wave', 'pie', 'candle', 'sticks']) {
        explorer.chart = chart;
        const svg = explorer.plot();
        assert.match(svg, /<svg/);
        assert.doesNotMatch(svg, /NaN|Infinity|<script>|<img /);
    }
    explorer.data.series = [];
    assert.equal(explorer.plot(), '');
});

test('late filter responses cannot overwrite newer results', async context => {
    const explorer = createDashboardExplorer(initial(), '/dashboard');
    let finish;
    context.mock.method(globalThis, 'fetch', async url => url.includes('search=old')
        ? new Promise(resolve => { finish = () => resolve({ ok: true, json: async () => ({ ...initial(), total: 1 }) }); })
        : { ok: true, json: async () => ({ ...initial(), total: 2 }) });
    explorer.filters.search = 'old';
    const old = explorer.refresh();
    explorer.filters.search = 'new';
    await explorer.refresh();
    finish();
    await old;
    assert.equal(explorer.data.total, 2);
    assert.equal(explorer.loading, false);
});

test('validation failures preserve prior data and expose the server error', async context => {
    const explorer = createDashboardExplorer(initial(), '/dashboard');
    context.mock.method(globalThis, 'fetch', async () => ({ ok: false, json: async () => ({ errors: { to: ['The end date must follow the start date.'] } }) }));
    await explorer.refresh();
    assert.equal(explorer.data.series[0].value, 3);
    assert.equal(explorer.loading, false);
    assert.match(explorer.error, /end date/);
});

test('territory requests keep rto and independent pagination while mapping the metric parameter', () => {
    const explorer = createTerritoryExplorer('/dashboard/territory', { stocks: ['Stock', 'Held units', false, 'blue'] });
    explorer.filters = { period: 'all', rto: 'BR01', metric: 'stocks', party_id: 14, party_page: 2 };
    const query = explorer.params(3);
    assert.equal(query.has('metric'), false);
    assert.equal(query.get('territory_metric'), 'stocks');
    assert.equal(query.get('rto'), 'BR01');
    assert.equal(query.get('party_id'), '14');
    assert.equal(query.get('party_page'), '2');
    assert.equal(query.get('page'), '3');
});

test('territory selection and reset preserve the selected rto and default to the full stock list', () => {
    const explorer = createTerritoryExplorer('/dashboard/territory', { stocks: ['Stock', 'Held units', false, 'blue'] });
    explorer.refresh = () => {};
    explorer.filters = { rto: 'BR01', metric: 'sales', party_page: 3 };
    explorer.selectParty(42);
    assert.equal(explorer.filters.party_id, 42);
    assert.equal(explorer.filters.party_page, 1);
    assert.equal(explorer.filters.metric, 'stocks');
    assert.equal(explorer.chart, 'list');
    explorer.reset();
    assert.equal(explorer.filters.rto, 'BR01');
    assert.equal(explorer.filters.party_id, undefined);
    assert.equal(explorer.filters.stock_status, 'in_stock');
});

test('signed credit balances render finite chart geometry without negative stick heights', () => {
    const explorer = createDashboardExplorer(initial(), '/dashboard');
    explorer.data.series = [{ label: 'Credit', value: -20, open: -10, close: -20, low: -30, high: -5 }];
    for (const chart of ['wave', 'candle', 'sticks']) {
        explorer.chart = chart;
        assert.doesNotMatch(explorer.plot(), /NaN|Infinity|height="-/);
    }
});

test('territory metric labels permissions and filter badges stay reactive after a response', () => {
    const explorer = createTerritoryExplorer('/dashboard/territory', { stocks: ['Stock', 'Held units', false, 'blue'], sales: ['Sales', 'Invoices', true, 'emerald'] });
    assert.equal(explorer.selectedCard.key, 'stocks');
    explorer.data.metric = 'sales';
    explorer.data.cards[1].allowed = true;
    assert.equal(explorer.selectedCard.key, 'sales');
    assert.equal(explorer.selectedCard.allowed, true);
    explorer.filters = { rto: 'BR01', stock_status: 'in_stock', serial: 'ABC' };
    assert.equal(explorer.activeFilters, 1);
});

test('server failures never expose database error details in the dashboard', async context => {
    const explorer = createDashboardExplorer(initial(), '/dashboard');
    context.mock.method(globalThis, 'fetch', async () => ({ ok: false, status: 500, json: async () => ({ message: 'SQLSTATE internal database details' }) }));
    await explorer.refresh();
    assert.equal(explorer.error, 'Unable to load dashboard. Please try again.');
    assert.equal(explorer.loading, false);
});
