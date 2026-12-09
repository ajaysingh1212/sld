<?php

use App\Actions\Inventory\InvoiceTotals;
use App\Models\BankAccount;
use App\Models\BankEntry;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Party;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $this->actingAs($this->admin);
    $this->post(route('items.store'), ['name' => 'Invoice device', 'purchase_gst' => 3000, 'purchase_cash' => 1000, 'sales_gst' => 4000, 'sales_cash' => 1000])->assertSessionHasNoErrors();
    $this->item = BusinessRecord::query()->where('module', 'items')->sole();
    $this->partyRecord = BusinessRecord::factory()->create(['module' => 'parties', 'name' => 'Supplier Bihar', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $this->party = Party::query()->where('business_record_id', $this->partyRecord->id)->sole();
    $this->party->update(['opening_balance_paise' => 123400, 'opening_balance_type' => 'payable']);
    $bankRecord = BusinessRecord::factory()->create(['module' => 'bank-accounts', 'name' => 'Operations bank', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id, 'rate_paise' => 10000000]);
    $this->bank = BankAccount::query()->where('business_record_id', $bankRecord->id)->sole();
    $this->line = ['item_id' => $this->item->id, 'item_type' => 'fuel', 'quantity' => 2, 'gst_price' => 3000, 'cash_price' => 1000, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0, 'serials' => [['serial_number' => 'PUR-001', 'rto_serial_number' => 'RTO-001'], ['serial_number' => 'PUR-002', 'rto_serial_number' => 'RTO-002']]];
    $this->input = ['submission_token' => (string) Str::uuid(), 'party_id' => $this->partyRecord->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [$this->line]];
});

test('multi line purchase records invoice exact serial quantities and payable without changing opening', function () {
    $line = array_replace($this->line, ['quantity' => 1, 'item_type' => 'electric', 'serials' => [['serial_number' => 'PUR-003']]]);
    $this->post(route('invoices.store', ['module' => 'purchase']), array_replace($this->input, ['lines' => [$this->line, $line]]))->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->total_paise)->toBe(1200000)->and($invoice->lines()->count())->toBe(2);
    expect(StockUnit::query()->count())->toBe(3)->and(StockUnit::query()->sum('cost_paise'))->toBe(1200000);
    expect($this->party->financialSummary($this->admin)['payable'])->toBe(1200000);
    expect($this->party->fresh()->opening_balance_paise)->toBe(123400);
    $this->get(route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id]))->assertOk()->assertSee('RTO-001');
    $this->get(route('parties.show', $this->partyRecord->id))->assertOk()->assertSee('Party ledger')->assertSee('12,000.00');
});

test('invoice payments support repeated partial settlements bank entries and idempotent retries', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $payment = ['submission_token' => (string) Str::uuid(), 'party_id' => $this->partyRecord->id, 'invoice_id' => $invoice->id, 'bank_account_id' => $this->bank->id, 'amount' => 600, 'payment_date' => today()->toDateString()];
    $this->post(route('payments.store', ['module' => 'payout']), $payment)->assertSessionHasNoErrors();
    $this->post(route('payments.store', ['module' => 'payout']), $payment)->assertSessionHasNoErrors();
    $this->post(route('payments.store', ['module' => 'payout']), array_replace($payment, ['submission_token' => (string) Str::uuid(), 'amount' => 1000]))->assertSessionHasNoErrors();
    expect($invoice->fresh()->paid_paise)->toBe(160000)->and($invoice->fresh()->outstanding())->toBe(640000);
    expect($this->bank->fresh()->balance_paise)->toBe(9840000)->and(InvoicePayment::query()->count())->toBe(2)->and(BankEntry::query()->sum('amount_paise'))->toBe(-160000);
    expect($this->party->fresh()->opening_balance_paise)->toBe(123400);
    $this->getJson(route('payments.options', ['module' => 'payout', 'party_id' => $this->partyRecord->id]))->assertOk()->assertJsonFragment(['outstanding' => 640000]);
});

test('overpayment insufficient funds wrong direction and incorrect party cannot mutate balances', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $payment = ['submission_token' => (string) Str::uuid(), 'party_id' => $this->partyRecord->id, 'invoice_id' => $invoice->id, 'bank_account_id' => $this->bank->id, 'amount' => 9000, 'payment_date' => today()->toDateString()];
    $this->post(route('payments.store', ['module' => 'payout']), $payment)->assertSessionHasErrors('amount');
    $this->bank->update(['balance_paise' => 1]);
    $this->post(route('payments.store', ['module' => 'payout']), array_replace($payment, ['amount' => 100]))->assertSessionHasErrors('bank_account_id');
    $this->post(route('payments.store', ['module' => 'payment-in']), array_replace($payment, ['amount' => 100]))->assertSessionHasErrors('invoice_id');
    $this->assertDatabaseCount('invoice_payments', 0);
    $this->assertDatabaseCount('bank_entries', 0);
    expect($invoice->fresh()->paid_paise)->toBe(0);
});

test('duplicate purchase serials missing fuel RTO and wrong counts rollback the whole invoice', function () {
    $invalid = $this->line;
    $invalid['serials'][1]['serial_number'] = 'pur-001';
    $this->post(route('invoices.store', ['module' => 'purchase']), array_replace($this->input, ['lines' => [$invalid]]))->assertSessionHasErrors('lines.0.serials');
    $invalid = $this->line;
    unset($invalid['serials'][0]['rto_serial_number']);
    $this->post(route('invoices.store', ['module' => 'purchase']), array_replace($this->input, ['lines' => [$invalid]]))->assertSessionHasErrors('lines.0.serials');
    $invalid = $this->line;
    $invalid['quantity'] = 3;
    $this->post(route('invoices.store', ['module' => 'purchase']), array_replace($this->input, ['lines' => [$invalid]]))->assertSessionHasErrors('lines.0.serials');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('stock_units', 0);
});

