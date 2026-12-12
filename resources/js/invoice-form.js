export const toPaise = value => Math.round((Number(value) || 0) * 100);
export const money = value => (value / 100).toLocaleString('en-IN', { style: 'currency', currency: 'INR' });
export function invoiceTotals(lines, overallDiscount = 0) {
    let rows = lines.map(line => {
        const base = Math.round(toPaise(line.gst_price) * Number(line.quantity || 0) / 1.18);
        const cash = toPaise(line.cash_price) * Number(line.quantity || 0), subtotal = base + cash;
        const discount = line.discount_mode === 'amount' ? toPaise(line.discount_value) : Math.round(subtotal * Number(line.discount_value || 0) / 100);
        return { gross: toPaise(line.gst_price) * Number(line.quantity || 0), base, cash, subtotal, discount: Math.min(subtotal, discount), net: Math.max(0, subtotal - discount), taxRate: toPaise(line.tax_rate ?? 18) };
    });
    let remainingWeight = rows.reduce((sum, row) => sum + row.net, 0), remaining = Math.min(remainingWeight, toPaise(overallDiscount));
    rows = rows.map(row => {
        const share = remainingWeight > 0 ? Math.round(remaining * row.net / remainingWeight) : 0;
        remaining -= share; remainingWeight -= row.net;
        const discount = row.discount + share, baseDiscount = row.subtotal > 0 ? Math.round(discount * (row.base / row.subtotal)) : 0;
        const taxable = row.base - baseDiscount, cash = row.cash - (discount - baseDiscount), tax = discount === 0 && row.taxRate === 1800 ? row.gross - row.base : Math.round(taxable * row.taxRate / 10000);
        return { taxable, cash, tax, discount, total: taxable + cash + tax };
    });
    return { rows, taxable: rows.reduce((sum, row) => sum + row.taxable, 0), cash: rows.reduce((sum, row) => sum + row.cash, 0), tax: rows.reduce((sum, row) => sum + row.tax, 0), discount: rows.reduce((sum, row) => sum + row.discount, 0), total: rows.reduce((sum, row) => sum + row.total, 0) };
}
const blankLine = () => ({ item_id: '', item_type: '', description: '', unit: 'pcs', quantity: 1, gst_price: 0, cash_price: 0, tax_rate: 18, discount_mode: 'percent', discount_value: 0, serials: [{ serial_number: '', rto_serial_number: '' }], stock_unit_ids: [], options: [], search: '', loading: false, error: false });
export function createInvoiceEditor(config) {
    return {
        lines: (config.lines?.length ? config.lines : [blankLine()]).map(line => ({ ...blankLine(), ...line, stock_unit_ids: (line.stock_unit_ids || []).map(String), locked_ids: (line.locked_ids || []).map(String) })),
        overallDiscount: config.overallDiscount || 0, party: config.party || '', paymentType: config.paymentType || 'credit', partyInfo: null, partyError: false, saving: false,
        money,
        get totals() { return invoiceTotals(this.lines, this.overallDiscount); },
        get payload() { return this.lines.map(({ options, loading, error, search, _request, locked_ids, ...line }) => {
            if (config.draft) { const {serials, stock_unit_ids, ...draftLine} = line; return draftLine; }
            if (config.sale) { const {serials, ...saleLine} = line; return saleLine; }
            return line;
        }); },
        init() { this.lines.forEach(line => { if (!config.draft) this.resize(line); if (config.sale && !config.draft && line.item_id) this.loadSerials(line); }); if (this.party) this.loadParty(); },
        addLine() { this.lines.push({ ...blankLine(), locked_ids: [] }); },
        removeLine(index) { if (this.lines.length > 1 && !this.lines[index].locked_ids?.length) this.lines.splice(index, 1); },
        chooseItem(line) {
            const item = config.items[line.item_id]; line.gst_price = item?.gst || 0; line.cash_price = item?.cash || 0;
            line.stock_unit_ids = []; line.locked_ids = []; line.options = []; this.loadSerials(line);
        },
        chooseType(line) {
            line.stock_unit_ids = []; line.locked_ids = []; line.options = [];
            if (line.item_type !== 'fuel') line.serials.forEach(serial => { serial.rto_serial_number = ''; });
            this.loadSerials(line);
        },
        available(line) {
            const counts = config.items[line.item_id]?.stock || {};
            const total = line.item_type ? Number(counts[line.item_type] || 0) : Object.values(counts).reduce((sum, count) => sum + Number(count), 0);
            const elsewhere = this.lines.filter(other => other !== line && String(other.item_id) === String(line.item_id) && (!line.item_type || other.item_type === line.item_type))
                .reduce((sum, other) => sum + other.stock_unit_ids.length, 0);
            return Math.max(0, total - elsewhere);
        },
        serialDisabled(line, serial) {
            const id = String(serial.id);
            return (serial.invoice_line_id && String(serial.invoice_line_id) !== String(line.id)) || line.locked_ids?.includes(id) || this.lines.some(other => other !== line && other.stock_unit_ids.includes(id))
                || (!line.stock_unit_ids.includes(id) && line.stock_unit_ids.length >= Number(line.quantity));
        },
        toggleSerial(line, serial, checked) {
            const id = String(serial.id);
            if (this.serialDisabled(line, serial)) return;
            line.stock_unit_ids = checked ? [...new Set([...line.stock_unit_ids, id])] : line.stock_unit_ids.filter(value => value !== id);
        },
        resize(line) {
            if (config.draft) return;
            const count = Number(line.quantity);
            if (!Number.isInteger(count) || count < 1 || count > 500) return;
            if (config.sale) {
                const locked = line.locked_ids || [];
                if (count < locked.length) line.quantity = locked.length;
                line.stock_unit_ids = [...locked, ...line.stock_unit_ids.filter(id => !locked.includes(id))].slice(0, Math.max(count, locked.length));
                return;
            }
            while (line.serials.length < count) line.serials.push({ serial_number: '', rto_serial_number: '' });
            line.serials = line.serials.slice(0, count);
        },
        async loadSerials(line) {
            if (!config.sale || config.draft || !line.item_id || !line.item_type) return;
            const item = line.item_id, type = line.item_type, request = (line._request || 0) + 1;
            line._request = request; line.loading = true; line.error = false;
            const params = new URLSearchParams({ item_type: type, search: line.search });
            if (config.invoiceId) params.set('invoice_id', config.invoiceId);
            try {
                const response = await fetch(config.serialEndpoint.replace('__ITEM__', item) + '?' + params, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw Error();
                const values = await response.json();
                if (request === line._request && item === line.item_id && type === line.item_type) {
                    line.options = values;
                    line.locked_ids = values.filter(serial => serial.locked && line.stock_unit_ids.includes(String(serial.id))).map(serial => String(serial.id));
                }
            } catch { if (request === line._request) line.error = true; }
            finally { if (request === line._request) line.loading = false; }
        },
        async loadParty() {
            const selected = this.party; this.partyInfo = null; this.partyError = false; if (!selected) return;
            try {
                const response = await fetch(config.partyEndpoint.replace('__PARTY__', selected), { headers: { Accept: 'application/json' } });
                if (!response.ok) throw Error();
                const data = await response.json(); if (selected === this.party) this.partyInfo = data;
            } catch { if (selected === this.party) this.partyError = true; }
        },
        submit(event) {
            if (this.saving) { event.preventDefault(); return; }
            const invalid = [...this.$root.querySelectorAll('input, select, textarea')].find(field => field.willValidate && !field.checkValidity());
            const ids = this.lines.flatMap(line => line.stock_unit_ids);
            const badSerials = config.sale && !config.draft && (new Set(ids).size !== ids.length || this.lines.some(line => line.stock_unit_ids.length !== Number(line.quantity) || line.loading || line.error));
            if (invalid || badSerials) {
                event.preventDefault(); invalid?.reportValidity();
                if (badSerials) window.alert('Select the exact number of unique available serials for every sales line.');
                return;
            }
            this.saving = true;
        },
    };
}
export function createPaymentEditor(config) {
    return { party: config.party || '', selected: config.invoice || '', amount: config.amount || '', invoices: [], partyInfo: null, loading: false, error: false, money,
        get invoice() { return this.invoices.find(invoice => String(invoice.id) === String(this.selected)); },
        init() { if (this.party) this.loadInvoices(); },
        async loadInvoices() {
            const party = this.party; this.invoices = []; this.partyInfo = null; this.loading = true; this.error = false;
            try { const response = await fetch(config.endpoint + '?party_id=' + encodeURIComponent(party), { headers: { Accept: 'application/json' } }); if (!response.ok) throw Error(); const invoices = await response.json(); if (this.party === party) this.invoices = invoices; if (config.partyEndpoint) { const summary = await fetch(config.partyEndpoint.replace('__PARTY__', party), { headers: { Accept: 'application/json' } }); if (!summary.ok) throw Error(); const data = await summary.json(); if (this.party === party) this.partyInfo = data; } }
            catch { if (this.party === party) this.error = true; } finally { if (this.party === party) this.loading = false; }
        },
        fullPayment() { if (this.invoice) this.amount = (this.invoice.outstanding / 100).toFixed(2); },
    };
}

export function createPurchaseReturnEditor(config) {
 return { party: config.party || '', invoice: config.invoice || '', invoices: [], lines: [], loading: false, error: '', saving: false, money,
  get payload() { return this.lines.filter(l=>Number(l.quantity)>0).map(l=>({line_id:l.line_id, quantity:Number(l.quantity), stock_unit_ids:l.selected})); },
  get credit() { return this.lines.reduce((sum,l)=>sum+Math.round(l.amount*(l.returned+Number(l.quantity||0))/l.purchased)-Math.round(l.amount*l.returned/l.purchased),0); },
  init() { if(this.party) this.loadInvoices(); },
  async loadInvoices() { const party=this.party; this.invoices=[]; this.lines=[]; this.error=''; if(!party) return; this.loading=true;
   try { const r=await fetch(config.endpoint+'?party_id='+encodeURIComponent(party),{headers:{Accept:'application/json'}}); if(!r.ok) throw Error(); const data=await r.json(); if(this.party===party) { this.invoices=data; if(this.invoice) await this.loadLines(); } } catch { if(this.party===party) this.error='Purchases could not load. Select the party again to retry.'; } finally { if(this.party===party) this.loading=false; }
  },
  async loadLines() { const invoice=this.invoice, party=this.party; this.lines=[]; this.error=''; if(!invoice) return; this.loading=true;
   try { const r=await fetch(config.endpoint+'?party_id='+encodeURIComponent(party)+'&invoice_id='+encodeURIComponent(invoice),{headers:{Accept:'application/json'}}); if(!r.ok) throw Error(); const data=await r.json(); if(this.invoice===invoice && this.party===party) this.lines=data; } catch { if(this.invoice===invoice) this.error='Invoice details could not load. Select the invoice again to retry.'; } finally { if(this.invoice===invoice) this.loading=false; }
  },
  submit(event) { if(this.saving || this.loading || !this.payload.length || this.payload.some(l=>l.quantity!==l.stock_unit_ids.length)) { event.preventDefault(); this.error='Select exactly one available serial per unit being returned.'; return; } this.saving=true; }
 };
}
