<?php

use App\Actions\Inventory\PostInvoice;
use App\Models\Activation;
use App\Models\Activity;
use App\Models\BankAccount;
use App\Models\BusinessRecord;
use App\Models\PurchaseDocument;
use App\Models\Role;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeTime();
});

/** @return array<string, mixed> */
function salesReturnScenario(bool $linkedSeller = true): array
{
    $permissions = ['purchase' => ['create'], 'sales-invoice' => ['create', 'view', 'edit'],
        'sales-return' => ['create', 'view'], 'payment-in' => ['create'], 'parties' => ['view'],
        'current-stocks' => ['view'], 'stocks-history' => ['view']];
    $seller = User::factory()->for(Role::factory()->create(['permissions' => $permissions]))->create();
    $buyer = User::factory()->for(Role::factory()->create(['permissions' => $permissions]))->create();
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $attributes = ['created_by' => $seller->id, 'updated_by' => $seller->id];
    $self = BusinessRecord::factory()->create($attributes + ['module' => 'parties', 'name' => 'Return seller']);
    if ($linkedSeller) {
        $self->partyProfile->update(['user_id' => $seller->id]);
    }
    $party = BusinessRecord::factory()->create($attributes + ['module' => 'parties', 'name' => 'Return customer']);
    $party->partyProfile->update(['user_id' => $buyer->id, 'opening_balance_paise' => 17000, 'opening_balance_type' => 'receivable']);
    $supplier = BusinessRecord::factory()->create($attributes + ['module' => 'parties']);
    $item = BusinessRecord::factory()->create($attributes + ['module' => 'items', 'name' => 'Return fuel device']);
    $bankRecord = BusinessRecord::factory()->create($attributes + ['module' => 'bank-accounts', 'rate_paise' => 100000]);
    $bank = BankAccount::query()->where('business_record_id', $bankRecord->id)->sole();
    $line = ['item_id' => $item->id, 'item_type' => 'fuel', 'quantity' => 3, 'gst_price' => 100, 'cash_price' => 25,
        'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0,
        'serials' => [['serial_number' => 'RETURN-001', 'rto_serial_number' => 'RTO-001'],
            ['serial_number' => 'RETURN-002', 'rto_serial_number' => 'RTO-002'], ['serial_number' => 'RETURN-003', 'rto_serial_number' => 'RTO-003']]];
    app(PostInvoice::class)->execute($seller, 'purchase', ['submission_token' => (string) Str::uuid(), 'party_id' => $supplier->id,
        'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [$line]]);
    $units = StockUnit::query()->orderBy('id')->get();
    $input = ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit',
        'lines' => [array_replace($line, ['quantity' => 2, 'gst_price' => 200, 'cash_price' => 50,
            'serials' => [], 'stock_unit_ids' => $units->take(2)->pluck('id')->all()])]];
    $sale = app(PostInvoice::class)->execute($seller, 'sales-invoice', $input);

    return compact('seller', 'buyer', 'admin', 'self', 'party', 'item', 'bank', 'units', 'sale', 'input');
}

/** @param array<string, mixed> $s
 * @param list<int>|null $ids
 * @return array<string, mixed> */
function salesReturnInput(array $s, ?array $ids = null): array
{
    $ids ??= [$s['units'][0]->id];

    return ['submission_token' => (string) Str::uuid(), 'party_id' => $s['sale']->party_id,
        'invoice_id' => $s['sale']->id, 'revision' => $s['sale']->fresh()->revision,
        'return_date' => today()->toDateString(), 'reference' => 'Customer return', 'notes' => 'Sealed device returned',
        'lines' => [['line_id' => $s['sale']->lines()->sole()->id, 'quantity' => count($ids), 'stock_unit_ids' => $ids]]];
}

test('sales return form lists original billed serials and current availability for only the selected party invoice', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['seller'])->get(route('sales-returns.create'))->assertOk()->assertSee('Return customer')->assertSee('Every return, accounted for')->assertSee(today()->toDateString());
    $this->getJson(route('sales-returns.options', ['party_id' => $s['party']->id]))->assertOk()->assertJsonCount(1)->assertJsonFragment(['number' => $s['sale']->number]);
    $this->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))
        ->assertOk()->assertJsonPath('lines.0.sold', 2)->assertJsonPath('lines.0.available', 2)
        ->assertJsonPath('lines.0.returned', 0)->assertJsonCount(2, 'lines.0.serials')
        ->assertJsonFragment(['serial_number' => 'RETURN-001', 'rto_serial_number' => 'RTO-001'])
        ->assertJsonMissing(['serial_number' => 'RETURN-003']);
    $this->getJson(route('sales-returns.options', ['party_id' => $s['self']->id, 'invoice_id' => $s['sale']->id]))->assertNotFound();
});

