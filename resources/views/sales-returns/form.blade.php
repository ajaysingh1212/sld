<x-layouts::app :title="$title">
    <div class="page-heading"><div><div class="eyebrow">SALES / SERIAL RETURNS</div><h1>Every return, accounted for<span class="heading-dot">.</span></h1><p class="muted">Return the exact devices from a sales invoice and apply the matching customer credit.</p></div><a class="button secondary" href="{{ route('sales-returns.index') }}">Return register</a></div>
    <form method="POST" action="{{ route('sales-returns.store') }}" x-data="salesReturnEditor({{ Js::from(['endpoint'=>route('sales-returns.options'), 'party'=>old('party_id',request('party_id','')), 'invoice'=>old('invoice_id',request('invoice_id','')), 'lines'=>old('lines',[])]) }})" @submit="submit($event)" class="invoice-editor sales-return-editor">
        @csrf
        <input type="hidden" name="submission_token" value="{{ $token }}" />
        <input type="hidden" name="revision" :value="revision" />
        <input type="hidden" name="lines_payload" :value="JSON.stringify(payload)" />
        @if($errors->any())<div class="card form-card validation-errors" role="alert"><strong>Review this return before posting</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <section class="card form-card">
            <div class="section-heading"><div class="return-section-heading"><span class="return-step">01</span><div><h2>Find the original sale</h2><p class="muted">Party → invoice → available serials from that invoice.</p></div></div></div>
            <div class="invoice-header-grid">
                <label class="form-field"><span>Customer / party *</span><select name="party_id" x-model="party" @change="loadInvoices()" required><option value="">Select party</option>@foreach($parties as $party)<option value="{{ $party->id }}">{{ $party->name }}</option>@endforeach</select></label>
                <label class="form-field"><span>Original sales invoice *</span><select name="invoice_id" x-model="invoice" @change="loadLines()" :disabled="!party || loading" required><option value="">Select sales invoice</option><template x-for="bill in invoices" :key="bill.id"><option :value="bill.id" x-text="bill.number+' · '+bill.date+' · '+money(bill.total)"></option></template></select></label>
                <label class="form-field"><span>Return date *</span><input type="date" name="return_date" value="{{ old('return_date',today()->toDateString()) }}" :min="invoiceDate || null" max="9998-12-31" required /><small class="muted">Past and future dates are supported, from the invoice date onward.</small></label>
            </div>
            <p x-show="loading" role="status" class="muted">Checking invoice and current party stock…</p>
        </section>
        <div class="return-metrics" x-show="lines.length" x-cloak>
            <div class="card"><small>ORIGINAL BILL QTY</small><strong x-text="soldQuantity"></strong><span>Units sold</span></div>
            <div class="card"><small>AVAILABLE FROM THIS BILL</small><strong x-text="availableQuantity"></strong><span>In selected party stock</span></div>
            <div class="card"><small>RETURN QUANTITY</small><strong x-text="returnQuantity"></strong><span>Exact serial selection required</span></div>
            <div class="card return-credit-metric"><small>CUSTOMER CREDIT</small><strong x-text="money(credit)"></strong><span>Original price, tax and discount</span></div>
        </div>
        <section class="card form-card">
            <div class="section-heading"><div class="return-section-heading"><span class="return-step">02</span><div><h2>Choose devices to return</h2><p class="muted">Enter the quantity, then select the same number of available serials.</p></div></div></div>
            <template x-for="line in lines" :key="line.line_id">
                <article class="invoice-line return-line">
                    <header><div><strong x-text="line.name"></strong><small class="table-subtext" x-text="line.type.toUpperCase()"></small></div><span class="status posted" x-text="'Bill value '+money(line.amount)"></span></header>
                    <div class="invoice-party-strip"><span>Sold <strong x-text="line.sold"></strong></span><span>Already returned <strong x-text="line.returned"></strong></span><span>Available from this bill <strong x-text="line.available"></strong></span></div>
                    <div class="return-selection-controls">
                        <label class="form-field"><span>Quantity to return</span><input type="number" min="0" :max="line.available" step="1" x-model="line.quantity" @input="changeQuantity(line)" :aria-label="'Return quantity for '+line.name" /></label>
                        <label class="form-field"><span>Find serial / RTO serial</span><input type="search" x-model="line.search" placeholder="Search invoice serials…" :aria-label="'Search serials for '+line.name" /></label>
                        <span class="return-selection-count" :class="{'complete': Number(line.quantity)>0 && line.selected.length===Number(line.quantity)}" x-text="line.selected.length+' / '+line.quantity+' selected'"></span>
                    </div>
                    <div class="stock-serial-picker">
                        <template x-for="serial in filteredSerials(line)" :key="serial.id">
                            <label :class="{'serial-unavailable': !serial.available, 'return-serial-selected': selected(line,serial)}">
                                <input type="checkbox" :checked="selected(line,serial)" :disabled="!canSelect(line,serial)" @change="toggle(line,serial,$event.target.checked)" :aria-label="'Return serial '+serial.serial_number" />
                                <span><strong x-text="serial.serial_number"></strong><small x-show="serial.rto_serial_number" x-text="'RTO · '+serial.rto_serial_number"></small><small x-text="serial.status"></small></span>
                            </label>
                        </template>
                    </div>
                    <p class="muted" x-show="!filteredSerials(line).length">No serials match this search.</p>
                </article>
            </template>
            <div class="empty-state" x-show="!lines.length && !loading"><x-sld-icon name="box" /><strong>Select an invoice to inspect its items</strong><p>Sold quantities, original serials and current return availability will appear here.</p></div>
        </section>
        <section class="card form-card">
            <div class="section-heading"><div class="return-section-heading"><span class="return-step">03</span><div><h2>Review &amp; post return</h2><p class="muted">Selected serials return to the original seller and reduce this invoice's receivable.</p></div></div></div>
            <div class="form-grid"><label class="form-field"><span>Return reference</span><input name="reference" maxlength="150" value="{{ old('reference') }}" placeholder="Customer return / delivery reference" /></label><label class="form-field"><span>Return reason / notes</span><textarea name="notes" maxlength="5000" rows="3">{{ old('notes') }}</textarea></label></div>
            <div class="invoice-total-due"><span>Return credit</span><strong x-text="money(credit)"></strong></div>
            <div class="return-balance-preview" x-show="lines.length"><span>Invoice balance after return</span><strong x-text="money(outstanding-credit)"></strong><span x-show="outstanding-credit<0" class="status posted">Customer credit</span></div>
            <p class="muted">Already recorded payments remain allocated. Any excess becomes customer credit. Stock and availability are checked again when you post.</p>
            <p class="field-error" x-show="error" x-text="error" role="alert"></p>
            <div class="form-footer"><span class="muted" x-show="saving">Posting return…</span><button type="submit" class="action-icon" title="Post sales return" aria-label="Post sales return" :disabled="saving || loading || !payload.length"><x-sld-icon name="save" /></button></div>
        </section>
    </form>
</x-layouts::app>
