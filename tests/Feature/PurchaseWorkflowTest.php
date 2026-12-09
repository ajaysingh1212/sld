<?php

use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Party;
use App\Models\PurchaseDocument;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $this->actingAs($this->admin);
    $this->post(route('items.store'), ['name' => 'Purchase GPS', 'purchase_gst' => 3000, 'purchase_cash' => 1000, 'sales_gst' => 4000, 'sales_cash' => 1000])->assertSessionHasNoErrors();
    $this->item = BusinessRecord::query()->where('module', 'items')->sole();
    $this->supplier = BusinessRecord::factory()->create(['module' => 'parties', 'name' => 'Bihar supplier', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $this->line = ['item_id' => $this->item->id, 'item_type' => 'fuel', 'quantity' => 2, 'gst_price' => 3000, 'cash_price' => 1000, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0, 'serials' => [['serial_number' => 'P001', 'rto_serial_number' => 'R001'], ['serial_number' => 'P002', 'rto_serial_number' => 'R002']]];
    $this->input = ['submission_token' => (string) Str::uuid(), 'party_id' => $this->supplier->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [$this->line]];
});

test('purchase planning saves and revises drafts without stock or financial posting', function (string $module) {
    $input = $this->input;
    unset($input['lines'][0]['serials']);
    $this->post(route('purchase-documents.store', ['module' => $module]), $input)->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    expect($doc->total_paise)->toBe(800000)->and($doc->status)->toBe('draft');
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('stock_units', 0);
    expect(Party::query()->sole()->financialSummary($this->admin)['payable'])->toBe(0);
    $this->post(route('purchase-documents.store', ['module' => $module]), $input)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('purchase_documents', 1);
    $this->get(route('purchase-documents.show', ['module' => $module, 'document' => $doc->id]))->assertOk()->assertSee('Convert to purchase')->assertSee('Print / PDF');
    $this->get(route('purchase-documents.edit', ['module' => $module, 'document' => $doc->id]))->assertOk()->assertDontSee('Unique device serial');
    $input['revision'] = 1;
    $input['lines'][0]['quantity'] = 3;
    $this->put(route('purchase-documents.update', ['module' => $module, 'document' => $doc->id]), $input)->assertSessionHasNoErrors();
    expect($doc->fresh()->total_paise)->toBe(1200000);
    $this->put(route('purchase-documents.update', ['module' => $module, 'document' => $doc->id]), $input)->assertSessionHasErrors('revision');
    $this->delete(route('purchase-documents.destroy', ['module' => $module, 'document' => $doc->id]))->assertSessionHasNoErrors();
    expect($doc->fresh()->status)->toBe('cancelled');
    $this->get(route('purchase-documents.conversion', ['module' => $module, 'document' => $doc->id]))->assertNotFound();
})->with(['smart-purchase', 'purchase-estimate']);

test('both draft sources convert exactly once only with complete unique serials', function (string $module) {
    $draft = $this->input;
    unset($draft['lines'][0]['serials']);
    $this->post(route('purchase-documents.store', ['module' => $module]), $draft)->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $url = route('purchase-documents.convert', ['module' => $module, 'document' => $doc->id]);
    $input = $this->input + ['revision' => 1];
    $this->get(route('purchase-documents.conversion', ['module' => $module, 'document' => $doc->id]))->assertOk()->assertSee('Unique RTO serial');
    $invalid = $input;
    unset($invalid['lines'][0]['serials'][0]['rto_serial_number']);
    $this->post($url, $invalid)->assertSessionHasErrors('lines.0.serials');
    $this->assertDatabaseCount('invoices', 0);
    $invalid = $input;
    $invalid['lines'][0]['quantity'] = 1;
    $this->post($url, $invalid)->assertSessionHasErrors('lines');
    $this->post($url, $input)->assertSessionHasNoErrors();
    $this->post($url, $input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->source_document_id)->toBe($doc->id)->and($doc->fresh()->invoice_id)->toBe($invoice->id)->and(StockUnit::query()->count())->toBe(2);
    expect(Party::query()->sole()->financialSummary($this->admin)['payable'])->toBe(800000);
    $this->get(route('invoices.index', ['module' => 'purchase']))->assertOk()->assertSee($doc->number);
    $this->get(route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id]))->assertOk()->assertSee($doc->number)->assertSee('R001');
    $this->delete(route('purchase-documents.destroy', ['module' => $module, 'document' => $doc->id]))->assertSessionHasErrors('document');
})->with(['smart-purchase', 'purchase-estimate']);

