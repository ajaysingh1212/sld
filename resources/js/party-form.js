export function createPartyWizard(config) {
    return {
        step: config.initialStep || 1, type: config.type || 'buyer', role: config.role || '',
        district: config.district || '', city: config.city || '', cities: config.cities || [],
        citySearch: '', loading: false, locationError: false, gstRegistration: 'unregistered', openingBalance: 0,
        init() {
            this.gstRegistration = this.$root.elements.gst_registration.value;
            this.openingBalance = this.$root.elements.opening_balance.value;
            this.$watch('type', () => { this.step = Math.min(this.step, this.totalSteps); });
            this.$nextTick(() => {
                const error = this.$root.querySelector('[aria-invalid="true"]');
                if (error) { this.step = Number(error.closest('[data-step]').dataset.step); }
            });
        },
        get totalSteps() { return this.type === 'party' ? 4 : 3; },
        get filteredCities() {
            const term = this.citySearch.trim().toLowerCase();
            return this.cities.filter(place => place === this.city || !term || place.toLowerCase().includes(term));
        },
        async loadCities() {
            const selectedDistrict = this.district;
            this.city = ''; this.cities = []; this.citySearch = ''; this.locationError = false;
            if (!selectedDistrict) { this.loading = false; return; }
            this.loading = true;
            try {
                const response = await fetch(config.endpoint + '?district=' + encodeURIComponent(selectedDistrict), { headers: { Accept: 'application/json' } });
                if (!response.ok) { throw new Error('Unable to load locations'); }
                const places = await response.json();
                if (this.district === selectedDistrict) { this.cities = places; }
            } catch {
                if (this.district === selectedDistrict) { this.locationError = true; }
            } finally {
                if (this.district === selectedDistrict) { this.loading = false; }
            }
        },
        validateStep(step) {
            if (step === 2 && (this.loading || this.locationError)) { return false; }
            const panel = this.$root.querySelector('[data-step="' + step + '"]');
            const invalid = [...panel.querySelectorAll('input, select, textarea')].find(field => !field.disabled && !field.checkValidity());
            if (invalid) { invalid.reportValidity(); return false; }
            return true;
        },
        next() { if (this.validateStep(this.step)) { this.step = Math.min(this.step + 1, this.totalSteps); } },
        goTo(target) { if (target <= this.step) { this.step = target; } else if (target === this.step + 1) { this.next(); } },
        submit(event) {
            if (this.step < this.totalSteps) {
                event.preventDefault(); this.next(); return;
            }
            for (let step = 1; step <= this.totalSteps; step++) {
                const panel = this.$root.querySelector('[data-step="' + step + '"]');
                const invalid = [...panel.querySelectorAll('input, select, textarea')].find(field => !field.disabled && !field.checkValidity());
                if (invalid || (step === 2 && (this.loading || this.locationError))) {
                    event.preventDefault(); this.step = step;
                    this.$nextTick(() => invalid?.reportValidity());
                    return;
                }
            }
        },
    };
}
