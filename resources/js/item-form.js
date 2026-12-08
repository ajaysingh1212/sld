export function createItemWizard(config = {}) {
    return {
        step: config.initialStep || 1,
        purchaseGst: config.purchaseGst || 0, purchaseCash: config.purchaseCash || 0,
        salesGst: config.salesGst || 0, salesCash: config.salesCash || 0,
        openingQuantity: config.openingQuantity || 0, units: [], unitDrafts: config.units || [], bulkType: '',
        init() { this.syncUnits(); },
        paise(value) { return Math.round((Number(value) || 0) * 100); },
        get purchaseTotal() { return this.paise(this.purchaseGst) + this.paise(this.purchaseCash); },
        get salesTotal() { return this.paise(this.salesGst) + this.paise(this.salesCash); },
        get openingValue() { return this.purchaseTotal * this.units.length; },
        money(paise) { return (paise / 100).toLocaleString('en-IN', { style: 'currency', currency: 'INR' }); },
        syncUnits() {
            const count = Number(this.openingQuantity);
            if (!Number.isInteger(count) || count < 0 || count > 500) { return; }
            while (this.unitDrafts.length < count) {
                this.unitDrafts.push({ item_type: this.bulkType, serial_number: '', rto_serial_number: '' });
            }
            this.units = this.unitDrafts.slice(0, count);
        },
        applyType() {
            if (!['fuel', 'electric', 'cng'].includes(this.bulkType)) { return; }
            this.units.forEach(unit => { unit.item_type = this.bulkType; if (unit.item_type !== 'fuel') { unit.rto_serial_number = ''; } });
        },
        invalidField(step) {
            const panel = this.$root.querySelector('[data-step="' + step + '"]');
            return [...panel.querySelectorAll('input, select, textarea')].find(field => field.willValidate && !field.checkValidity());
        },
        next() {
            const invalid = this.invalidField(this.step);
            if (invalid) { invalid.reportValidity(); return; }
            this.step = Math.min(4, this.step + 1);
        },
        goTo(target) {
            if (target < this.step) { this.step = target; }
            else if (target === this.step + 1) { this.next(); }
        },
        submitForm(event) {
            if (this.step < 4) { event.preventDefault(); this.next(); return; }
            for (let step = 1; step <= 4; step++) {
                const invalid = this.invalidField(step);
                if (invalid) {
                    event.preventDefault(); this.step = step;
                    this.$nextTick(() => invalid.reportValidity()); return;
                }
            }
        },
    };
}

export function createStockEntry(config) {
    return {
        itemId: config.itemId || '', quantity: config.quantity || 1, status: config.status || 'draft',
        rows: config.rows || [], selected: config.selected || [], options: [], search: '', loading: false, error: false,
        get tracked() { return Boolean(config.items[this.itemId]?.serial_tracking); },
        get incoming() { return config.incoming; },
        init() {
            const form = this.$root.closest('form');
            this.itemId = form.elements.item_id.value;
            this.quantity = form.elements.quantity.value;
            this.status = form.elements.status.value;
            form.elements.item_id.addEventListener('change', event => { this.itemId = event.target.value; this.selected = []; this.rows = []; this.refresh(); });
            form.elements.quantity.addEventListener('input', event => { this.quantity = event.target.value; this.resize(); });
            form.elements.status.addEventListener('change', event => { this.status = event.target.value; });
            this.refresh();
        },
        resize() {
            const count = Number(this.quantity);
            if (!Number.isInteger(count) || count < 1 || count > 500) { return; }
            while (this.rows.length < count) { this.rows.push({ item_type: '', serial_number: '', rto_serial_number: '' }); }
            this.rows = this.rows.slice(0, count);
        },
        async refresh() {
            if (!this.tracked) { return; }
            this.resize();
            if (this.incoming) { return; }
            const itemId = this.itemId;
            this.loading = true; this.error = false;
            try {
                const url = config.endpoint.replace('__ITEM__', encodeURIComponent(itemId)) + '?context=' + encodeURIComponent(config.context) + '&search=' + encodeURIComponent(this.search);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!response.ok) { throw new Error('Serials could not load'); }
                const options = await response.json();
                if (this.itemId === itemId) { this.options = options; }
            } catch { this.error = true; }
            finally { this.loading = false; }
        },
    };
}