test('sales returns restore exact serials and original seller cost with invoice credit ledger and audit', function (bool $linkedSeller) {
    $s = salesReturnScenario($linkedSeller);
    $input = salesReturnInput($s);
    $this->actingAs($s['admin'])->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors()->assertRedirect();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    expect($return->total_paise)->toBe(25000);
    expect($return->created_by)->toBe($s['seller']->id);
    expect($return->data['posted_by'])->toBe($s['admin']->id);
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($linkedSeller ? $s['self']->id : null);
    expect($s['units'][0]->fresh()->cost_paise)->toBe(12500);
    expect($s['units'][0]->fresh()->purchase_gst_paise)->toBe(10000);
    expect($s['units'][0]->fresh()->purchase_cash_paise)->toBe(2500);
    expect($s['units'][0]->fresh()->status)->toBe('in_stock');
    expect($s['units'][1]->fresh()->holder_party_id)->toBe($s['party']->id);
    expect($s['sale']->fresh()->total_paise)->toBe(50000);
    expect($s['sale']->fresh()->returned_paise)->toBe(25000);
    expect($s['sale']->fresh()->outstanding())->toBe(25000);
    expect($s['sale']->lines()->sole()->quantity)->toBe(2);
    expect($s['party']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(25000);
    expect($s['party']->partyProfile->fresh()->opening_balance_paise)->toBe(17000);
    $this->assertDatabaseCount('sales_return_units', 1);
    $this->assertDatabaseHas('activities', ['actor_id' => $s['admin']->id, 'action' => 'Sales return posted']);
    $this->actingAs($s['seller'])->get(route('sales-returns.show', $return->id))->assertOk()->assertSee('RTO-001')->assertSee('250.00');
})->with(['linked seller' => true, 'central seller stock' => false]);

test('sales return document invoice and ledger show returned serials and customer credits without changing bank payments', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['seller'])->post(route('payments.store', ['module' => 'payment-in']), [
        'submission_token' => (string) Str::uuid(), 'party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id,
        'bank_account_id' => $s['bank']->id, 'payment_date' => today()->toDateString(), 'amount' => 500])->assertSessionHasNoErrors();
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();

    expect($s['sale']->fresh()->outstanding())->toBe(-25000);
    expect($s['sale']->fresh()->paymentStatus())->toBe('Customer credit');
    expect($s['bank']->fresh()->balance_paise)->toBe(150000);
    expect($s['sale']->fresh()->paid_paise)->toBe(50000);
    $this->get(route('invoices.show', ['module' => 'sales-invoice', 'record' => $s['sale']->id]))
        ->assertOk()->assertSee('Sales returns / customer credits')->assertSee('RETURNED')->assertSee('RETURN-001')->assertSee('RETURN-002');
    $this->get(route('parties.show', $s['party']->id))->assertOk()->assertSee($return->number)->assertSee('Customer credit')->assertSee('170.00');
    $this->get(route('inventory.history'))->assertOk()->assertSee($return->number)->assertSee('RETURN-001');
    $this->actingAs($s['buyer'])->get(route('inventory.history'))->assertOk()->assertSee('Sales return to seller');
});