test('smart planner defaults to this week and all named periods retain matching quantities', function () {
    $this->travelTo(now()->setDate(2026, 12, 8)->setTime(12, 0));
    foreach ([['2026-12-08', 2], ['2026-12-07', 3], ['2026-11-15', 7], ['2026-01-15', 11]] as [$date,$qty]) {
        BusinessRecord::factory()->create(['module' => 'sales-invoice', 'status' => 'posted', 'item_id' => $this->item->id, 'quantity' => $qty, 'record_date' => $date, 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    }
    $url = route('purchase-documents.index', ['module' => 'smart-purchase']);
    foreach (['today' => 2, 'yesterday' => 3, 'week' => 5, 'month' => 5, 'last-month' => 7, 'year' => 23] as $period => $quantity) {
        $this->get($url.'?period='.$period)->assertOk()->assertViewHas('lines', fn ($lines) => $lines[0]['quantity'] === $quantity);
    }
    $this->get($url)->assertOk()->assertViewHas('lines', fn ($lines) => $lines[0]['quantity'] === 5);
    $this->get($url.'?period=custom&from=2026-11-01&to=2026-11-30')->assertViewHas('lines', fn ($lines) => $lines[0]['quantity'] === 7);
    $this->get(route('purchase-documents.create', ['module' => 'smart-purchase', 'next' => 1, 'period' => 'week']))->assertOk()->assertViewHas('initialLines', fn ($lines) => $lines[0]['quantity'] === 5 && $lines[0]['gst_price'] == 3000);
    $this->get($url.'?period=custom&from=2026-12-08&to=2026-01-01')->assertSessionHasErrors('to');
});

test('purchase edit adds only the serial quantity difference after sales and rejects removing sold units', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $line = $invoice->lines()->sole();
    $customer = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $sale = $this->line;
    $sale['quantity'] = 1;
    $sale['stock_unit_ids'] = [StockUnit::query()->where('serial_number', 'P001')->sole()->id];
    $sale['serials'] = [];
    $this->post(route('invoices.store', ['module' => 'sales-invoice']), array_replace($this->input, ['submission_token' => (string) Str::uuid(), 'party_id' => $customer->id, 'lines' => [$sale]]))->assertSessionHasNoErrors();
    $edit = $this->input + ['revision' => 1];
    $edit['lines'][0]['id'] = $line->id;
    $edit['lines'][0]['quantity'] = 3;
    $edit['lines'][0]['serials'][] = ['serial_number' => 'P003', 'rto_serial_number' => 'R003'];
    $url = route('invoices.update', ['module' => 'purchase', 'record' => $invoice->id]);
    $this->put($url, $edit)->assertSessionHasNoErrors();
    expect(StockUnit::query()->heldBy($this->admin)->where('status', 'in_stock')->count())->toBe(2)->and(StockUnit::query()->count())->toBe(3)->and($invoice->fresh()->total_paise)->toBe(1200000);
    $this->get(route('inventory.current'))->assertViewHas('quantity', 2)->assertViewHas('valuation', 800000);
    $this->put($url, $edit)->assertSessionHasErrors('revision');
    $edit['revision'] = 2;
    $edit['lines'][0]['quantity'] = 2;
    array_shift($edit['lines'][0]['serials']);
    $this->put($url, $edit)->assertSessionHasErrors('lines');
    expect($invoice->fresh()->total_paise)->toBe(1200000);
    $this->get(route('invoices.edit', ['module' => 'purchase', 'record' => $invoice->id]))->assertOk()->assertSee('Save revision');
});

test('editing can add item lines and remove only available quantities while preserving invoice number', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $line = $invoice->lines()->sole();
    $edit = $this->input + ['revision' => 1];
    $edit['lines'][0]['id'] = $line->id;
    $edit['lines'][0]['quantity'] = 1;
    array_pop($edit['lines'][0]['serials']);
    $new = array_replace($this->line, ['item_type' => 'electric', 'quantity' => 1, 'serials' => [['serial_number' => 'ELEC01']]]);
    $edit['lines'][] = $new;
    $this->put(route('invoices.update', ['module' => 'purchase', 'record' => $invoice->id]), $edit)->assertRedirect()->assertSessionHasNoErrors();
    expect($invoice->fresh()->number)->toBe($invoice->number);
    expect($invoice->lines()->count())->toBe(2);
    expect(StockUnit::query()->where('status', 'in_stock')->count())->toBe(2);
    expect(StockUnit::query()->where('status', 'void')->count())->toBe(1);
    $this->get(route('inventory.current'))->assertViewHas('valuation', 800000);
});

