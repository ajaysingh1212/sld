<?php

use App\Actions\Inventory\PostInvoice;
use App\Models\Activity;
use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** @return array<string, mixed> */
function salesScenario(): array
{
    $seller = User::factory()->for(Role::factory()->create(['permissions' => [
        'purchase' => ['create', 'view'], 'sales-invoice' => ['create', 'view', 'edit'],
        'payment-in' => ['create', 'view'], 'current-stocks' => ['view'], 'stocks-history' => ['view'], 'parties' => ['view'],
    ]]))->create();
    $buyer = User::factory()->for(Role::factory()->create(['permissions' => ['current-stocks' => ['view'], 'sales-invoice' => ['create', 'view', 'edit']]]))->create();
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $attributes = ['created_by' => $seller->id, 'updated_by' => $seller->id];
    $self = BusinessRecord::factory()->create($attributes + ['module' => 'parties', 'name' => 'Seller account']);
    $self->partyProfile->update(['user_id' => $seller->id]);
    $customer = BusinessRecord::factory()->create($attributes + ['module' => 'parties', 'name' => 'Buyer account']);
    $customer->partyProfile->update(['user_id' => $buyer->id, 'opening_balance_paise' => 17000, 'opening_balance_type' => 'receivable']);
    $supplier = BusinessRecord::factory()->create($attributes + ['module' => 'parties']);
    $item = BusinessRecord::factory()->create($attributes + ['module' => 'items', 'name' => 'Tracked sale device']);
    $bankRecord = BusinessRecord::factory()->create($attributes + ['module' => 'bank-accounts', 'rate_paise' => 100000]);
    $bank = BankAccount::query()->where('business_record_id', $bankRecord->id)->sole();
    $line = ['item_id' => $item->id, 'item_type' => 'electric', 'quantity' => 3, 'gst_price' => 100, 'cash_price' => 25,
        'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0,
        'serials' => [['serial_number' => 'SALE-001'], ['serial_number' => 'SALE-002'], ['serial_number' => 'SALE-003']]];
    app(PostInvoice::class)->execute($seller, 'purchase', ['submission_token' => (string) Str::uuid(), 'party_id' => $supplier->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [$line]]);
    $units = StockUnit::query()->orderBy('id')->get();
    $input = ['submission_token' => (string) Str::uuid(), 'party_id' => $customer->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit',
        'lines' => [array_replace($line, ['quantity' => 2, 'gst_price' => 200, 'cash_price' => 50, 'serials' => [], 'stock_unit_ids' => $units->take(2)->pluck('id')->all()])]];
    $sale = app(PostInvoice::class)->execute($seller, 'sales-invoice', $input);

    return compact('seller', 'buyer', 'admin', 'self', 'customer', 'item', 'bank', 'units', 'input', 'sale');
}

/** @param array<string,mixed> $scenario
 * @return array<string,mixed> */
function saleRevision(array $scenario, int $quantity): array
{
    $sale = $scenario['sale']->fresh();
    $line = $scenario['input']['lines'][0];
    $line['id'] = $sale->lines()->sole()->id;
    $line['quantity'] = $quantity;
    $line['stock_unit_ids'] = $scenario['units']->take($quantity)->pluck('id')->all();

    return array_replace($scenario['input'], ['revision' => $sale->revision, 'lines' => [$line]]);
}

