export function activationExpiry(value) {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(value || '')) return '';
    const date = new Date(value + 'T00:00:00Z');
    if (Number.isNaN(date.getTime()) || date.toISOString().slice(0, 10) !== value) return '';
    date.setUTCDate(date.getUTCDate() + 365);
    return date.toISOString().slice(0, 10);
}

export function createActivationWizard(config) {
    return {
        step: config.step || 1, admin: config.admin, editing: config.editing,
        role: String(config.role || ''), party: String(config.party || ''), serial: String(config.serial || ''),
        activationDate: config.date || '', district: config.district || '', city: config.city || '',
        customerName: config.customerName || '', vehicle: config.vehicle || '',
        parties: [], serials: [], cities: config.cities || [], device: config.device || null,
        stockCount: 0, search: '', loadingParties: false, loadingSerials: false, checkingSerial: false,
        loadingCities: false, serialVerified: Boolean(config.editing), partyError: '', serialError: '', cityError: '', message: '', saving: false,
        get expiry() { return activationExpiry(this.activationDate); },
        get serialOptions() { return this.device && String(this.device.id) === String(this.serial) && !this.serials.some(row => String(row.id) === String(this.serial)) ? [this.device, ...this.serials] : this.serials; },
        serialLabel(row) { return row.item_name + ' · ' + row.type + ' · SKU ' + row.serial_number + (row.rto_serial_number ? ' · RTO ' + row.rto_serial_number : ''); },
        init() {
            if (this.editing) return;
            if (this.admin && this.role) this.loadParties(false);
            else if (!this.admin) this.loadSerials(false);
        },
        clearDevice() { this.serial = ''; this.device = null; this.serials = []; this.serialVerified = false; this.serialError = ''; this.stockCount = 0; this.search = ''; this.checkingSerial = false; this.loadingSerials = false; this._verification = (this._verification || 0) + 1; this._stockRequest = (this._stockRequest || 0) + 1; },
        async loadParties(reset = true) {
            const role = this.role;
            if (reset) { this.party = ''; this.clearDevice(); }
            this.parties = []; this.partyError = '';
            if (!role) { this.loadingParties = false; return; }
            this.loadingParties = true;
            try {
                const response = await fetch(config.partiesEndpoint + '?' + new URLSearchParams({ role_id: role }), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw Error();
                const parties = await response.json();
                if (this.role === role) { this.parties = parties; if (this.party) await this.loadSerials(false); }
            } catch { if (this.role === role) this.partyError = 'Parties could not load. Select the role again to retry.'; }
            finally { if (this.role === role) this.loadingParties = false; }
        },
        stockParams() {
            const params = new URLSearchParams({ search: this.search });
            if (this.admin) { params.set('party_id', this.party); params.set('role_id', this.role); }
            return params;
        },
        async loadSerials(reset = true) {
            if (reset) this.clearDevice();
            if (this.editing || (this.admin && !this.party)) return;
            const party = this.party, request = (this._stockRequest || 0) + 1;
            this._stockRequest = request; this.loadingSerials = true; this.serialError = '';
            try {
                const response = await fetch(config.serialsEndpoint + '?' + this.stockParams(), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw Error();
                const data = await response.json();
                if (party === this.party && request === this._stockRequest) {
                    this.serials = data.serials; this.stockCount = data.count;
                    if (this.serial && !this.serialVerified) await this.verifySerial();
                }
            } catch { if (request === this._stockRequest) this.serialError = 'Available devices could not load. Retry before continuing.'; }
            finally { if (request === this._stockRequest) this.loadingSerials = false; }
        },
        async verifySerial() {
            const serial = this.serial, party = this.party, role = this.role, request = (this._verification || 0) + 1;
            this._verification = request;
            this.serialVerified = false; this.serialError = ''; this.device = null;
            if (!serial) return;
            this.checkingSerial = true;
            const params = this.stockParams(); params.delete('search'); params.set('verify_id', serial);
            try {
                const response = await fetch(config.serialsEndpoint + '?' + params, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw Error();
                const device = await response.json();
                if (request === this._verification && serial === this.serial && party === this.party && role === this.role) { this.device = device; this.serialVerified = true; }
            } catch {
                if (request === this._verification && serial === this.serial && party === this.party && role === this.role) this.serialError = 'This serial is unavailable or no longer belongs to this party. Refresh the devices.';
            } finally { if (request === this._verification && serial === this.serial && party === this.party && role === this.role) this.checkingSerial = false; }
        },
        async loadCities() {
            const district = this.district;
            this.city = ''; this.cities = []; this.cityError = '';
            if (!district) { this.loadingCities = false; return; }
            this.loadingCities = true;
            try {
                const response = await fetch(config.citiesEndpoint + '?' + new URLSearchParams({ district }), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw Error();
                const cities = await response.json(); if (district === this.district) this.cities = cities;
            } catch { if (district === this.district) this.cityError = 'Cities could not load. Select the district again to retry.'; }
            finally { if (district === this.district) this.loadingCities = false; }
        },
        validateStep(step) {
            this.message = '';
            if (step === 1 && (!this.serialVerified || this.loadingParties || this.loadingSerials || this.checkingSerial || this.serialError)) {
                this.message = 'Choose and verify a serial from the selected party stock.'; return false;
            }
            if (step === 2 && (this.loadingCities || this.cityError)) { this.message = 'Load and select the customer city before continuing.'; return false; }
            const panel = this.$root.querySelector('[data-activation-step="' + step + '"]');
            const invalid = [...panel.querySelectorAll('input, select, textarea')].find(field => field.willValidate && !field.checkValidity());
            if (invalid) { this.step = step; this.$nextTick(() => invalid.reportValidity()); return false; }
            return true;
        },
        next() { if (this.validateStep(this.step)) this.step = Math.min(3, this.step + 1); },
        goTo(step) { if (step < this.step) this.step = step; else if (step === this.step + 1) this.next(); },
        submit(event) {
            if (this.saving) { event.preventDefault(); return; }
            if (this.step < 3) { event.preventDefault(); this.next(); return; }
            for (let step = 1; step <= 3; step++) {
                if (!this.validateStep(step)) { event.preventDefault(); this.step = step; return; }
            }
            this.saving = true;
        },
    };
}