test('return availability excludes sold units and credit posts once against the original invoice', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $line = $invoice->lines()->sole();
    $units = StockUnit::query()->orderBy('id')->get();
    $units[0]->update(['holder_party_id' => $this->supplier->id]);
    $this->getJson(route('purchase-returns.options', ['party_id' => $this->supplier->id, 'invoice_id' => $invoice->id]))->assertOk()->assertJsonPath('0.purchased', 2)->assertJsonPath('0.serials.0.available', false)->assertJsonPath('0.serials.1.available', true);
    $payload = ['submission_token' => (string) Str::uuid(), 'party_id' => $this->supplier->id, 'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'lines_payload' => json_encode([['line_id' => $line->id, 'quantity' => 1, 'stock_unit_ids' => [$units[0]->id]]])];
    $this->post(route('purchase-returns.store'), $payload)->assertSessionHasErrors('lines');
    $payload['lines_payload'] = json_encode([['line_id' => $line->id, 'quantity' => 1, 'stock_unit_ids' => [$units[1]->id]]]);
    $this->post(route('purchase-returns.store'), $payload)->assertSessionHasNoErrors();
    $this->post(route('purchase-returns.store'), $payload)->assertSessionHasNoErrors();
    expect($invoice->fresh()->returned_paise)->toBe(400000)->and($invoice->fresh()->outstanding())->toBe(400000)->and($units[1]->fresh()->status)->toBe('returned');
    $return = PurchaseDocument::query()->sole();
    expect($return->total_paise)->toBe(400000);
    $this->get(route('purchase-returns.show', $return->id))->assertOk()->assertSee('P002');
    $this->get(route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id]))->assertOk()->assertSee('RETURNED')->assertSee($return->number);
    $this->get(route('parties.show', $this->supplier->id))->assertOk()->assertSee('Supplier credit')->assertSee($return->number);
    $payload['submission_token'] = (string) Str::uuid();
    $this->post(route('purchase-returns.store'), $payload)->assertSessionHasErrors('lines');
});

