<?php

use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\PurchaseDocument;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @return array<string, mixed> */
function salesDocumentScenario(): array
{
    $seller = User::factory()->for(Role::factory()->create(['permissions' => [
        'estimate-quotation' => ['view', 'create', 'edit', 'delete'], 'delivery-challan' => ['view', 'create', 'edit', 'delete'],
        'sales-invoice' => ['view', 'create', 'edit'], 'current-stocks' => ['view'], 'stocks-history' => ['view'],
    ]]))->create();
    $buyer = User::factory()->create();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $seller->id, 'updated_by' => $seller->id]);
    $party->partyProfile->update(['user_id' => $buyer->id, 'opening_balance_paise' => 50000]);
    $item = BusinessRecord::factory()->create(['module' => 'items', 'created_by' => $seller->id, 'updated_by' => $seller->id]);
    $item->itemProfile->update(['sales_gst_paise' => 118000, 'sales_cash_paise' => 10000]);
    $source = BusinessRecord::factory()->posted()->create(['module' => 'opening-stock', 'item_id' => $item->id, 'quantity' => 2, 'record_date' => today()->subDays(2), 'created_by' => $seller->id, 'updated_by' => $seller->id]);
    $units = StockUnit::factory()->count(2)->sequence(['serial_number' => 'QUOTE-F001', 'rto_serial_number' => 'QUOTE-R001'], ['serial_number' => 'QUOTE-F002', 'rto_serial_number' => 'QUOTE-R002'])->create(['item_id' => $item->id, 'source_record_id' => $source->id, 'item_type' => 'fuel', 'received_on' => today()->subDays(2)]);
    foreach ($units as $unit) {
        StockMovement::query()->create(['business_record_id' => $source->id, 'stock_unit_id' => $unit->id, 'direction' => 1, 'cost_paise' => $unit->cost_paise, 'movement_date' => today()->subDays(2)]);
    }
    $line = ['item_id' => $item->id, 'item_type' => 'fuel', 'quantity' => 2, 'gst_price' => 1180, 'cash_price' => 100, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0, 'unit' => 'pcs'];
    $input = ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [$line]];

    return compact('seller', 'buyer', 'party', 'item', 'units', 'input');
}

