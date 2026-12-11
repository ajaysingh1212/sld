export function createSalesReturnEditor(config = {}) {
    return {
        party: String(config.party || ''), invoice: String(config.invoice || ''), invoices: [], lines: [],
        revision: '', invoiceDate: '', outstanding: 0, loading: false, saving: false, error: '', sequence: 0,
        async init() { if (this.party) await this.loadInvoices(true); },
        money(paise) { return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR' }).format((Number(paise) || 0) / 100); },
        async request(params) {
            const response = await fetch(config.endpoint + '?' + new URLSearchParams(params), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error('Unable to load invoice stock. Refresh and try again.');
            return response.json();
        },
        async loadInvoices(restore = false) {
            const remembered = restore ? this.invoice : '';
            const sequence = ++this.sequence;
            const party = this.party;
            this.invoice = ''; this.invoices = []; this.lines = []; this.revision = ''; this.invoiceDate = ''; this.outstanding = 0; this.error = ''; this.loading = false;
            if (!party) return;
            this.loading = true;
            try {
                const invoices = await this.request({ party_id: party });
                if (sequence !== this.sequence || party !== this.party) return;
                this.invoices = invoices; this.loading = false;
                if (remembered && invoices.some(bill => String(bill.id) === remembered)) {
                    this.invoice = remembered;
                    await this.loadLines(true);
                }
            } catch (error) {
                if (sequence === this.sequence) this.error = error.message;
            } finally { if (sequence === this.sequence) this.loading = false; }
        },
        async loadLines(restore = false) {
            const sequence = ++this.sequence;
            const party = this.party, invoice = this.invoice;
            this.lines = []; this.revision = ''; this.invoiceDate = ''; this.outstanding = 0; this.error = ''; this.loading = false;
            if (!party || !invoice) return;
            this.loading = true;
            try {
                const data = await this.request({ party_id: party, invoice_id: invoice });
                if (sequence !== this.sequence || party !== this.party || invoice !== this.invoice) return;
                this.revision = data.revision; this.invoiceDate = data.date; this.outstanding = data.outstanding;
                this.lines = data.lines.map(line => ({ ...line, quantity: 0, selected: [], search: '' }));
                if (restore) {
                    for (const input of config.lines || []) {
                        const line = this.lines.find(row => Number(row.line_id) === Number(input.line_id));
                        if (!line) continue;
                        line.quantity = input.quantity;
                        line.selected = (input.stock_unit_ids || []).map(Number).filter(id => line.serials.some(serial => Number(serial.id) === id && serial.available));
                        this.changeQuantity(line);
                    }
                }
            } catch (error) {
                if (sequence === this.sequence) this.error = error.message;
            } finally { if (sequence === this.sequence) this.loading = false; }
        },
        changeQuantity(line) {
            line.quantity = Math.max(0, Math.min(Number(line.available), Math.floor(Number(line.quantity) || 0)));
            line.selected = line.selected.filter(id => line.serials.some(serial => Number(serial.id) === Number(id) && serial.available)).slice(0, line.quantity);
            this.error = '';
        },
        selected(line, serial) { return line.selected.includes(Number(serial.id)); },
        canSelect(line, serial) { return serial.available && (this.selected(line, serial) || line.selected.length < Number(line.quantity)); },
        toggle(line, serial, checked) {
            const id = Number(serial.id);
            if (!checked) { line.selected = line.selected.filter(value => value !== id); return; }
            if (this.canSelect(line, serial) && !this.selected(line, serial)) line.selected.push(id);
        },
        filteredSerials(line) {
            const query = line.search.trim().toLowerCase();
            return line.serials.filter(serial => (serial.serial_number + ' ' + (serial.rto_serial_number || '')).toLowerCase().includes(query));
        },
        get soldQuantity() { return this.lines.reduce((sum, line) => sum + Number(line.sold), 0); },
        get availableQuantity() { return this.lines.reduce((sum, line) => sum + Number(line.available), 0); },
        get returnQuantity() { return this.lines.reduce((sum, line) => sum + Number(line.quantity || 0), 0); },
        get credit() {
            return this.lines.reduce((sum, line) => sum + line.serials.filter(serial => this.selected(line, serial)).reduce((value, serial) => value + Number(serial.credit_paise), 0), 0);
        },
        get payload() { return this.lines.filter(line => Number(line.quantity) > 0).map(line => ({ line_id: line.line_id, quantity: Number(line.quantity), stock_unit_ids: line.selected.map(Number) })); },
        submit(event) {
            this.error = '';
            if (this.saving || this.loading || !this.revision || !this.payload.length) {
                event.preventDefault(); return;
            }
            const seen = new Set();
            for (const line of this.lines) {
                const quantity = Number(line.quantity);
                if (!Number.isInteger(quantity) || quantity < 0 || quantity > line.available || line.selected.length !== quantity) {
                    this.error = 'Select exactly one available serial for every unit to return.'; break;
                }
                for (const id of line.selected) {
                    if (seen.has(Number(id)) || !line.serials.some(serial => Number(serial.id) === Number(id) && serial.available)) {
                        this.error = 'Selected serials must be unique and available against this invoice.'; break;
                    }
                    seen.add(Number(id));
                }
                if (this.error) break;
            }
            if (this.error) { event.preventDefault(); return; }
            this.saving = true;
        },
    };
}