test('paid purchase returns create supplier credit without changing the existing payment or bank', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $record = BusinessRecord::factory()->create(['module' => 'bank-accounts', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id, 'rate_paise' => 1000000]);
    $bank = BankAccount::query()->where('business_record_id', $record->id)->sole();
    $this->post(route('payments.store', ['module' => 'payout']), ['submission_token' => (string) Str::uuid(), 'party_id' => $this->supplier->id, 'invoice_id' => $invoice->id, 'payment_date' => today()->toDateString(), 'bank_account_id' => $bank->id, 'amount' => 8000])->assertSessionHasNoErrors();
    $this->post(route('purchase-returns.store'), ['submission_token' => (string) Str::uuid(), 'party_id' => $this->supplier->id, 'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'lines_payload' => json_encode([['line_id' => $invoice->lines()->sole()->id, 'quantity' => 1, 'stock_unit_ids' => [StockUnit::query()->first()->id]]])])->assertSessionHasNoErrors();
    expect($invoice->fresh()->paid_paise)->toBe(800000)->and($invoice->fresh()->outstanding())->toBe(-400000)->and($bank->fresh()->balance_paise)->toBe(200000);
    expect(Party::query()->where('business_record_id', $this->supplier->id)->sole()->financialSummary($this->admin)['payable'])->toBe(-400000);
    $this->getJson(route('payments.options', ['module' => 'payout', 'party_id' => $this->supplier->id]))->assertExactJson([]);
});

test('company settings and purchase attachments stay scoped and invoices retain company snapshots', function () {
    Storage::fake('local');
    $this->put(route('company.update'), ['name' => 'Eemotrack India', 'email' => 'info@example.test', 'gst' => '10AQFPK9218D1ZA', 'theme' => '#0f766e', 'terms' => 'Warranty as agreed', 'logo' => UploadedFile::fake()->image('logo.png')])->assertSessionHasNoErrors();
    $input = $this->input + ['attachments' => [UploadedFile::fake()->create('supplier.pdf', 30, 'application/pdf')]];
    $this->post(route('invoices.store', ['module' => 'purchase']), $input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->company_snapshot['name'])->toBe('Eemotrack India');
    $file = $invoice->attachments[0];
    Storage::disk('local')->assertExists($file['path']);
    $this->get(route('invoices.attachment', ['record' => $invoice->id, 'position' => 0]))->assertDownload('supplier.pdf');
    $this->put(route('company.update'), ['name' => 'New company name', 'theme' => '#2563eb'])->assertSessionHasNoErrors();
    expect($invoice->fresh()->company_snapshot['name'])->toBe('Eemotrack India');
    $this->get(route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id]))->assertOk()->assertSee('Eemotrack India')->assertSee('Warranty as agreed');
    $other = User::factory()->for(Role::factory()->create(['permissions' => ['purchase' => ['view']]]))->create();
    $this->actingAs($other)->get(route('invoices.attachment', ['record' => $invoice->id, 'position' => 0]))->assertNotFound();
});

test('purchase workflow pages and permissions reject unrelated accounts', function () {
    foreach ([route('purchase-documents.create', ['module' => 'purchase-estimate']), route('purchase-documents.index', ['module' => 'purchase-estimate']), route('purchase-returns.create'), route('purchase-returns.index'), route('company.edit')] as $url) {
        $this->get($url)->assertOk();
    }
    $other = User::factory()->create();
    $this->actingAs($other)->get(route('purchase-documents.create', ['module' => 'smart-purchase']))->assertForbidden();
    $this->get(route('purchase-returns.options', ['party_id' => $this->supplier->id]))->assertForbidden();
});

