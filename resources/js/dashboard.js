export const chartColors = ['#8b5cf6', '#24b8a6', '#f5b544', '#ef718a', '#5b9cf6', '#c084fc'];

export function escapeChartText(value) {
    return String(value).replace(/[&<>"']/g, character => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[character]));
}

export function wavePath(points) {
    return points.map((point, index) => {
        if (!index) return `M ${point.x} ${point.y}`;
        const previous = points[index - 1];
        const middle = (previous.x + point.x) / 2;
        return `C ${middle} ${previous.y}, ${middle} ${point.y}, ${point.x} ${point.y}`;
    }).join(' ');
}

export function createDashboardExplorer(initial, endpoint) {
    return {
        data: initial,
        filters: { ...initial.filters },
        chart: 'wave',
        loading: false,
        error: '',
        requestVersion: 0,
        mapSearch: '',
        mapZoom: 1,
        mapHover: null,
        periods: { all: 'All time', today: 'Today', this_week: 'This week', last_week: 'Last week', this_month: 'This month', last_month: 'Last month', this_year: 'This year', custom: 'Custom date' },
        charts: { wave: 'Wave', pie: 'Pie', candle: 'Candle', sticks: 'Sticks', list: 'List' },
        format(value, money = this.data.money) {
            return new Intl.NumberFormat('en-IN', { style: money ? 'currency' : 'decimal', ...(money ? { currency: 'INR' } : {}), maximumFractionDigits: money ? 2 : 0 }).format(Number(value) || 0);
        },
        get selectedCard() { return this.data.cards.find(card => card.key === this.data.metric) || this.data.cards[0]; },
        get activeFilters() { return ['party_id', 'party_group_id', 'item_id', 'item_type', 'status', 'search', 'district', 'stock_status', 'activation_status', 'payment_status', 'serial', 'party_search'].filter(key => this.filters[key] && !(key === 'stock_status' && this.filters[key] === 'in_stock')).length; },
        get colors() { return chartColors; },
        params(page) {
            const query = new URLSearchParams();
            Object.entries({ ...this.filters, page }).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') query.set(key, value);
            });
            return query;
        },
        async refresh(page = 1) {
            const requestVersion = ++this.requestVersion;
            this.loading = true;
            this.error = '';
            try {
                const query = this.params(page);
                const response = await fetch(`${endpoint}?${query}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                const result = await response.json();
                if (requestVersion !== this.requestVersion) return;
                if (!response.ok) throw new Error(Object.values(result.errors || {}).flat().join(' ') || (response.status === 401 ? 'Your session has expired. Reload the page to sign in.' : 'Unable to load dashboard. Please try again.'));
                this.data = result;
                this.filters = { ...result.filters };
            } catch (error) {
                if (requestVersion === this.requestVersion) this.error = error.message;
            } finally {
                if (requestVersion === this.requestVersion) this.loading = false;
            }
        },
        selectPeriod(period) {
            this.filters.period = period;
            if (period !== 'custom') {
                this.filters.from = null;
                this.filters.to = null;
                this.refresh();
            }
        },
        reset() {
            this.filters = { period: 'all', metric: this.data.metric };
            this.refresh();
        },
        openCard(key) {
            this.$dispatch('dashboard-detail', { ...this.data.filters, metric: key });
        },
        openTerritory(code, name) {
            this.$dispatch('territory-detail', { code, name, filters: { ...this.data.filters } });
        },
        plot() {
            const series = this.data.series;
            if (!series.length || this.chart === 'list') return '';
            const width = 920, height = 290, left = 75, right = 28, top = 22, bottom = 42;
            const plotWidth = width - left - right, plotHeight = height - top - bottom;
            const maximum = Math.max(1, ...series.map(row => this.chart === 'candle' ? row.high : row.value));
            const minimum = Math.min(0, ...series.map(row => this.chart === 'candle' ? row.low : row.value));
            const y = value => top + plotHeight - (value - minimum) / (maximum - minimum) * plotHeight;
            const step = plotWidth / Math.max(1, series.length);
            const points = series.map((row, index) => ({ x: left + step * (index + .5), y: y(row.value) }));
            const safe = escapeChartText;
            let markup = `<svg viewBox="0 0 ${width} ${height}" role="img" aria-label="${safe(this.selectedCard.label)} ${safe(this.chart)} chart"><defs><linearGradient id="dashboard-area" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#8b5cf6" stop-opacity=".28"/><stop offset="1" stop-color="#8b5cf6" stop-opacity="0"/></linearGradient></defs>`;
            if (this.chart === 'pie') {
                let angle = -Math.PI / 2;
                const total = this.data.distribution.reduce((sum, row) => sum + Math.max(0, row.value), 0);
                this.data.distribution.forEach((row, index) => {
                    if (row.value <= 0 || total <= 0) return;
                    const next = angle + row.value / total * Math.PI * 2;
                    const end = next - .00001;
                    const path = `M 460 140 L ${460 + 113 * Math.cos(angle)} ${140 + 113 * Math.sin(angle)} A 113 113 0 ${end - angle > Math.PI ? 1 : 0} 1 ${460 + 113 * Math.cos(end)} ${140 + 113 * Math.sin(end)} Z`;
                    markup += `<path class="dash-slice" d="${path}" fill="${chartColors[index % chartColors.length]}" stroke="var(--sld-card)" stroke-width="3"><title>${safe(row.label)}: ${safe(this.format(row.value))} (${(row.value / total * 100).toFixed(1)}%)</title></path>`;
                    angle = next;
                });
                markup += `<circle cx="460" cy="140" r="74" fill="var(--sld-card)"/><text class="dash-svg-total" x="460" y="138" text-anchor="middle">${safe(this.format(total))}</text><text class="dash-svg-label" x="460" y="160" text-anchor="middle">${safe(this.selectedCard.label)}</text>`;
            } else {
                for (let index = 0; index <= 4; index++) {
                    const value = minimum + (maximum - minimum) * index / 4;
                    markup += `<line x1="${left}" y1="${y(value)}" x2="${width - right}" y2="${y(value)}" class="dash-grid-line"/><text x="${left - 12}" y="${y(value) + 4}" text-anchor="end" class="dash-svg-label">${safe(new Intl.NumberFormat('en-IN', { notation: 'compact', maximumFractionDigits: 1 }).format(value))}</text>`;
                }
                if (this.chart === 'wave') {
                    const path = wavePath(points);
                    markup += `<path class="dash-area" d="${path} L ${points.at(-1).x} ${y(0)} L ${points[0].x} ${y(0)} Z" fill="url(#dashboard-area)"/><path class="dash-wave" d="${path}" fill="none" stroke="#8b5cf6" stroke-width="3"/>`;
                }
                series.forEach((row, index) => {
                    const point = points[index];
                    const title = `${safe(row.label)}: ${safe(this.format(row.value))}`;
                    if (this.chart === 'wave') markup += `<circle class="dash-point" cx="${point.x}" cy="${point.y}" r="4" fill="#8b5cf6" stroke="var(--sld-card)" stroke-width="2"><title>${title}</title></circle>`;
                    if (this.chart === 'sticks') markup += `<rect class="dash-stick" x="${point.x - Math.min(20, step * .3)}" y="${Math.min(point.y, y(0))}" width="${Math.min(40, step * .6)}" height="${Math.max(1, Math.abs(y(0) - point.y))}" rx="4" fill="${chartColors[index % 2]}"><title>${title}</title></rect>`;
                    if (this.chart === 'candle') {
                        const color = row.close >= row.open ? '#24b8a6' : '#ef718a';
                        markup += `<g class="dash-candle"><title>${safe(row.label)} · Open ${safe(this.format(row.open))}, High ${safe(this.format(row.high))}, Low ${safe(this.format(row.low))}, Close ${safe(this.format(row.close))}</title><line x1="${point.x}" x2="${point.x}" y1="${y(row.high)}" y2="${y(row.low)}" stroke="${color}" stroke-width="2"/><rect x="${point.x - Math.min(12, step * .25)}" y="${y(Math.max(row.open, row.close))}" width="${Math.min(24, step * .5)}" height="${Math.max(3, Math.abs(y(row.close) - y(row.open)))}" rx="2" fill="${color}"/></g>`;
                    }
                    if (index % Math.max(1, Math.ceil(series.length / 9)) === 0 || index === series.length - 1) markup += `<text x="${point.x}" y="${height - 14}" text-anchor="middle" class="dash-svg-label">${safe(row.label)}</text>`;
                });
            }
            return markup + '</svg>';
        },
    };
}