test('changing GST rate preserves base and both discounts reduce allocated components correctly', function () {
    $calculator = new InvoiceTotals;
    $at18 = $calculator->calculate([$this->line], 0);
    $at28 = $calculator->calculate([array_replace($this->line, ['tax_rate' => 28])], 0);
    expect($at18['total_paise'])->toBe(800000)->and($at28['taxable_paise'])->toBe($at18['taxable_paise'])->and($at28['total_paise'])->toBeGreaterThan($at18['total_paise']);
    $discounted = $calculator->calculate([array_replace($this->line, ['discount_value' => 10])], 10000);
    expect($discounted['total_paise'])->toBeLessThan(720000);
    expect($discounted['total_paise'])->toBe($discounted['taxable_paise'] + $discounted['tax_paise'] + $discounted['cash_paise']);
});

test('sales transfer the same serial to the customer account and payment in increases the bank', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $customer = User::factory()->for(Role::factory()->create(['permissions' => ['current-stocks' => ['view'], 'sales-invoice' => ['create']]]))->create();
    $customerRecord = BusinessRecord::factory()->create(['module' => 'parties', 'name' => 'Customer account', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    Party::query()->where('business_record_id', $customerRecord->id)->update(['user_id' => $customer->id, 'type' => 'party']);
    $unit = StockUnit::query()->where('serial_number', 'PUR-001')->sole();
    $line = array_replace($this->line, ['quantity' => 1, 'gst_price' => 4000, 'stock_unit_ids' => [$unit->id], 'serials' => []]);
    $saleInput = array_replace($this->input, ['submission_token' => (string) Str::uuid(), 'party_id' => $customerRecord->id, 'lines' => [$line]]);
    $this->post(route('invoices.store', ['module' => 'sales-invoice']), $saleInput)->assertSessionHasNoErrors();
    $sale = Invoice::query()->where('kind', 'sale')->sole();
    expect($unit->fresh()->holder_party_id)->toBe($customerRecord->id)->and($unit->fresh()->cost_paise)->toBe(500000);
    $this->get(route('inventory.current'))->assertViewHas('quantity', 1)->assertViewHas('valuation', 400000);
    $this->post(route('invoices.store', ['module' => 'sales-invoice']), array_replace($saleInput, ['submission_token' => (string) Str::uuid()]))->assertSessionHasErrors('lines.0.stock_unit_ids');
    $this->post(route('payments.store', ['module' => 'payment-in']), ['submission_token' => (string) Str::uuid(), 'party_id' => $customerRecord->id, 'invoice_id' => $sale->id, 'bank_account_id' => $this->bank->id, 'amount' => 500, 'payment_date' => today()->toDateString()])->assertSessionHasNoErrors();
    expect($this->bank->fresh()->balance_paise)->toBe(10050000);
    $this->actingAs($customer)->get(route('inventory.current', ['mode' => 'serials']))->assertOk()->assertViewHas('quantity', 1)->assertSee('PUR-001')->assertSee('RTO-001');
});

test('retrying an invoice token cannot double stock or liability', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseCount('stock_units', 2);
});

test('pay now posts the full allocation atomically and missing funds roll back invoice and serials', function () {
    $data = array_replace($this->input, ['payment_type' => 'cash', 'bank_account_id' => $this->bank->id]);
    $this->bank->update(['balance_paise' => 0]);
    $this->post(route('invoices.store', ['module' => 'purchase']), $data)->assertSessionHasErrors('bank_account_id');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('stock_units', 0);
    $this->bank->update(['balance_paise' => 10000000]);
    $this->post(route('invoices.store', ['module' => 'purchase']), $data)->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->outstanding())->toBe(0)->and($this->bank->fresh()->balance_paise)->toBe(9200000);
    $this->assertDatabaseCount('invoice_payments', 1);
});

test('private invoices bank accounts and payment allocations are protected from other users', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $role = Role::factory()->create(['permissions' => ['purchase' => ['view'], 'payout' => ['create']]]);
    $other = User::factory()->for($role)->create();
    $this->actingAs($other)->get(route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id]))->assertNotFound();
    $this->post(route('payments.store', ['module' => 'payout']), ['submission_token' => (string) Str::uuid(), 'party_id' => $this->partyRecord->id, 'invoice_id' => $invoice->id, 'bank_account_id' => $this->bank->id, 'amount' => 100, 'payment_date' => today()->toDateString()])->assertNotFound();
    expect($invoice->fresh()->paid_paise)->toBe(0)->and($this->bank->fresh()->balance_paise)->toBe(10000000);
});

test('invoice payment and bank pages render with current forms and filters', function () {
    foreach (['purchase', 'sales-invoice'] as $module) {
        $this->get(route('invoices.create', ['module' => $module]))->assertOk()->assertSee('Invoice items');
        $this->get(route('invoices.index', ['module' => $module]))->assertOk();
    }
    foreach (['payout', 'payment-in'] as $module) {
        $this->get(route('payments.create', ['module' => $module]))->assertOk();
        $this->get(route('payments.index', ['module' => $module]))->assertOk();
    }
    $this->get(route('banks.index'))->assertOk();
    $this->get(route('banks.create'))->assertOk();
    $this->get(route('banks.entries'))->assertOk();
});