test('returned lines remain fixed while additional purchase lines can still be added', function () {
    $this->post(route('invoices.store', ['module' => 'purchase']), $this->input)->assertRedirect()->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $line = $invoice->lines()->sole();
    $this->post(route('purchase-returns.store'), ['submission_token' => (string) Str::uuid(), 'party_id' => $this->supplier->id, 'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'lines_payload' => json_encode([['line_id' => $line->id, 'quantity' => 1, 'stock_unit_ids' => [StockUnit::query()->first()->id]]])])->assertRedirect()->assertSessionHasNoErrors();
    $edit = $this->input + ['revision' => 2];
    $edit['lines'][0]['id'] = $line->id;
    $edit['lines'][] = array_replace($this->line, ['quantity' => 1, 'item_type' => 'cng', 'serials' => [['serial_number' => 'AFTER-RETURN']]]);
    $this->put(route('invoices.update', ['module' => 'purchase', 'record' => $invoice->id]), $edit)->assertRedirect()->assertSessionHasNoErrors();
    expect($invoice->fresh()->total_paise)->toBe(1200000)->and($invoice->fresh()->returned_paise)->toBe(400000)->and($invoice->fresh()->outstanding())->toBe(800000);
    $edit['revision'] = 3;
    $edit['lines'][0]['gst_price'] = 4000;
    $this->put(route('invoices.update', ['module' => 'purchase', 'record' => $invoice->id]), $edit)->assertSessionHasErrors('lines');
});

test('draft attachment files survive conversion and historical logos retain their snapshot', function () {
    Storage::fake('local');
    $this->put(route('company.update'), ['name' => 'Original company', 'theme' => '#0f766e', 'logo' => UploadedFile::fake()->image('original.png')])->assertRedirect();
    $draft = $this->input;
    unset($draft['lines'][0]['serials']);
    $draft['attachments'] = [UploadedFile::fake()->create('estimate.pdf', 20, 'application/pdf')];
    $this->post(route('purchase-documents.store', ['module' => 'purchase-estimate']), $draft)->assertRedirect()->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $path = $doc->company_snapshot['logo_path'];
    $this->get(route('purchase-documents.attachment', ['module' => $doc->module, 'document' => $doc->id, 'position' => 0]))->assertDownload('estimate.pdf');
    $this->put(route('company.update'), ['name' => 'Renamed company', 'theme' => '#2563eb', 'logo' => UploadedFile::fake()->image('new.png')])->assertRedirect();
    expect($this->admin->fresh()->company_profile['logo_path'])->not->toBe($path);
    $this->get(route('company.document-logo', ['type' => 'draft', 'record' => $doc->id]))->assertOk();
    $this->post(route('purchase-documents.convert', ['module' => $doc->module, 'document' => $doc->id]), $this->input + ['revision' => 1])->assertRedirect()->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->attachments[0]['name'])->toBe('estimate.pdf')->and($invoice->company_snapshot['logo_path'])->toBe($path);
    $this->get(route('company.document-logo', ['type' => 'invoice', 'record' => $invoice->id]))->assertOk();
});

test('attachment validation failure rolls back purchase quantity and repeated posts keep one file', function () {
    Storage::fake('local');
    $file = UploadedFile::fake()->create('bill.pdf', 20, 'application/pdf');
    $input = $this->input + ['attachments' => [$file]];
    $this->post(route('invoices.store', ['module' => 'purchase']), $input)->assertRedirect()->assertSessionHasNoErrors();
    $this->post(route('invoices.store', ['module' => 'purchase']), $input)->assertRedirect()->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->attachments)->toHaveCount(1);
    $invoice->update(['attachments' => array_fill(0, 10, ['path' => 'old.pdf', 'name' => 'old.pdf'])]);
    $edit = $this->input + ['revision' => 1, 'attachments' => [UploadedFile::fake()->create('new.pdf', 10, 'application/pdf')]];
    $edit['lines'][0]['id'] = $invoice->lines()->sole()->id;
    $edit['lines'][0]['quantity'] = 3;
    $edit['lines'][0]['serials'][] = ['serial_number' => 'NO-COMMIT', 'rto_serial_number' => 'NO-COMMIT-RTO'];
    $this->put(route('invoices.update', ['module' => 'purchase', 'record' => $invoice->id]), $edit)->assertSessionHasErrors('attachments');
    expect($invoice->fresh()->total_paise)->toBe(800000)->and($invoice->fresh()->revision)->toBe(1)->and(StockUnit::query()->count())->toBe(2);
});

test('smart planner retains electric types and counts modern serial sales once', function () {
    $purchase = $this->input;
    $purchase['lines'][0]['item_type'] = 'electric';
    $purchase['lines'][0]['serials'] = [['serial_number' => 'ELEC-1'], ['serial_number' => 'ELEC-2']];
    $purchase['due_date'] = today()->addDays(7)->toDateString();
    $purchase['payment_terms'] = 'Net 7 days';
    $this->post(route('invoices.store', ['module' => 'purchase']), $purchase)->assertRedirect()->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $this->get(route('invoices.show', ['module' => 'purchase', 'record' => $invoice->id]))->assertOk()->assertSee('Net 7 days')->assertSee('DUE DATE');
    $sale = $purchase;
    $sale['submission_token'] = (string) Str::uuid();
    $sale['lines'][0]['serials'] = [];
    $sale['lines'][0]['stock_unit_ids'] = StockUnit::query()->pluck('id')->all();
    $this->post(route('invoices.store', ['module' => 'sales-invoice']), $sale)->assertRedirect()->assertSessionHasNoErrors();
    $this->get(route('purchase-documents.index', ['module' => 'smart-purchase', 'period' => 'today']))->assertOk()->assertViewHas('lines', fn ($lines) => count($lines) === 1 && $lines[0]['item_type'] === 'electric' && $lines[0]['quantity'] === 2);
});