test('sales forms show only seller stock and the linked buyer sees received serials on login', function () {
    $s = salesScenario();
    $this->actingAs($s['seller'])->get(route('invoices.create', ['module' => 'sales-invoice']))
        ->assertOk()->assertSee('Qty: 1')->assertSee('Attachments');
    $this->getJson(route('invoices.serials', ['record' => $s['item']->id, 'item_type' => 'electric']))
        ->assertOk()->assertJsonCount(1)->assertJsonFragment(['serial_number' => 'SALE-003'])->assertJsonMissing(['serial_number' => 'SALE-001']);
    $this->actingAs($s['buyer'])->get(route('inventory.current', ['mode' => 'serials']))
        ->assertOk()->assertViewHas('quantity', 2)->assertSee('SALE-001')->assertSee('SALE-002')->assertDontSee('SALE-003');
    expect($s['customer']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(50000);
    expect($s['customer']->partyProfile->fresh()->opening_balance_paise)->toBe(17000);
});

test('administrator sales revisions add and return only the original sellers serials with original costs', function () {
    $s = salesScenario();
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $this->actingAs($s['admin'])->get(route('invoices.edit', ['module' => 'sales-invoice', 'record' => $s['sale']->id]))->assertOk()->assertSee('Qty: 3');
    $this->put($url, saleRevision($s, 3))->assertSessionHasNoErrors()->assertRedirect();
    expect($s['sale']->fresh()->total_paise)->toBe(75000);
    expect(StockUnit::query()->heldBy($s['seller'])->count())->toBe(0);
    expect(StockUnit::query()->heldBy($s['buyer'])->count())->toBe(3);
    $stale = saleRevision($s, 1);
    $this->put($url, $stale)->assertSessionHasNoErrors();
    expect($s['sale']->fresh()->total_paise)->toBe(25000);
    expect(StockUnit::query()->heldBy($s['seller'])->count())->toBe(2);
    expect(StockUnit::query()->heldBy($s['buyer'])->count())->toBe(1);
    foreach ($s['units']->skip(1) as $unit) {
        expect($unit->fresh()->cost_paise)->toBe(12500);
        expect($unit->fresh()->purchase_gst_paise)->toBe(10000);
        expect($unit->fresh()->purchase_cash_paise)->toBe(2500);
    }
    $this->put($url, $stale)->assertSessionHasErrors('revision');
    expect($s['sale']->fresh()->revision)->toBe(3);
    expect(Activity::query()->where('action', 'Sales invoice revised')->where('actor_id', $s['admin']->id)->count())->toBe(2);
    $this->get(route('invoices.show', ['module' => 'sales-invoice', 'record' => $s['sale']->id]))->assertOk()->assertSee('SALE-001')->assertDontSee('SALE-002')->assertDontSee('SALE-003');
    $this->put($url, saleRevision($s, 2))->assertSessionHasNoErrors();
    expect(StockUnit::query()->heldBy($s['buyer'])->count())->toBe(2);
});

test('invoice wise partial receipts and sales revisions update receivables without changing opening balances', function () {
    $s = salesScenario();
    $this->actingAs($s['seller']);
    foreach ([100, 50] as $amount) {
        $this->post(route('payments.store', ['module' => 'payment-in']), ['submission_token' => (string) Str::uuid(),
            'party_id' => $s['customer']->id, 'invoice_id' => $s['sale']->id, 'bank_account_id' => $s['bank']->id,
            'payment_date' => today()->toDateString(), 'amount' => $amount])->assertSessionHasNoErrors();
    }
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $this->put($url, saleRevision($s, 1))->assertSessionHasNoErrors();
    expect($s['sale']->fresh()->paid_paise)->toBe(15000);
    expect($s['sale']->fresh()->outstanding())->toBe(10000);
    expect($s['customer']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(10000);
    expect($s['customer']->partyProfile->fresh()->opening_balance_paise)->toBe(17000);
    expect($s['bank']->fresh()->balance_paise)->toBe(115000);
    $belowPaid = saleRevision($s, 1);
    $belowPaid['lines'][0]['gst_price'] = 100;
    $belowPaid['lines'][0]['cash_price'] = 0;
    $this->put($url, $belowPaid)->assertSessionHasErrors('lines');
    expect($s['sale']->fresh()->total_paise)->toBe(25000);
});

test('downstream sales lock serial removal and repricing while unchanged retained units can remain', function () {
    $s = salesScenario();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $s['buyer']->id, 'updated_by' => $s['buyer']->id]);
    $line = array_replace($s['input']['lines'][0], ['quantity' => 1, 'stock_unit_ids' => [$s['units'][1]->id]]);
    app(PostInvoice::class)->execute($s['buyer'], 'sales-invoice', array_replace($s['input'], ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'lines' => [$line]]));
    $this->actingAs($s['admin']);
    $this->getJson(route('invoices.serials', ['record' => $s['item']->id, 'item_type' => 'electric', 'invoice_id' => $s['sale']->id]))
        ->assertOk()->assertJsonFragment(['id' => $s['units'][1]->id, 'serial_number' => 'SALE-002', 'rto_serial_number' => null, 'locked' => true]);
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $this->put($url, saleRevision($s, 1))->assertSessionHasErrors('lines');
    expect($s['units'][1]->fresh()->holder_party_id)->toBe($party->id);
    expect($s['sale']->fresh()->total_paise)->toBe(50000);
    $this->put($url, saleRevision($s, 3))->assertSessionHasNoErrors();
    $reprice = saleRevision($s, 3);
    $reprice['lines'][0]['cash_price'] = 60;
    $this->put($url, $reprice)->assertSessionHasErrors('lines');
    expect($s['sale']->fresh()->total_paise)->toBe(75000);
});

