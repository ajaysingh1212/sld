<?php

use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockOut;
use App\Models\StockUnit;
use App\Models\User;
use Illuminate\Support\Str;

/** @return array<string, mixed> */
function stockOutScenario(): array
{
    $actor = User::factory()->for(Role::factory()->create(['permissions' => ['special-stocks-out' => ['view', 'create', 'edit', 'delete'], 'current-stocks' => ['view'], 'stocks-history' => ['view']]]))->create();
    $item = BusinessRecord::factory()->create(['module' => 'items', 'name' => 'Stock issue GPS', 'created_by' => $actor->id, 'updated_by' => $actor->id]);
    $source = BusinessRecord::factory()->posted()->create(['module' => 'opening-stock', 'item_id' => $item->id, 'quantity' => 2, 'record_date' => today()->subDays(2), 'created_by' => $actor->id, 'updated_by' => $actor->id]);
    $units = StockUnit::factory()->count(2)->sequence(['serial_number' => 'ISSUE-F001', 'rto_serial_number' => 'ISSUE-R001'], ['serial_number' => 'ISSUE-F002', 'rto_serial_number' => 'ISSUE-R002'])->create(['item_id' => $item->id, 'source_record_id' => $source->id, 'item_type' => 'fuel', 'received_on' => today()->subDays(2)]);
    foreach ($units as $unit) {
        StockMovement::query()->create(['business_record_id' => $source->id, 'stock_unit_id' => $unit->id, 'direction' => 1, 'cost_paise' => $unit->cost_paise, 'movement_date' => today()->subDays(2)]);
    }
    $input = ['submission_token' => (string) Str::uuid(), 'stock_out_date' => today()->toDateString(), 'notes' => 'Device damaged in transit', 'lines' => [['item_id' => $item->id, 'item_type' => 'fuel', 'quantity' => 1, 'stock_unit_ids' => [$units[0]->id]]]];

    return compact('actor', 'item', 'units', 'input');
}

test('special stock out removes only the selected serial and stores an immutable item and actor snapshot once', function () {
    $s = stockOutScenario();
    $this->actingAs($s['actor'])->get(route('stock-outs.create'))->assertOk()->assertSee('Post special stock out');
    $this->getJson(route('stock-outs.serials', ['record' => $s['item']->id, 'item_type' => 'fuel']))->assertOk()->assertJsonCount(2)->assertJsonFragment(['rto_serial_number' => 'ISSUE-R001']);
    $this->post(route('stock-outs.store'), $s['input'])->assertSessionHasNoErrors();
    $this->post(route('stock-outs.store'), $s['input'])->assertSessionHasNoErrors();
    $entry = StockOut::query()->sole();
    expect($entry->quantity)->toBe(1);
    expect($entry->data['actor']['id'])->toBe($s['actor']->id);
    expect($entry->data['lines'][0]['serials'][0]['rto_serial_number'])->toBe('ISSUE-R001');
    $this->assertDatabaseHas('stock_units', ['id' => $s['units'][0]->id, 'status' => 'out']);
    $this->assertDatabaseHas('stock_units', ['id' => $s['units'][1]->id, 'status' => 'in_stock']);
    $this->assertDatabaseCount('invoices', 0);
    $this->assertDatabaseCount('stock_outs', 1);
    $this->assertDatabaseCount('stock_movements', 3);
    $this->assertDatabaseHas('activities', ['actor_id' => $s['actor']->id, 'action' => 'Special stock out posted']);
    $this->get(route('inventory.current'))->assertOk()->assertViewHas('quantity', 1);
    $this->get(route('inventory.history', ['search' => $entry->number]))->assertOk()->assertSee('ISSUE-R001');
    $s['item']->update(['name' => 'New catalog name']);
    $this->get(route('stock-outs.show', $entry->id))->assertOk()->assertSee('Stock issue GPS')->assertSee('Device damaged in transit')->assertSee('ISSUE-F001')->assertSee($s['actor']->email);
    $this->get(route('stock-outs.index', ['search' => 'ISSUE-F001']))->assertOk()->assertSee($entry->number);
    $this->put('/stock-outs/'.$entry->id, $s['input'])->assertMethodNotAllowed();
    $this->delete('/workspace/special-stocks-out/'.$entry->id)->assertMethodNotAllowed();
});

