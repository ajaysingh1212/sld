<?php

use App\Models\BusinessRecord;
use App\Models\Invoice;
use App\Models\Item;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\UserGroup;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $this->itemData = [
        'name' => 'SLD Universal Pro', 'purchase_gst' => '3000.25', 'purchase_cash' => '999.75',
        'sales_gst' => '4500.50', 'sales_cash' => '499.50', 'opening_quantity' => 3, 'opening_date' => today()->toDateString(),
        'opening_units' => [
            ['item_type' => 'fuel', 'serial_number' => 'SN-F001', 'rto_serial_number' => 'RTO-F001'],
            ['item_type' => 'electric', 'serial_number' => 'SN-E001'],
            ['item_type' => 'cng', 'serial_number' => 'SN-C001'],
        ],
    ];
});

test('item creation atomically posts split prices serial stock and opening history', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors()->assertRedirect(route('workspace.index', 'items'));
    $item = Item::query()->sole();
    expect($item->code)->toMatch('/^IT-[A-Z]{5}[0-9]{5}$/');
    expect($item->purchase_total_paise)->toBe(400000)->and($item->sales_total_paise)->toBe(500000);
    $this->assertDatabaseCount('stock_units', 3);
    $this->assertDatabaseCount('stock_movements', 3);
    $this->assertDatabaseHas('business_records', ['module' => 'opening-stock', 'quantity' => 3, 'total_paise' => 1200000]);
    expect(StockUnit::query()->sum('cost_paise'))->toBe(1200000);
    $this->get(route('inventory.current'))->assertOk()->assertViewHas('quantity', 3)->assertViewHas('valuation', 1200000);
    $this->get(route('inventory.current', ['mode' => 'serials']))->assertOk()->assertSee('SN-F001')->assertSee('RTO-F001');
    $this->get(route('inventory.history'))->assertOk()->assertSee('Opening stock')->assertSee('SN-E001')->assertSee('12,000.00');
});

test('opening quantity must exactly match its serial rows', function (array $changes, string $error) {
    $this->actingAs($this->admin)->post(route('items.store'), array_replace($this->itemData, $changes))->assertSessionHasErrors($error);
    $this->assertDatabaseCount('items', 0);
    $this->assertDatabaseCount('stock_units', 0);
    $this->assertDatabaseCount('stock_movements', 0);
})->with([
    'quantity mismatch' => [['opening_quantity' => 10], 'opening_quantity'],
    'negative price' => [['purchase_cash' => -1], 'purchase_cash'],
    'missing date' => [['opening_date' => null], 'opening_date'],
    'invalid type' => [['opening_quantity' => 1, 'opening_units' => [['item_type' => 'diesel', 'serial_number' => 'X1']]], 'opening_units.0.item_type'],
    'missing fuel rto' => [['opening_quantity' => 1, 'opening_units' => [['item_type' => 'fuel', 'serial_number' => 'X1']]], 'opening_units.0.rto_serial_number'],
    'electric rto forbidden' => [['opening_quantity' => 1, 'opening_units' => [['item_type' => 'electric', 'serial_number' => 'X1', 'rto_serial_number' => 'R1']]], 'opening_units.0.rto_serial_number'],
    'duplicate serial in rows' => [['opening_quantity' => 2, 'opening_units' => [['item_type' => 'electric', 'serial_number' => 'X1'], ['item_type' => 'cng', 'serial_number' => 'X1']]], 'opening_units.0.serial_number'],
]);

test('serial identities are normalized and duplicates across items cannot create partial stock', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $this->post(route('items.store'), array_replace($this->itemData, ['name' => 'Duplicate', 'opening_quantity' => 1, 'opening_units' => [['item_type' => 'electric', 'serial_number' => 'sn-f001']]]))->assertSessionHasErrors('opening_units.0.serial_number');
    $this->assertDatabaseCount('items', 1);
    $this->assertDatabaseCount('stock_units', 3);
});