test('sales documents save print and revise quantities without allocating serials or posting a ledger', function (string $module) {
    $s = salesDocumentScenario();
    $this->actingAs($s['seller']);
    $this->get(route('sales-documents.create', compact('module')))->assertOk()->assertDontSee('Search serial / RTO serial')->assertSee('Save document');
    $this->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    expect($doc->total_paise)->toBe(256000);
    expect($doc->data['lines'][0])->not->toHaveKey('stock_unit_ids');
    expect($s['party']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(0);
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('stock_movements', 2);
    $this->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('purchase_documents', 1);
    $params = ['module' => $module, 'document' => $doc->id];
    $this->get(route('sales-documents.show', $params))->assertOk()->assertSee('Print / PDF')->assertSee('Convert to sales');
    $this->get(route('sales-documents.edit', $params))->assertOk()->assertDontSee('Search serial / RTO serial');
    $edit = $s['input'] + ['revision' => 1];
    $edit['lines'][0]['quantity'] = 3;
    $this->put(route('sales-documents.update', $params), $edit)->assertSessionHasNoErrors();
    expect($doc->fresh()->total_paise)->toBe(384000);
    $this->put(route('sales-documents.update', $params), $edit)->assertSessionHasErrors('revision');
    $this->get(route('sales-documents.index', ['module' => $module, 'search' => $doc->number]))->assertOk()->assertSee($doc->number);
    $this->delete(route('sales-documents.destroy', $params))->assertSessionHasNoErrors();
    expect($doc->fresh()->status)->toBe('cancelled');
    $this->post(route('sales-documents.convert', $params), $edit)->assertSessionHasErrors('revision');
})->with(['estimate-quotation', 'delivery-challan']);

test('sales document conversion transfers exact serials and posts one source-linked sale and receivable', function (string $module) {
    $s = salesDocumentScenario();
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $params = ['module' => $module, 'document' => $doc->id];
    $this->get(route('sales-documents.conversion', $params))->assertOk()->assertSee('Search serial / RTO serial');
    $this->getJson(route('sales-documents.serials', $params + ['record' => $s['item']->id, 'item_type' => 'fuel']))->assertOk()->assertJsonCount(2)->assertJsonFragment(['rto_serial_number' => 'QUOTE-R001']);
    $input = $s['input'] + ['revision' => 1];
    $this->post(route('sales-documents.convert', $params), $input)->assertSessionHasErrors('lines.0.stock_unit_ids');
    $this->assertDatabaseCount('invoices', 0);
    $input['lines'][0]['stock_unit_ids'] = $s['units']->modelKeys();
    $input['lines'][0]['gst_price'] = 1;
    $input['overall_discount'] = 900;
    $this->post(route('sales-documents.convert', $params), $input)->assertSessionHasNoErrors();
    $this->post(route('sales-documents.convert', $params), $input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    expect($invoice->source_document_id)->toBe($doc->id);
    expect($invoice->total_paise)->toBe(256000);
    expect($doc->fresh()->status)->toBe('converted');
    expect($s['party']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(256000);
    expect($s['party']->partyProfile->fresh()->opening_balance_paise)->toBe(50000);
    expect(StockUnit::query()->heldBy($s['seller'])->available()->count())->toBe(0);
    expect(StockUnit::query()->heldBy($s['buyer'])->available()->count())->toBe(2);
    $this->assertDatabaseCount('invoices', 1);
    $this->assertDatabaseCount('stock_movements', 6);
    $this->get(route('sales-documents.show', $params))->assertOk()->assertSee('Sales converted')->assertSee($invoice->number);
    $this->get(route('invoices.index', ['module' => 'sales-invoice']))->assertOk()->assertSee($doc->number)->assertSee('From');
    $this->get(route('invoices.show', ['module' => 'sales-invoice', 'record' => $invoice->id]))->assertOk()->assertSee(route('sales-documents.show', $params), false)->assertSee('QUOTE-R001');
    $this->put(route('sales-documents.update', $params), $input)->assertSessionHasErrors('revision');
    $this->delete(route('sales-documents.destroy', $params))->assertSessionHasErrors('document');
    $edit = $s['input'] + ['revision' => 1];
    $edit['lines'][0] += ['id' => $invoice->lines()->sole()->id, 'stock_unit_ids' => [$s['units'][0]->id]];
    $edit['lines'][0]['quantity'] = 1;
    $this->put(route('invoices.update', ['module' => 'sales-invoice', 'record' => $invoice->id]), $edit)->assertSessionHasNoErrors();
    expect($invoice->fresh()->total_paise)->toBe(128000);
    expect(StockUnit::query()->heldBy($s['seller'])->available()->count())->toBe(1);
    expect($doc->fresh()->status)->toBe('converted');
})->with(['estimate-quotation', 'delivery-challan']);

test('conversion rejects wrong quantity type item holder reserved serials duplicates and stale revisions atomically', function (string $failure) {
    $s = salesDocumentScenario();
    $module = 'estimate-quotation';
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $input = $s['input'] + ['revision' => 1];
    $input['lines'][0]['stock_unit_ids'] = $s['units']->modelKeys();
    $error = 'lines.0.stock_unit_ids';
    if ($failure === 'quantity') {
        $input['lines'][0]['quantity'] = 1;
        $error = 'lines';
    } elseif ($failure === 'type') {
        $s['units'][0]->update(['item_type' => 'electric']);
    } elseif ($failure === 'item') {
        $s['units'][0]->update(['item_id' => BusinessRecord::factory()->create(['module' => 'items'])->id]);
    } elseif ($failure === 'holder') {
        $s['units'][0]->update(['holder_party_id' => $s['party']->id]);
    } elseif ($failure === 'reserved') {
        Activation::factory()->create(['stock_unit_id' => $s['units'][0]->id, 'claimed_stock_unit_id' => $s['units'][0]->id, 'status' => 'pending']);
    } elseif ($failure === 'duplicate') {
        $error = 'lines.0.stock_unit_ids.0';
        $input['lines'][0]['stock_unit_ids'] = [$s['units'][0]->id, $s['units'][0]->id];
    } elseif ($failure === 'date') {
        $input['invoice_date'] = today()->subDays(3)->toDateString();
    } elseif ($failure === 'revision') {
        $input['revision'] = 2;
        $error = 'revision';
    }
    $this->post(route('sales-documents.convert', ['module' => $module, 'document' => $doc->id]), $input)->assertSessionHasErrors($error);
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('stock_movements', 2);
    expect($doc->fresh()->status)->toBe('draft');
})->with(['quantity', 'type', 'item', 'holder', 'reserved', 'duplicate', 'date', 'revision']);

test('admin conversion retains the document owners stock and records the actual converting actor', function () {
    $s = salesDocumentScenario();
    $module = 'delivery-challan';
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $input = $s['input'] + ['revision' => 1];
    $input['lines'][0]['stock_unit_ids'] = $s['units']->modelKeys();
    $this->actingAs($admin)->get(route('sales-documents.conversion', ['module' => $module, 'document' => $doc->id]))->assertOk()->assertViewHas('stockCounts', fn ($counts) => $counts[$s['item']->id]['fuel'] === 2);
    $this->post(route('sales-documents.convert', ['module' => $module, 'document' => $doc->id]), $input)->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->created_by)->toBe($s['seller']->id);
    $this->assertDatabaseHas('activities', ['actor_id' => $admin->id, 'action' => 'Invoice posted']);
    expect($doc->fresh()->data['converted_by'])->toBe($admin->id);
});

test('sales documents enforce action permissions tenant boundaries and group visibility', function () {
    $s = salesDocumentScenario();
    $module = 'estimate-quotation';
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $other = User::factory()->for($s['seller']->role)->create();
    $params = ['module' => $module, 'document' => $doc->id];
    $this->actingAs($other)->get(route('sales-documents.show', $params))->assertNotFound();
    $this->get(route('sales-documents.edit', $params))->assertNotFound();
    $this->post(route('sales-documents.convert', $params), $s['input'])->assertNotFound();
    $group = UserGroup::factory()->create();
    $group->members()->attach([$s['seller']->id, $other->id]);
    $s['party']->update(['user_group_id' => $group->id]);
    $doc->update(['user_group_id' => $group->id]);
    $this->get(route('sales-documents.show', $params))->assertOk();
    $other->role->update(['permissions' => [$module => ['view']]]);
    $this->get(route('sales-documents.edit', $params))->assertForbidden();
    $this->post(route('sales-documents.convert', $params), $s['input'])->assertForbidden();
    $this->post(route('sales-documents.store', compact('module')), $s['input'])->assertForbidden();
    $this->delete(route('sales-documents.destroy', $params))->assertForbidden();
    $this->post(route('workspace.store', ['module' => $module]), $s['input'])->assertForbidden();
    auth()->logout();
    $this->get(route('sales-documents.index', compact('module')))->assertRedirect(route('login'));
});

test('sales document attachments survive conversion and remain private', function () {
    Storage::fake('local');
    $s = salesDocumentScenario();
    $module = 'estimate-quotation';
    $input = $s['input'] + ['attachments' => [UploadedFile::fake()->create('quotation.pdf', 10, 'application/pdf')]];
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $input)->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $file = $doc->data['files'][0];
    Storage::disk('local')->assertExists($file['path']);
    $this->get(route('sales-documents.attachment', ['module' => $module, 'document' => $doc->id, 'position' => 0]))->assertDownload('quotation.pdf');
    $convert = $s['input'] + ['revision' => 1];
    $convert['lines'][0]['stock_unit_ids'] = $s['units']->modelKeys();
    $this->post(route('sales-documents.convert', ['module' => $module, 'document' => $doc->id]), $convert)->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->attachments[0]['path'])->toBe($file['path']);
    $other = User::factory()->for($s['seller']->role)->create();
    $this->actingAs($other)->get(route('sales-documents.attachment', ['module' => $module, 'document' => $doc->id, 'position' => 0]))->assertNotFound();
});