test('returns reject mismatched quantities duplicate serials and serials outside the original invoice atomically', function (string $case) {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    if ($case === 'wrong invoice serial') {
        $input['lines'][0]['stock_unit_ids'] = [$s['units'][2]->id];
    } elseif ($case === 'too many requested') {
        $input['lines'][0]['quantity'] = 3;
    } elseif ($case === 'duplicate serial') {
        $input['lines'][0]['quantity'] = 2;
        $input['lines'][0]['stock_unit_ids'] = [$s['units'][0]->id, $s['units'][0]->id];
    } elseif ($case === 'wrong line') {
        $input['lines'][0]['line_id'] = $s['sale']->lines()->sole()->id + 900;
    } else {
        $input['lines'][0]['quantity'] = 0;
    }
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasErrors();
    $this->assertDatabaseCount('sales_return_units', 0);
    expect(PurchaseDocument::query()->where('module', 'sales-return')->count())->toBe(0);
    expect($s['sale']->fresh()->returned_paise)->toBe(0);
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($s['party']->id);
})->with(['wrong invoice serial', 'too many requested', 'duplicate serial', 'wrong line', 'zero quantity']);

test('same item stock from a different bill cannot be returned against the selected invoice', function () {
    $s = salesReturnScenario();
    $other = app(PostInvoice::class)->execute($s['seller'], 'sales-invoice', array_replace($s['input'], [
        'submission_token' => (string) Str::uuid(), 'lines' => [array_replace($s['input']['lines'][0], ['quantity' => 1, 'stock_unit_ids' => [$s['units'][2]->id]])]]));
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s, [$s['units'][2]->id]))
        ->assertSessionHasErrors(['lines' => 'Every selected serial must belong to this invoice and item.']);
    expect($other->fresh()->returned_paise)->toBe(0);
    $this->assertDatabaseCount('sales_return_units', 0);
});

test('reserved activated and downstream sold serials cannot be returned even if submitted directly', function (string $state) {
    $s = salesReturnScenario();
    if ($state === 'pending') {
        Activation::factory()->create(['party_id' => $s['party']->id, 'stock_unit_id' => $s['units'][0]->id]);
    } elseif ($state === 'activated') {
        $s['units'][0]->update(['status' => 'activated']);
    } else {
        $other = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $s['buyer']->id, 'updated_by' => $s['buyer']->id]);
        app(PostInvoice::class)->execute($s['buyer'], 'sales-invoice', array_replace($s['input'], [
            'submission_token' => (string) Str::uuid(), 'party_id' => $other->id,
            'lines' => [array_replace($s['input']['lines'][0], ['quantity' => 1, 'stock_unit_ids' => [$s['units'][0]->id]])]]));
    }
    $this->actingAs($s['seller'])->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))
        ->assertOk()->assertJsonPath('lines.0.available', 1)->assertJsonPath('lines.0.serials.0.available', false);
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasErrors('lines');
    $this->assertDatabaseCount('sales_return_units', 0);
    expect($s['sale']->fresh()->returned_paise)->toBe(0);
})->with(['pending', 'activated', 'downstream sale']);

test('retries are idempotent and later attempts cannot return the same billed serial twice', function () {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    $this->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasErrors('lines');
    $this->assertDatabaseCount('sales_return_units', 1);
    expect($s['sale']->fresh()->returned_paise)->toBe(25000);
    expect(Activity::query()->where('action', 'Sales return posted')->count())->toBe(1);
    $this->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))
        ->assertOk()->assertJsonPath('lines.0.returned', 1)->assertJsonPath('lines.0.available', 1);
});