test('zero opening quantity saves the catalog without inventing stock', function () {
    $this->actingAs($this->admin)->post(route('items.store'), ['name' => 'Future device'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('items', 1);
    $this->assertDatabaseCount('stock_units', 0);
    $this->assertDatabaseMissing('business_records', ['module' => 'opening-stock']);
});

test('large opening batches use a single validated JSON payload', function () {
    $rows = array_map(fn (int $number): array => ['item_type' => 'electric', 'serial_number' => sprintf('BATCH-%04d', $number)], range(1, 350));
    $this->actingAs($this->admin)->post(route('items.store'), [
        'name' => 'Bulk device', 'purchase_gst' => 3000, 'purchase_cash' => 1000,
        'opening_quantity' => 350, 'opening_date' => today()->toDateString(), 'opening_units_payload' => json_encode($rows),
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('stock_units', 350);
    expect(StockUnit::query()->sum('cost_paise'))->toBe(140000000);
});

test('catalog price edits preserve code and historical unit costs and cannot repost opening stock', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $this->put(route('items.update', $item->business_record_id), ['name' => 'Updated device', 'purchase_gst' => 5000, 'purchase_cash' => 500, 'reference' => 'FORGED'])
        ->assertSessionHasNoErrors();
    expect($item->fresh()->code)->toBe($item->code)->and($item->fresh()->purchase_total_paise)->toBe(550000);
    expect(StockUnit::query()->sum('cost_paise'))->toBe(1200000);
    $this->put(route('items.update', $item->business_record_id), $this->itemData)->assertSessionHasErrors('opening_units.0.serial_number');
    $this->delete(route('items.destroy', $item->business_record_id))->assertSessionHasErrors('record');
});

test('stock filters combine item type serial range dates and recorded valuation', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $this->get(route('inventory.current', ['mode' => 'serials', 'item_id' => $item->business_record_id, 'item_type' => 'fuel', 'serial_from' => 'SN-F000', 'serial_to' => 'SN-F999', 'min_value' => 4000, 'max_value' => 4000]))
        ->assertOk()->assertViewHas('quantity', 1)->assertViewHas('valuation', 400000)->assertSee('RTO-F001')->assertDontSee('SN-E001');
    $this->get(route('inventory.history', ['item_type' => 'electric', 'from' => today()->toDateString(), 'to' => today()->toDateString()]))
        ->assertOk()->assertSee('SN-E001')->assertDontSee('SN-F001');
    $this->getJson(route('inventory.current', ['min_value' => 100, 'max_value' => 50]))->assertUnprocessable();
});

test('private stock and serial options stay inaccessible to another user', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $role = Role::factory()->create(['permissions' => ['items' => ['view'], 'current-stocks' => ['view'], 'stocks-history' => ['view'], 'sales-invoice' => ['create']]]);
    $user = User::factory()->for($role)->create();
    $this->actingAs($user)->get(route('inventory.current', ['mode' => 'serials']))->assertOk()->assertViewHas('quantity', 0)->assertDontSee('SN-F001');
    $this->get(route('inventory.history'))->assertOk()->assertDontSee('RTO-F001');
    $this->getJson(route('items.stock-options', ['record' => $item->business_record_id, 'context' => 'sales-invoice']))->assertNotFound();
    $this->get(route('items.show', $item->business_record_id))->assertNotFound();
});

test('item sharing still requires membership and cannot move existing stock between groups', function () {
    $role = Role::factory()->create(['permissions' => ['items' => ['create']]]);
    $user = User::factory()->for($role)->create();
    $group = UserGroup::factory()->create();
    $this->actingAs($user)->post(route('items.store'), $this->itemData + ['user_group_id' => $group->id])->assertForbidden();
    $this->assertDatabaseCount('stock_units', 0);
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $this->put(route('items.update', $item->business_record_id), ['name' => 'Moved item', 'user_group_id' => $group->id])->assertSessionHasErrors('user_group_id');
});

test('sale and sales return move selected serials with original cost and append stock history', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $unit = StockUnit::query()->where('serial_number', 'SN-F001')->sole();
    $input = ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit',
        'lines' => [['item_id' => $item->business_record_id, 'item_type' => 'fuel', 'quantity' => 1, 'gst_price' => 4500.50, 'cash_price' => 499.50,
            'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0, 'stock_unit_ids' => [$unit->id]]]];
    $this->post(route('workspace.store', 'sales-invoice'), $input)->assertSessionHasNoErrors();
    expect($unit->fresh()->holder_party_id)->toBe($party->id);
    $this->get(route('inventory.current'))->assertViewHas('quantity', 2)->assertViewHas('valuation', 800000);
    $this->post(route('workspace.store', 'sales-invoice'), array_replace($input, ['submission_token' => (string) Str::uuid()]))->assertSessionHasErrors('lines.0.stock_unit_ids');
    $sale = Invoice::query()->where('kind', 'sale')->sole();
    $this->delete(route('invoices.update', ['module' => 'sales-invoice', 'record' => $sale->id]))->assertSessionHasErrors('record');
    $this->post(route('workspace.store', 'sales-return'), ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id,
        'invoice_id' => $sale->id, 'revision' => $sale->revision, 'return_date' => today()->toDateString(),
        'lines' => [['line_id' => $sale->lines()->sole()->id, 'quantity' => 1, 'stock_unit_ids' => [$unit->id]]]])->assertSessionHasNoErrors();
    expect($unit->fresh()->status)->toBe('in_stock');
    expect($unit->fresh()->holder_party_id)->toBeNull();
    $this->get(route('inventory.current'))->assertViewHas('quantity', 3)->assertViewHas('valuation', 1200000);
    expect(StockMovement::query()->count())->toBe(7);
});

test('new serialized purchases require exact serial rows and increase valuation', function () {
    $this->actingAs($this->admin)->post(route('items.store'), ['name' => 'New device', 'purchase_gst' => 3000, 'purchase_cash' => 1000])->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $input = ['name' => 'Purchase', 'record_date' => today()->toDateString(), 'status' => 'posted', 'item_id' => $item->business_record_id, 'party_id' => $party->id, 'quantity' => 1, 'rate' => 4000];
    $this->post(route('workspace.store', 'purchase'), $input)->assertSessionHasErrors('stock_units');
    $this->assertDatabaseMissing('business_records', ['module' => 'purchase']);
    $this->post(route('workspace.store', 'purchase'), $input + ['stock_units' => [['item_type' => 'electric', 'serial_number' => 'NEW-E001']]])->assertSessionHasNoErrors();
    $this->get(route('inventory.current'))->assertViewHas('quantity', 1)->assertViewHas('valuation', 400000);
});

test('item types are the three fixed device categories and creation form has four steps', function () {
    $this->actingAs($this->admin)->get(route('items.types'))->assertOk()->assertSee('Fuel')->assertSee('Electric')->assertSee('CNG');
    $this->post(route('workspace.store', 'item-types'), ['name' => 'Another type'])->assertStatus(405);
    $this->get(route('items.create'))->assertOk()->assertSee('Purchase price')->assertSee('Sales price')->assertSee('Opening stock');
});

test('a serial from another item cannot be issued and backdated issues do not change stock', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $otherUnit = StockUnit::factory()->create();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $data = ['name' => 'Invalid serial issue', 'record_date' => today()->toDateString(), 'status' => 'posted', 'party_id' => $party->id, 'item_id' => $item->business_record_id, 'quantity' => 1, 'stock_unit_ids' => [$otherUnit->id]];
    $this->post(route('workspace.store', 'sales-invoice'), $data)->assertSessionHasErrors('stock_unit_ids');
    $ownUnit = StockUnit::query()->where('serial_number', 'SN-E001')->sole();
    $this->post(route('workspace.store', 'sales-invoice'), array_replace($data, ['record_date' => today()->subDay()->toDateString(), 'stock_unit_ids' => [$ownUnit->id]]))->assertSessionHasErrors('record_date');
    expect($ownUnit->fresh()->status)->toBe('in_stock');
    $this->assertDatabaseMissing('business_records', ['module' => 'sales-invoice']);
});

