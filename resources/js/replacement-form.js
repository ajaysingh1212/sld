export function createReplacementWizard(config = {}) {
    return {
        step: 1, type: String(config.type || ''), serial: String(config.serial || ''), source: null,
        newId: '', newDevice: null, units: [], stockCount: 0, search: '', loading: false, loadingStock: false,
        verifying: false, saving: false, error: '', reason: config.reason || '', photo: '', photoName: '', hasPhoto: false,
        sequence: 0, stockSequence: 0, verifySequence: 0,
        async init() { if (this.type && this.serial) await this.lookup(true); },
        money(paise) { return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format((Number(paise) || 0) / 100); },
        async request(endpoint, params) {
            const response = await fetch(endpoint + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            const data = await response.json().catch(() => ({}));
            if (!response.ok) throw Error(data.errors ? Object.values(data.errors).flat()[0] : 'This serial is unavailable or outside your accessible sale history.');
            return data;
        },
        clearSource() {
            this.sequence++; this.stockSequence++; this.verifySequence++;
            this.source = null; this.newId = ''; this.newDevice = null; this.units = []; this.stockCount = 0;
            this.loading = false; this.loadingStock = false; this.verifying = false; this.error = ''; this.search = ''; this.step = 1;
        },
        async lookup(restore = false) {
            this.clearSource();
            const sequence = ++this.sequence, type = this.type, serial = this.serial.trim().toUpperCase();
            if (!type || !serial) { this.error = 'Select an item type and enter the original device or RTO serial.'; return; }
            this.loading = true;
            try {
                const data = await this.request(config.lookupEndpoint, { item_type: type, serial });
                if (sequence !== this.sequence || type !== this.type || serial !== this.serial.trim().toUpperCase()) return;
                this.source = data;
                if (restore && config.newId) {
                    this.newId = String(config.newId);
                    await this.verifyNew();
                }
            } catch (error) { if (sequence === this.sequence) this.error = error.message; }
            finally { if (sequence === this.sequence) this.loading = false; }
        },
        get options() { return this.newDevice && !this.units.some(unit => String(unit.id) === this.newId) ? [this.newDevice, ...this.units] : this.units; },
        label(unit) { return unit.name + ' · ' + unit.serial_number + (unit.rto_serial_number ? ' · RTO ' + unit.rto_serial_number : ''); },
        async loadStock() {
            const sequence = ++this.stockSequence, type = this.type;
            if (!this.source) return;
            this.loadingStock = true; this.error = '';
            try {
                const data = await this.request(config.stockEndpoint, { item_type: type, search: this.search });
                if (sequence === this.stockSequence && type === this.type && this.source) { this.units = data.units; this.stockCount = data.count; }
            } catch (error) { if (sequence === this.stockSequence) this.error = error.message; }
            finally { if (sequence === this.stockSequence) this.loadingStock = false; }
        },
        async verifyNew() {
            const sequence = ++this.verifySequence, id = this.newId, type = this.type;
            this.newDevice = null; this.error = ''; this.verifying = false;
            if (!id || !this.source) return;
            this.verifying = true;
            try {
                const unit = await this.request(config.stockEndpoint, { item_type: type, verify_id: id });
                if (sequence === this.verifySequence && id === this.newId && type === this.type && this.source) {
                    if (Number(unit.id) === Number(this.source.unit.id) || unit.item_type !== type) throw Error('Choose a different available device of the same type.');
                    this.newDevice = unit;
                }
            } catch (error) { if (sequence === this.verifySequence) this.error = error.message; }
            finally { if (sequence === this.verifySequence) this.verifying = false; }
        },
        chooseImage(event) {
            if (this.photo) URL.revokeObjectURL(this.photo);
            this.photo = ''; this.photoName = ''; this.hasPhoto = false; this.error = '';
            const file = event.target.files?.[0];
            if (!file) return;
            if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
                this.error = 'Choose a JPG, PNG or WebP device image up to 5 MB.'; event.target.value = ''; return;
            }
            this.photo = URL.createObjectURL(file); this.photoName = file.name; this.hasPhoto = true;
        },
        validateStep(step) {
            this.error = '';
            if (step === 1 && (!this.source || this.loading)) { this.error = 'Search and verify the original serial before continuing.'; return false; }
            if (step === 2 && (!this.newDevice || this.verifying || this.loadingStock)) { this.error = 'Select and verify a replacement serial from your stock.'; return false; }
            if (step === 3 && (!this.reason.trim() || !this.hasPhoto)) { this.error = 'The returned device image and replacement reason are required.'; return false; }
            const panel = this.$root?.querySelector('[data-replacement-step="' + step + '"]');
            const invalid = panel && [...panel.querySelectorAll('input,select,textarea')].find(field => field.willValidate && !field.checkValidity());
            if (invalid) { this.step = step; this.$nextTick(() => invalid.reportValidity()); return false; }
            return true;
        },
        next() {
            if (!this.validateStep(this.step)) return;
            this.step = Math.min(3, this.step + 1);
            if (this.step === 2) this.loadStock();
        },
        submit(event) {
            if (this.saving) { event.preventDefault(); return; }
            if (this.step < 3) { event.preventDefault(); this.next(); return; }
            for (let step = 1; step <= 3; step++) {
                if (!this.validateStep(step)) { event.preventDefault(); this.step = step; return; }
            }
            this.saving = true;
        },
        destroy() { if (this.photo) URL.revokeObjectURL(this.photo); },
    };
}