test('past and future return dates are accepted after the invoice and newest stock movement', function (int $days) {
    $s = salesReturnScenario();
    $this->travel(10)->days();
    $input = salesReturnInput($s);
    $input['return_date'] = today()->addDays($days)->toDateString();
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    expect($return->document_date->toDateString())->toBe($input['return_date']);
    $this->assertDatabaseHas('stock_movements', ['stock_unit_id' => $s['units'][0]->id, 'direction' => 1, 'movement_date' => $input['return_date'].' 00:00:00']);
})->with(['back date' => -5, 'future date' => 20]);

test('backdating before the invoice or a later serial receipt is rejected without stock or ledger changes', function (string $case) {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    if ($case === 'before invoice') {
        $input['return_date'] = today()->subDay()->toDateString();
    } else {
        $s['units'][0]->movements()->latest('id')->first()->update(['movement_date' => today()->addDay()]);
    }
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasErrors('return_date');
    $this->assertDatabaseCount('sales_return_units', 0);
    expect($s['sale']->fresh()->returned_paise)->toBe(0);
})->with(['before invoice', 'before latest movement']);

test('a stale invoice revision prevents posting an outdated return', function () {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    $s['sale']->increment('revision');
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasErrors('revision');
    $this->assertDatabaseCount('sales_return_units', 0);
});

test('downstream returned serials can subsequently be returned against their original upstream invoice', function () {
    $s = salesReturnScenario();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $s['buyer']->id, 'updated_by' => $s['buyer']->id]);
    $downstream = app(PostInvoice::class)->execute($s['buyer'], 'sales-invoice', array_replace($s['input'], [
        'submission_token' => (string) Str::uuid(), 'party_id' => $party->id,
        'lines' => [array_replace($s['input']['lines'][0], ['quantity' => 1, 'gst_price' => 300, 'stock_unit_ids' => [$s['units'][0]->id]])]]));
    $downstreamScenario = array_replace($s, ['sale' => $downstream]);
    $this->actingAs($s['admin'])->post(route('sales-returns.store'), salesReturnInput($downstreamScenario))->assertSessionHasNoErrors();
    expect($s['units'][0]->fresh()->cost_paise)->toBe(25000);
    $this->actingAs($s['seller'])->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))->assertOk()->assertJsonPath('lines.0.available', 2);
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($s['self']->id);
    expect($s['units'][0]->fresh()->cost_paise)->toBe(12500);
    expect($downstream->fresh()->outstanding())->toBe(0);
    $this->assertDatabaseCount('sales_return_units', 2);
});

test('rebuying a serial on another invoice does not make it returnable against its earlier bill', function () {
    $s = salesReturnScenario();
    $otherUser = User::factory()->for(Role::factory()->create(['permissions' => []]))->create();
    $other = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $s['buyer']->id, 'updated_by' => $s['buyer']->id]);
    $other->partyProfile->update(['user_id' => $otherUser->id]);
    $line = array_replace($s['input']['lines'][0], ['quantity' => 1, 'stock_unit_ids' => [$s['units'][0]->id]]);
    app(PostInvoice::class)->execute($s['buyer'], 'sales-invoice', array_replace($s['input'], ['submission_token' => (string) Str::uuid(), 'party_id' => $other->id, 'lines' => [$line]]));
    $otherUser->permission_overrides = ['sales-invoice' => ['create']];
    $otherUser->save();
    $s['party']->update(['created_by' => $otherUser->id]);
    app(PostInvoice::class)->execute($otherUser, 'sales-invoice', array_replace($s['input'], ['submission_token' => (string) Str::uuid(), 'lines' => [$line]]));
    $this->actingAs($s['seller'])->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))
        ->assertOk()->assertJsonPath('lines.0.serials.0.status', 'Stock belongs to a different receipt');
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasErrors('lines');
    $this->assertDatabaseCount('sales_return_units', 0);
});

test('legacy sale allocations are reconstructed before posting a return', function () {
    $s = salesReturnScenario();
    DB::table('invoice_stock_allocations')->where('invoice_id', $s['sale']->id)->delete();
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    expect($s['units'][0]->fresh()->cost_paise)->toBe(12500);
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($s['self']->id);
});