test('sales edit rejects foreign serials wrong counts duplicate serials and unauthorized invoice access atomically', function () {
    $s = salesScenario();
    $foreignParty = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $s['admin']->id, 'updated_by' => $s['admin']->id]);
    $s['units'][2]->update(['holder_party_id' => $foreignParty->id]);
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $this->actingAs($s['seller'])->put($url, saleRevision($s, 3))->assertSessionHasErrors('lines.0.stock_unit_ids');
    $bad = saleRevision($s, 2);
    $bad['lines'][0]['stock_unit_ids'] = [$s['units'][0]->id];
    $this->put($url, $bad)->assertSessionHasErrors('lines.0.stock_unit_ids');
    $bad['lines'][0]['stock_unit_ids'] = [$s['units'][0]->id, $s['units'][0]->id];
    $this->put($url, $bad)->assertSessionHasErrors();
    expect($s['sale']->fresh()->revision)->toBe(1);
    expect(StockUnit::query()->heldBy($s['buyer'])->count())->toBe(2);
    $this->actingAs($s['buyer'])->put($url, saleRevision($s, 1))->assertNotFound();
    $this->getJson(route('invoices.serials', ['record' => $s['item']->id, 'item_type' => 'electric', 'invoice_id' => $s['sale']->id]))->assertNotFound();
    $viewer = User::factory()->for(Role::factory()->create(['permissions' => ['sales-invoice' => ['view']]]))->create();
    $this->actingAs($viewer)->put($url, saleRevision($s, 1))->assertForbidden();
});

test('sales attachments are stored privately and retained when revising an invoice', function () {
    Storage::fake('local');
    $s = salesScenario();
    $this->actingAs($s['seller']);
    $input = array_replace($s['input'], ['submission_token' => (string) Str::uuid(), 'attachments' => [UploadedFile::fake()->create('delivery.pdf', 10, 'application/pdf')],
        'lines' => [array_replace($s['input']['lines'][0], ['quantity' => 1, 'stock_unit_ids' => [$s['units'][2]->id]])]]);
    $this->post(route('invoices.store', ['module' => 'sales-invoice']), $input)->assertSessionHasNoErrors();
    $invoice = Invoice::query()->where('submission_token', $input['submission_token'])->sole();
    expect($invoice->attachments[0]['name'])->toBe('delivery.pdf');
    Storage::disk('local')->assertExists($invoice->attachments[0]['path']);
    $this->get(route('invoices.attachment', ['record' => $invoice->id, 'position' => 0]))->assertOk();
    $revision = array_replace($input, ['revision' => 1, 'attachments' => [UploadedFile::fake()->createWithContent('signed.pdf', '%PDF-1.4 Signed delivery receipt')],
        'lines' => [array_replace($input['lines'][0], ['id' => $invoice->lines()->sole()->id, 'cash_price' => 60])]]);
    $this->put(route('invoices.update', ['module' => 'sales-invoice', 'record' => $invoice->id]), $revision)->assertSessionHasNoErrors();
    expect(array_column($invoice->fresh()->attachments, 'name'))->toBe(['delivery.pdf', 'signed.pdf']);
    $this->actingAs($s['buyer'])->get(route('invoices.attachment', ['record' => $invoice->id, 'position' => 0]))->assertNotFound();
});