test('a purchase return cannot be received as a sales return', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $item = Item::query()->sole();
    $party = BusinessRecord::factory()->create(['module' => 'parties', 'created_by' => $this->admin->id, 'updated_by' => $this->admin->id]);
    $this->post(route('invoices.store', ['module' => 'purchase']), ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [['item_id' => $item->business_record_id, 'item_type' => 'cng', 'quantity' => 1, 'gst_price' => 3000, 'cash_price' => 1000, 'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0, 'serials' => [['serial_number' => 'RETURN-C001']]]]])->assertRedirect()->assertSessionHasNoErrors();
    $invoice = Invoice::query()->sole();
    $unit = StockUnit::query()->where('serial_number', 'RETURN-C001')->sole();
    $this->post(route('purchase-returns.store'), ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'invoice_id' => $invoice->id, 'return_date' => today()->toDateString(), 'lines_payload' => json_encode([['line_id' => $invoice->lines()->sole()->id, 'quantity' => 1, 'stock_unit_ids' => [$unit->id]]])])->assertRedirect()->assertSessionHasNoErrors();
    $data = ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id, 'invoice_id' => $invoice->id,
        'revision' => $invoice->fresh()->revision, 'return_date' => today()->toDateString(),
        'lines' => [['line_id' => $invoice->lines()->sole()->id, 'quantity' => 1, 'stock_unit_ids' => [$unit->id]]]];
    $this->post(route('workspace.store', 'sales-return'), $data)->assertNotFound();
    expect($unit->fresh()->status)->toBe('returned');
    $this->assertDatabaseCount('stock_movements', 5);
});

test('access seeding preserves user-created inventory and serial movements across repeated runs', function () {
    $this->actingAs($this->admin)->post(route('items.store'), $this->itemData)->assertSessionHasNoErrors();
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);
    $this->assertDatabaseCount('stock_units', 3);
    $this->assertDatabaseCount('stock_movements', 3);
    $this->assertDatabaseCount('items', 1);
});