test('returned invoice items retain original quantity prices and serials while notes can still be edited', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['seller'])->post(route('payments.store', ['module' => 'payment-in']), [
        'submission_token' => (string) Str::uuid(), 'party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id,
        'bank_account_id' => $s['bank']->id, 'payment_date' => today()->toDateString(), 'amount' => 500])->assertSessionHasNoErrors();
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $revision = $s['input'];
    $revision['revision'] = $s['sale']->fresh()->revision;
    $revision['lines'][0]['id'] = $s['sale']->lines()->sole()->id;
    $revision['notes'] = 'Credit checked';
    $url = route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]);
    $this->put($url, $revision)->assertSessionHasNoErrors();
    expect($s['sale']->fresh()->notes)->toBe('Credit checked');
    $revision['revision'] = $s['sale']->fresh()->revision;
    $revision['lines'][0]['quantity'] = 1;
    $revision['lines'][0]['stock_unit_ids'] = [$s['units'][1]->id];
    $this->put($url, $revision)->assertSessionHasErrors('lines');
    expect($s['sale']->fresh()->total_paise)->toBe(50000);
    expect($s['sale']->fresh()->returned_paise)->toBe(25000);
});

test('sales return permissions and invoice ownership apply to options posting and viewing', function () {
    $s = salesReturnScenario();
    $this->get(route('sales-returns.create'))->assertRedirect(route('login'));
    $this->actingAs($s['buyer'])->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))->assertNotFound();
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertNotFound();
    $viewer = User::factory()->for(Role::factory()->create(['permissions' => ['sales-return' => ['view']]]))->create();
    $this->actingAs($viewer)->get(route('sales-returns.create'))->assertForbidden();
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertForbidden();
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    $this->actingAs($s['buyer'])->get(route('sales-returns.show', $return->id))->assertNotFound();
    $group = UserGroup::factory()->create();
    $group->members()->attach([$s['seller']->id, $viewer->id]);
    $s['sale']->update(['user_group_id' => $group->id]);
    $return->update(['user_group_id' => $group->id]);
    $this->actingAs($viewer)->get(route('sales-returns.show', $return->id))->assertOk();
    $this->actingAs($s['seller'])->delete('/workspace/sales-return/'.$return->id)->assertStatus(405);
    $this->put('/sales-returns/'.$return->id, salesReturnInput($s))->assertStatus(405);
});

test('return register searches and sorts while document notes are escaped and posted amount cannot be overridden', function () {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    $input['notes'] = '<script>alert("unsafe")</script>';
    $input['total_paise'] = 1;
    $input['created_by'] = $s['buyer']->id;
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    expect($return->total_paise)->toBe(25000);
    expect($return->created_by)->toBe($s['seller']->id);
    $this->get(route('sales-returns.show', $return->id))->assertOk()->assertSee($input['notes'])->assertDontSee($input['notes'], false);
    $this->get(route('sales-returns.index', ['search' => $s['sale']->number, 'per_page' => 25, 'sort' => 'total_paise']))->assertOk()->assertSee($return->number);
    $this->get(route('sales-returns.index', ['search' => 'absent customer']))->assertOk()->assertDontSee($return->number);
    $this->getJson(route('sales-returns.index', ['sort' => 'number desc; drop table invoices']))->assertUnprocessable()->assertJsonValidationErrors('sort');
});