test('create-only and edit-only document permissions keep successful saves and action lists usable without granting view', function () {
    $s = salesDocumentScenario();
    $module = 'estimate-quotation';
    $s['seller']->role->update(['permissions' => [$module => ['create']]]);
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertRedirect(route('sales-documents.create', compact('module')));
    $doc = PurchaseDocument::query()->sole();
    $this->get(route('sales-documents.show', ['module' => $module, 'document' => $doc->id]))->assertForbidden();
    $s['seller']->role->update(['permissions' => [$module => ['edit']]]);
    $this->get(route('sales-documents.index', compact('module')))->assertOk()->assertSee($doc->number)->assertDontSee('2560.00')->assertDontSee($s['party']->name);
    $this->get(route('sales-documents.edit', ['module' => $module, 'document' => $doc->id]))->assertOk();
    $this->put(route('sales-documents.update', ['module' => $module, 'document' => $doc->id]), $s['input'] + ['revision' => 1])->assertRedirect(route('sales-documents.edit', ['module' => $module, 'document' => $doc->id]));
});

test('electric and CNG documents convert using only the selected devices identity', function (string $type) {
    $s = salesDocumentScenario();
    foreach ($s['units'] as $unit) {
        $unit->update(['item_type' => $type, 'rto_serial_number' => null]);
    }
    $s['input']['lines'][0]['item_type'] = $type;
    $module = 'delivery-challan';
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    $convert = $s['input'] + ['revision' => 1];
    $convert['lines'][0]['stock_unit_ids'] = $s['units']->modelKeys();
    $this->post(route('sales-documents.convert', ['module' => $module, 'document' => $doc->id]), $convert)->assertSessionHasNoErrors();
    expect(Invoice::query()->sole()->lines()->sole()->item_type)->toBe($type);
    expect(StockUnit::query()->heldBy($s['buyer'])->available()->count())->toBe(2);
})->with(['electric', 'cng']);

test('conversion cannot attach an unrelated existing invoice with a reused document token', function () {
    $s = salesDocumentScenario();
    $module = 'estimate-quotation';
    $this->actingAs($s['seller'])->post(route('sales-documents.store', compact('module')), $s['input'])->assertSessionHasNoErrors();
    $doc = PurchaseDocument::query()->sole();
    Invoice::factory()->create(['submission_token' => $doc->submission_token, 'party_id' => $s['party']->id, 'created_by' => $s['seller']->id]);
    $input = $s['input'] + ['revision' => 1];
    $input['lines'][0]['stock_unit_ids'] = $s['units']->modelKeys();
    $this->post(route('sales-documents.convert', ['module' => $module, 'document' => $doc->id]), $input)->assertSessionHasErrors('document');
    expect($doc->fresh()->status)->toBe('draft');
    $this->assertDatabaseCount('stock_movements', 2);
});