test('special stock out rejects unavailable foreign mismatched reserved duplicate and backdated serials atomically', function (string $failure) {
    $s = stockOutScenario();
    $input = $s['input'];
    if ($failure === 'foreign') {
        $party = BusinessRecord::factory()->create(['module' => 'parties']);
        $s['units'][0]->update(['holder_party_id' => $party->id]);
    } elseif ($failure === 'type') {
        $input['lines'][0]['item_type'] = 'electric';
    } elseif ($failure === 'item') {
        $input['lines'][0]['item_id'] = BusinessRecord::factory()->create(['module' => 'items'])->id;
    } elseif ($failure === 'count') {
        $input['lines'][0]['quantity'] = 2;
    } elseif ($failure === 'reserved') {
        Activation::factory()->create(['stock_unit_id' => $s['units'][0]->id, 'claimed_stock_unit_id' => $s['units'][0]->id]);
    } elseif ($failure === 'duplicate') {
        $input['lines'][] = $input['lines'][0];
    } elseif ($failure === 'backdate') {
        $input['stock_out_date'] = today()->subDays(3)->toDateString();
    } elseif ($failure === 'out') {
        $s['units'][0]->update(['status' => 'out']);
    }
    $this->actingAs($s['actor'])->post(route('stock-outs.store'), $input)->assertSessionHasErrors();
    $this->assertDatabaseCount('stock_outs', 0);
    $this->assertDatabaseCount('stock_movements', 2);
    $this->assertDatabaseCount('invoices', 0);
})->with(['foreign', 'type', 'item', 'count', 'reserved', 'duplicate', 'backdate', 'out']);

test('stock-out register and serial endpoints enforce permissions and private records while admins can view all', function () {
    $s = stockOutScenario();
    $this->actingAs($s['actor'])->post(route('stock-outs.store'), $s['input'])->assertSessionHasNoErrors();
    $entry = StockOut::query()->sole();
    $other = User::factory()->for($s['actor']->role)->create();
    $this->actingAs($other)->get(route('stock-outs.show', $entry->id))->assertNotFound();
    $this->getJson(route('stock-outs.serials', ['record' => $s['item']->id, 'item_type' => 'fuel']))->assertOk()->assertExactJson([]);
    $admin = User::factory()->for(Role::query()->where('system_key', 'admin')->sole())->create();
    $this->actingAs($admin)->get(route('stock-outs.show', $entry->id))->assertOk();
    $viewer = User::factory()->for(Role::factory()->create(['permissions' => ['special-stocks-out' => ['view']]]))->create();
    $this->actingAs($viewer)->get(route('stock-outs.create'))->assertForbidden();
    $this->getJson(route('stock-outs.serials', ['record' => $s['item']->id, 'item_type' => 'fuel']))->assertForbidden();
    $this->post(route('stock-outs.store'), $s['input'])->assertForbidden();
    $this->post('/workspace/special-stocks-out', $s['input'])->assertForbidden();
    auth()->logout();
    $this->get(route('stock-outs.index'))->assertRedirect(route('login'));
});

test('party users issue only their own held stock and create-only users return to the creation form', function () {
    $s = stockOutScenario();
    $holder = BusinessRecord::factory()->create(['module' => 'parties', 'name' => 'Issuing dealer', 'created_by' => $s['actor']->id, 'updated_by' => $s['actor']->id]);
    $holder->partyProfile->update(['user_id' => $s['actor']->id]);
    $s['units'][0]->update(['holder_party_id' => $holder->id]);
    $s['actor']->role->update(['permissions' => ['special-stocks-out' => ['create']]]);
    $this->actingAs($s['actor'])->getJson(route('stock-outs.serials', ['record' => $s['item']->id, 'item_type' => 'fuel']))->assertOk()->assertJsonCount(1);
    $this->post(route('stock-outs.store'), $s['input'])->assertRedirect(route('stock-outs.create'));
    $entry = StockOut::query()->sole();
    expect($entry->data['lines'][0]['serials'][0]['holder_name'])->toBe('Issuing dealer');
    expect(StockUnit::query()->heldBy($s['actor'])->available()->count())->toBe(0);
    $this->assertDatabaseCount('invoices', 0);
});

test('stock issue factory retains serial movement history without a business seeder', function () {
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $entry = StockOut::factory()->create(['created_by' => $admin->id, 'quantity' => 2]);
    $this->actingAs($admin)->get(route('stock-outs.show', $entry->id))->assertOk()->assertSee($entry->data['lines'][0]['serials'][0]['serial_number']);
    $this->assertDatabaseCount('stock_movements', 4);
    $this->assertDatabaseCount('stock_outs', 1);
});
