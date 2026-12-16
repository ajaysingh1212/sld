import { createDashboardExplorer } from './dashboard.js';

export function createTerritoryExplorer(endpoint, metrics) {
    const empty = () => ({
        filters: { period: 'all', metric: 'stocks' },
        cards: Object.entries(metrics).map(([key, [label, caption, money, tone]]) => ({ key, label, caption, money, tone, value: 0, allowed: false })),
        metric: 'stocks', money: false, series: [], distribution: [], rows: [], parties: [],
        page: 1, lastPage: 1, total: 0, partyPage: 1, partyLastPage: 1, partyTotal: 0, interval: 'Daily',
    });
    return Object.assign(createDashboardExplorer(empty(), endpoint), {
        chart: 'list',
        territoryName: '',
        async open(detail) {
            this.data = empty();
            this.filters = { ...detail.filters, rto: detail.code, metric: 'stocks', stock_status: 'in_stock', party_page: 1 };
            delete this.filters.status;
            this.territoryName = detail.name;
            this.chart = 'list';
            this.$el.showModal();
            await this.refresh();
        },
        params(page) {
            const query = new URLSearchParams();
            Object.entries({ ...this.filters, territory_metric: this.filters.metric, page }).forEach(([key, value]) => {
                if (key !== 'metric' && value !== null && value !== undefined && value !== '') query.set(key, value);
            });
            return query;
        },
        reset() {
            this.filters = { period: 'all', rto: this.filters.rto, metric: this.data.metric, stock_status: 'in_stock', party_page: 1 };
            this.refresh();
        },
        selectParty(id) {
            this.filters.party_id = id || '';
            this.filters.party_page = 1;
            this.filters.metric = 'stocks';
            this.chart = 'list';
            this.refresh();
        },
        selectMetric(key) {
            this.filters.metric = key;
            this.refresh();
        },
        partyPage(page) {
            this.filters.party_page = page;
            this.refresh();
        },
    });
}