test('partial returns exhaust the exact original discounted credit including paise without rounding drift', function () {
    $s = salesReturnScenario();
    $revision = array_replace($s['input'], ['revision' => 1, 'overall_discount' => 0.01,
        'lines' => [array_replace($s['input']['lines'][0], ['id' => $s['sale']->lines()->sole()->id, 'quantity' => 3,
            'gst_price' => 100.01, 'cash_price' => 0, 'stock_unit_ids' => $s['units']->pluck('id')->all()])]]);
    $this->actingAs($s['seller'])->put(route('invoices.update', ['module' => 'sales-invoice', 'record' => $s['sale']->id]), $revision)->assertSessionHasNoErrors();
    expect($s['sale']->fresh()->total_paise)->toBe(30002);
    foreach ([2, 0, 1] as $index) {
        $this->post(route('sales-returns.store'), salesReturnInput($s, [$s['units'][$index]->id]))->assertSessionHasNoErrors();
    }
    expect($s['sale']->fresh()->returned_paise)->toBe(30002);
    expect($s['sale']->fresh()->outstanding())->toBe(0);
    expect((int) DB::table('sales_return_units')->sum('total_paise'))->toBe(30002);
    expect((int) DB::table('sales_return_units')->sum('taxable_paise'))->toBe($s['sale']->fresh()->taxable_paise);
    expect((int) DB::table('sales_return_units')->sum('tax_paise'))->toBe($s['sale']->fresh()->tax_paise);
    expect((int) DB::table('sales_return_units')->sum('discount_paise'))->toBe(1);
});

test('return rolls back earlier selected serials when a later serial becomes unavailable', function () {
    $s = salesReturnScenario();
    $s['units'][1]->update(['status' => 'activated']);
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s, $s['units']->take(2)->pluck('id')->all()))->assertSessionHasErrors('lines');
    $this->assertDatabaseCount('sales_return_units', 0);
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($s['party']->id);
    expect($s['units'][0]->fresh()->cost_paise)->toBe(25000);
    expect($s['sale']->fresh()->revision)->toBe(1);
    expect(BusinessRecord::query()->whereIn('module', ['sales-return', 'sales-return-out'])->count())->toBe(0);
});

test('missing historical valuation blocks return instead of inventing seller stock cost', function () {
    $s = salesReturnScenario();
    DB::table('invoice_stock_allocations')->where('invoice_id', $s['sale']->id)->where('stock_unit_id', $s['units'][0]->id)->update(['previous_gst_paise' => null]);
    $this->actingAs($s['seller'])->getJson(route('sales-returns.options', ['party_id' => $s['party']->id, 'invoice_id' => $s['sale']->id]))
        ->assertOk()->assertJsonPath('lines.0.serials.0.status', 'Historical cost unavailable');
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasErrors('lines');
    $this->assertDatabaseCount('sales_return_units', 0);
});

test('party mismatch and malformed payload cannot post a sales return', function () {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    $input['party_id'] = $s['self']->id;
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)
        ->assertSessionHasErrors(['invoice_id' => 'Choose a sales invoice belonging to the selected party.']);
    $this->post(route('sales-returns.store'), [])->assertSessionHasErrors(['party_id', 'invoice_id', 'lines', 'submission_token', 'return_date', 'revision']);
    $this->postJson(route('sales-returns.store'), array_replace(salesReturnInput($s), ['lines_payload' => ['unexpected' => 'array']]))
        ->assertUnprocessable()->assertJsonValidationErrors('lines');
    $this->assertDatabaseCount('sales_return_units', 0);
});

test('create only users can post a return without being redirected to a forbidden view', function () {
    $s = salesReturnScenario();
    $s['seller']->forceFill(['permission_overrides' => ['sales-return' => ['create']]])->save();
    $this->actingAs($s['seller'])->get(route('sales-returns.index'))->assertRedirect(route('sales-returns.create'));
    $this->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors()->assertRedirect(route('sales-returns.create'));
    $this->assertDatabaseCount('sales_return_units', 1);
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    $this->get(route('sales-returns.show', $return->id))->assertForbidden();
});

test('dashboard stock entry links open the matching return document and respect ownership', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    $record = BusinessRecord::query()->where('module', 'sales-return')->sole();
    $this->get(route('dashboard'))->assertOk()->assertSee($record->name);
    $this->get(route('workspace.show', ['sales-return', $record->id]))->assertRedirect(route('sales-returns.show', $return->id));
    $this->actingAs($s['buyer'])->get(route('workspace.show', ['sales-return', $record->id]))->assertNotFound();
});