test('older posted sales reconstruct their stock snapshots before a quantity revision', function () {
    $s = salesScenario();
    DB::table('invoice_stock_allocations')->where('invoice_id', $s['sale']->id)->delete();
    $this->actingAs($s['seller'])->get(route('invoices.edit', ['module' => 'sales-invoice', 'record' => $s['sale']->id]))->assertOk();
    $this->put(route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]), saleRevision($s, 1))->assertSessionHasNoErrors();
    expect($s['units'][1]->fresh()->cost_paise)->toBe(12500);
    expect($s['units'][1]->fresh()->holder_party_id)->toBe($s['self']->id);
});

test('removing invoice lines returns their serials and preserves the audit trail while new lines transfer independently', function () {
    $s = salesScenario();
    $this->actingAs($s['seller']);
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $revision = saleRevision($s, 1);
    $newLine = array_replace($s['input']['lines'][0], ['quantity' => 1, 'stock_unit_ids' => [$s['units'][2]->id]]);
    $revision['lines'][] = $newLine;
    $this->put($url, $revision)->assertSessionHasNoErrors();
    expect($s['units'][1]->fresh()->holder_party_id)->toBe($s['self']->id);
    $newId = $s['sale']->lines()->where('id', '!=', $revision['lines'][0]['id'])->sole()->id;
    $revision['revision'] = 2;
    $revision['lines'] = [array_replace($newLine, ['id' => $newId])];
    $this->put($url, $revision)->assertSessionHasNoErrors();
    expect($s['sale']->fresh()->total_paise)->toBe(25000);
    expect($s['sale']->lines()->count())->toBe(1);
    expect(StockUnit::query()->heldBy($s['seller'])->count())->toBe(2);
    expect(StockUnit::query()->heldBy($s['buyer'])->count())->toBe(1);
    $this->get(route('invoices.show', ['module' => 'sales-invoice', 'record' => $s['sale']->id]))
        ->assertOk()->assertSee('SALE-003')->assertDontSee('SALE-001')->assertDontSee('SALE-002');
    $this->get(route('inventory.history'))->assertOk()->assertSee('Sales revision');
    $this->assertDatabaseHas('invoice_lines', ['id' => $s['sale']->lines()->sole()->id, 'quantity' => 1]);
});

test('editing an older sale records current stock adjustments and allows a restored serial to be added again', function () {
    $this->travelTo(today()->subDays(5));
    $s = salesScenario();
    $this->travel(5)->days();
    $this->actingAs($s['seller']);
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $this->put($url, saleRevision($s, 3))->assertSessionHasNoErrors();
    expect($s['units'][2]->fresh()->received_on->toDateString())->toBe(today()->toDateString());
    $this->put($url, saleRevision($s, 1))->assertSessionHasNoErrors();
    $this->put($url, saleRevision($s, 2))->assertSessionHasNoErrors();
    expect(StockUnit::query()->heldBy($s['seller'])->count())->toBe(1);
    expect(StockUnit::query()->heldBy($s['buyer'])->count())->toBe(2);
    expect($s['sale']->fresh()->invoice_date->toDateString())->toBe(today()->subDays(5)->toDateString());
    expect($s['units'][1]->movements()->latest('id')->firstOrFail()->movement_date->toDateString())->toBe(today()->toDateString());
});