test('every sales return automatically posts a linked credit note without applying the credit twice', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['admin'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    $note = $return->creditNote;
    expect($note->module)->toBe('credit-notes');
    expect($note->status)->toBe('posted');
    expect($note->total_paise)->toBe(25000);
    expect($note->reference)->toBe($s['sale']->number);
    expect($note->party_id)->toBe($s['party']->id);
    expect($note->created_by)->toBe($s['seller']->id);
    expect($note->updated_by)->toBe($s['admin']->id);
    expect($note->record_date->toDateString())->toBe($return->document_date->toDateString());
    expect($s['sale']->fresh()->returned_paise)->toBe(25000);
    expect($s['party']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(25000);
    expect($s['bank']->fresh()->balance_paise)->toBe(100000);
    $this->assertDatabaseHas('activities', ['actor_id' => $s['admin']->id, 'action' => 'Sales return credit note posted', 'subject_id' => $note->id]);
    $this->get(route('credit-notes.index'))->assertOk()->assertSee($note->name)->assertSee($return->number)->assertSee($s['party']->name);
    $this->get(route('credit-notes.show', $note->id))->assertOk()->assertSee('CREDIT NOTE')->assertSee('RETURN-001')->assertSee('RTO-001')->assertSee($s['sale']->number)->assertSee('250.00');
    $this->get(route('sales-returns.show', $return->id))->assertOk()->assertSee($note->name);
    $this->actingAs($s['seller'])->get(route('parties.show', $s['party']->id))->assertOk()->assertSee($note->name);
});

test('retrying returns never duplicates credit notes and separate partial returns get separate notes', function () {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    $this->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    expect(BusinessRecord::query()->where('module', 'credit-notes')->count())->toBe(1);
    $this->post(route('sales-returns.store'), salesReturnInput($s, [$s['units'][1]->id]))->assertSessionHasNoErrors();
    expect(BusinessRecord::query()->where('module', 'credit-notes')->count())->toBe(2);
    expect(BusinessRecord::query()->where('module', 'credit-notes')->sum('total_paise'))->toBe(50000);
    expect($s['sale']->fresh()->returned_paise)->toBe(50000);
    expect($s['sale']->fresh()->outstanding())->toBe(0);
});

test('credit note access follows its own menu permission and original seller sharing group', function () {
    $s = salesReturnScenario();
    $group = UserGroup::factory()->create();
    $s['sale']->update(['user_group_id' => $group->id]);
    $viewer = User::factory()->for(Role::factory()->create(['permissions' => ['credit-notes' => ['view']]]))->create();
    $group->members()->attach([$s['seller']->id, $viewer->id]);
    $this->get(route('credit-notes.index'))->assertRedirect(route('login'));
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $note = BusinessRecord::query()->where('module', 'credit-notes')->sole();
    $this->get(route('credit-notes.index'))->assertForbidden();
    $this->get(route('credit-notes.show', $note->id))->assertForbidden();
    $this->actingAs($viewer)->get(route('credit-notes.show', $note->id))->assertOk()->assertSee('RTO-001');
    $outsider = User::factory()->for(Role::factory()->create(['permissions' => ['credit-notes' => ['view']]]))->create();
    $this->actingAs($outsider)->get(route('credit-notes.show', $note->id))->assertNotFound();
    $this->get(route('credit-notes.index'))->assertOk()->assertDontSee($note->name);
});

test('linked credit notes cannot be edited or deleted through generic workspace routes', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['admin'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $note = BusinessRecord::query()->where('module', 'credit-notes')->sole();
    $this->get(route('workspace.edit', ['credit-notes', $note->id]))->assertSessionHasErrors('record');
    $this->put(route('workspace.update', ['credit-notes', $note->id]), [
        'name' => 'Changed credit', 'party_id' => $s['party']->id, 'quantity' => 1, 'rate' => 1,
        'record_date' => today()->toDateString(), 'status' => 'posted',
    ])->assertSessionHasErrors('record');
    $this->delete(route('workspace.destroy', ['credit-notes', $note->id]))->assertSessionHasErrors('record');
    expect($note->fresh()->total_paise)->toBe(25000);
    expect($note->fresh()->deleted_at)->toBeNull();
    expect($s['sale']->fresh()->returned_paise)->toBe(25000);
    $this->get(route('workspace.show', ['credit-notes', $note->id]))->assertOk()->assertSee('CREDIT NOTE');
});

test('credit notes can be searched by invoice party or return and still display existing manual notes', function () {
    $s = salesReturnScenario();
    $input = salesReturnInput($s);
    $input['notes'] = '<script>alert("credit note")</script>';
    $this->actingAs($s['admin'])->post(route('sales-returns.store'), $input)->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    $note = $return->creditNote;
    $manual = BusinessRecord::factory()->posted()->create(['module' => 'credit-notes', 'name' => 'Existing manual credit', 'created_by' => $s['seller']->id, 'updated_by' => $s['seller']->id, 'party_id' => $s['party']->id]);
    foreach ([$s['sale']->number, $s['party']->name, $return->number] as $search) {
        $this->get(route('credit-notes.index', ['search' => $search, 'per_page' => 25, 'sort' => 'total_paise']))->assertOk()->assertSee($note->name);
    }
    $this->get(route('credit-notes.index', ['search' => 'unmatched']))->assertOk()->assertDontSee($note->name);
    $this->get(route('workspace.index', 'credit-notes'))->assertOk()->assertSee($manual->name)->assertSee($note->name);
    $this->get(route('credit-notes.show', $manual->id))->assertOk()->assertSee($manual->name);
    $this->get(route('credit-notes.show', $note->id))->assertOk()->assertSee($input['notes'])->assertDontSee($input['notes'], false);
    $this->getJson(route('credit-notes.index', ['sort' => 'name desc; drop table invoices']))->assertUnprocessable()->assertJsonValidationErrors('sort');
});

test('backfilling existing sales returns creates each missing note once and preserves balances and stock', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['seller'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $return = PurchaseDocument::query()->where('module', 'sales-return')->sole();
    $oldNote = $return->creditNote;
    $return->update(['credit_note_id' => null]);
    $oldNote->forceDelete();
    $movementCount = DB::table('stock_movements')->count();
    $revision = $s['sale']->fresh()->revision;

    $this->artisan('credit-notes:backfill-sales-returns')->assertSuccessful()->expectsOutputToContain('1 sales return(s)');
    $this->artisan('credit-notes:backfill-sales-returns')->assertSuccessful()->expectsOutputToContain('0 sales return(s)');
    $return->refresh();
    expect($return->creditNote->total_paise)->toBe(25000);
    expect($s['sale']->fresh()->returned_paise)->toBe(25000);
    expect($s['sale']->fresh()->revision)->toBe($revision);
    expect(DB::table('stock_movements')->count())->toBe($movementCount);
    expect($s['units'][0]->fresh()->holder_party_id)->toBe($s['self']->id);
    expect(BusinessRecord::query()->where('module', 'credit-notes')->count())->toBe(1);
});

test('return credit notes are not counted as a second financial entry in transaction reports', function () {
    $s = salesReturnScenario();
    $this->actingAs($s['admin'])->post(route('sales-returns.store'), salesReturnInput($s))->assertSessionHasNoErrors();
    $note = BusinessRecord::query()->where('module', 'credit-notes')->sole();
    $this->get(route('workspace.index', 'all-transactions'))->assertOk()->assertViewHas('total', 112500)->assertDontSee($note->name);
    expect($s['sale']->fresh()->outstanding())->toBe(25000);
});
