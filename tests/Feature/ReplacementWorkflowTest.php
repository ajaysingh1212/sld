<?php

use App\Actions\Inventory\PostInvoice;
use App\Actions\Inventory\ReplacementSource;
use App\Models\Activation;
use App\Models\BusinessRecord;
use App\Models\Replacement;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\StockUnit;
use App\Models\User;
use App\Models\UserGroup;
use App\ModuleCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeTime();
    Storage::fake('local');
});

/** @return array<string,mixed> */
function replacementScenario(bool $active = true): array
{
    $seller = User::factory()->for(Role::factory()->create(['permissions' => [
        'purchase' => ['create'], 'sales-invoice' => ['create', 'view', 'edit'], 'replacement' => ['create', 'view'],
        'replacement-items' => ['view'], 'current-stocks' => ['view'], 'stocks-history' => ['view'],
    ]]))->create();
    $buyer = User::factory()->for(Role::factory()->create(['permissions' => ['current-stocks' => ['view']]]))->create();
    $admin = User::factory()->for(Role::query()->where('system_key', 'super-admin')->sole())->create();
    $base = ['created_by' => $seller->id, 'updated_by' => $seller->id];
    $self = BusinessRecord::factory()->create($base + ['module' => 'parties', 'name' => 'Service supplier']);
    $self->partyProfile->update(['user_id' => $seller->id]);
    $party = BusinessRecord::factory()->create($base + ['module' => 'parties', 'name' => 'Patna Dealer']);
    $party->partyProfile->update(['user_id' => $buyer->id, 'opening_balance_paise' => 17000]);
    $supplier = BusinessRecord::factory()->create($base + ['module' => 'parties']);
    $item = BusinessRecord::factory()->create($base + ['module' => 'items', 'name' => 'SLD Service Fuel']);
    $line = ['item_id' => $item->id, 'item_type' => 'fuel', 'quantity' => 3, 'gst_price' => 100, 'cash_price' => 25,
        'tax_rate' => 18, 'discount_mode' => 'percent', 'discount_value' => 0,
        'serials' => [['serial_number' => 'FAULT-001', 'rto_serial_number' => 'RTO-FAULT-001'],
            ['serial_number' => 'NEW-001', 'rto_serial_number' => 'RTO-NEW-001'], ['serial_number' => 'NEW-002', 'rto_serial_number' => 'RTO-NEW-002']]];
    $input = ['submission_token' => (string) Str::uuid(), 'party_id' => $supplier->id, 'invoice_date' => today()->toDateString(), 'payment_type' => 'credit', 'lines' => [$line]];
    app(PostInvoice::class)->execute($seller, 'purchase', $input);
    $units = StockUnit::query()->orderBy('id')->get();
    $saleInput = array_replace($input, ['submission_token' => (string) Str::uuid(), 'party_id' => $party->id,
        'lines' => [array_replace($line, ['quantity' => 1, 'gst_price' => 200, 'cash_price' => 50, 'serials' => [], 'stock_unit_ids' => [$units[0]->id]])]]);
    $sale = app(PostInvoice::class)->execute($seller, 'sales-invoice', $saleInput);
    $old = $units[0]->fresh();
    $new = $units[1]->fresh();
    $activation = null;
    if ($active) {
        $activation = Activation::factory()->create(['party_id' => $party->id, 'stock_unit_id' => $old->id, 'created_by' => $admin->id,
            'status' => 'active', 'customer_name' => 'Ravi Kumar', 'customer_phone' => '9876543210', 'activation_date' => today()->subDays(20)]);
        $record = BusinessRecord::factory()->posted()->create($base + ['module' => 'activation-out', 'item_id' => $item->id, 'party_id' => $party->id]);
        StockMovement::factory()->create(['business_record_id' => $record->id, 'stock_unit_id' => $old->id, 'holder_party_id' => $party->id, 'direction' => -1, 'cost_paise' => $old->cost_paise]);
        $old->update(['status' => 'activated']);
    }

    return compact('seller', 'buyer', 'admin', 'self', 'party', 'item', 'units', 'old', 'new', 'sale', 'saleInput', 'activation');
}

function replacementPhoto(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('device.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX9sAAAAASUVORK5CYII='));
}

/** @param array<string,mixed> $s
 * @return array<string,mixed> */
function replacementInput(array $s): array
{
    $details = app(ReplacementSource::class)->resolve($s['seller'], $s['old']->fresh())['details'];

    return ['submission_token' => (string) Str::uuid(), 'item_type' => 'fuel', 'serial' => 'FAULT-001',
        'old_stock_unit_id' => $s['old']->id, 'new_stock_unit_id' => $s['new']->id, 'source_fingerprint' => $details['fingerprint'],
        'replacement_date' => today()->toDateString(), 'reason' => 'Device power failure after fitting.', 'image' => replacementPhoto()];
}

test('serial lookup shows original sale party customer activation dates and both fuel identities', function () {
    $s = replacementScenario();
    $this->actingAs($s['seller'])->getJson(route('replacements.lookup', ['item_type' => 'fuel', 'serial' => ' rto-fault-001 ']))
        ->assertOk()->assertJsonPath('unit.name', 'SLD Service Fuel')->assertJsonPath('unit.serial_number', 'FAULT-001')
        ->assertJsonPath('unit.rto_serial_number', 'RTO-FAULT-001')->assertJsonPath('party.name', 'Patna Dealer')
        ->assertJsonPath('sale.amount_paise', 25000)->assertJsonPath('activation.customer_name', 'Ravi Kumar')
        ->assertJsonPath('activation.activation_date', today()->subDays(20)->toDateString())
        ->assertJsonPath('activation.expires_on', today()->addDays(345)->toDateString());
    $this->getJson(route('replacements.stock', ['item_type' => 'fuel']))->assertOk()->assertJsonPath('count', 2)->assertJsonMissing(['serial_number' => 'FAULT-001']);
    $this->getJson(route('replacements.lookup', ['item_type' => 'electric', 'serial' => 'FAULT-001']))->assertNotFound();
});

test('replacement moves the new serial to party stock and quarantines the old one without changing invoice balances', function (bool $active) {
    $s = replacementScenario($active);
    $this->actingAs($s['seller'])->get(route('replacements.create'))->assertOk()->assertSee('Inspect the original device')->assertSee('Replacement reason')->assertSee('Returned device image');
    $this->post(route('replacements.store'), replacementInput($s))->assertSessionHasNoErrors()->assertRedirect();
    $replacement = Replacement::query()->sole();
    expect($s['old']->fresh()->status)->toBe('replacement');
    expect($s['old']->fresh()->holder_party_id)->toBe($s['self']->id);
    expect($s['new']->fresh()->holder_party_id)->toBe($s['party']->id);
    expect($s['new']->fresh()->status)->toBe('in_stock');
    expect($s['new']->fresh()->cost_paise)->toBe(25000);
    expect($replacement->old_snapshot['rto_serial_number'])->toBe('RTO-FAULT-001');
    expect($replacement->new_snapshot['serial_number'])->toBe('NEW-001');
    expect($replacement->new_snapshot['cost_paise'])->toBe(12500);
    expect($s['sale']->fresh()->total_paise)->toBe(25000);
    expect($s['sale']->fresh()->returned_paise)->toBe(0);
    expect($s['party']->partyProfile->financialSummary($s['seller'])['receivable'])->toBe(25000);
    expect($s['party']->partyProfile->fresh()->opening_balance_paise)->toBe(17000);
    Storage::disk('local')->assertExists($replacement->image['path']);
    $this->assertDatabaseHas('activities', ['actor_id' => $s['seller']->id, 'action' => 'Replacement posted']);
    $this->get(route('replacements.show', $replacement->id))->assertOk()->assertSee('FAULT-001')->assertSee('NEW-001')->assertSee('Device power failure after fitting.');
    $this->get(route('replacements.image', $replacement->id))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->get(route('replacements.inventory'))->assertOk()->assertSee('FAULT-001')->assertSee('Patna Dealer');
    $this->get(route('inventory.current', ['mode' => 'serials']))->assertOk()->assertViewHas('quantity', 1)->assertDontSee('FAULT-001')->assertDontSee('NEW-001');
    $this->actingAs($s['buyer'])->get(route('inventory.current', ['mode' => 'serials']))->assertOk()->assertViewHas('quantity', 1)->assertSee('NEW-001')->assertDontSee('FAULT-001');
    if ($active) {
        expect($s['activation']->fresh()->status)->toBe('replaced');
        expect($s['activation']->fresh()->claimed_stock_unit_id)->toBeNull();
        expect($replacement->activation_snapshot['customer_name'])->toBe('Ravi Kumar');
        expect($replacement->activation_snapshot['expires_on'])->toBe(today()->addDays(345)->toDateString());
        $this->actingAs($s['admin'])->get(route('activations.edit', $s['activation']->id))->assertForbidden();
        $this->get(route('activations.certificate', $s['activation']->id))->assertForbidden();
    }
})->with(['activated device' => true, 'unactivated device' => false]);

test('image reason same type and exact stock availability are required before posting', function (string $case) {
    $s = replacementScenario();
    $input = replacementInput($s);
    if ($case === 'image') {
        unset($input['image']);
    } elseif ($case === 'reason') {
        $input['reason'] = '   ';
    } elseif ($case === 'same serial') {
        $input['new_stock_unit_id'] = $s['old']->id;
    } elseif ($case === 'other type') {
        $s['new']->update(['item_type' => 'electric']);
    } elseif ($case === 'foreign stock') {
        $s['new']->update(['holder_party_id' => $s['party']->id]);
    } else {
        Activation::factory()->create(['party_id' => $s['self']->id, 'stock_unit_id' => $s['new']->id]);
    }
    $this->actingAs($s['seller'])->post(route('replacements.store'), $input)->assertSessionHasErrors();
    $this->assertDatabaseCount('replacements', 0);
    expect($s['old']->fresh()->status)->toBe('activated');
    expect($s['sale']->fresh()->revision)->toBe(1);
    Storage::disk('local')->assertDirectoryEmpty('replacement-images');
})->with(['image', 'reason', 'same serial', 'other type', 'foreign stock', 'reserved new serial']);

test('pending activation and unsold stock cannot be replaced through serial lookup', function () {
    $s = replacementScenario(false);
    Activation::factory()->create(['party_id' => $s['party']->id, 'stock_unit_id' => $s['old']->id]);
    $this->actingAs($s['seller'])->getJson(route('replacements.lookup', ['item_type' => 'fuel', 'serial' => 'FAULT-001']))->assertUnprocessable();
    $this->getJson(route('replacements.lookup', ['item_type' => 'fuel', 'serial' => 'NEW-001']))->assertNotFound();
});

test('stale source reviews and movement backdates cannot change stock', function (string $case) {
    $s = replacementScenario();
    $input = replacementInput($s);
    if ($case === 'invoice changed') {
        $s['sale']->increment('revision');
    } elseif ($case === 'activation changed') {
        $s['activation']->increment('revision');
    } else {
        $input['replacement_date'] = today()->subDay()->toDateString();
    }
    $this->actingAs($s['seller'])->post(route('replacements.store'), $input)->assertSessionHasErrors();
    $this->assertDatabaseCount('replacements', 0);
    expect($s['new']->fresh()->holder_party_id)->toBe($s['self']->id);
    Storage::disk('local')->assertDirectoryEmpty('replacement-images');
})->with(['invoice changed', 'activation changed', 'before movement']);

test('retries do not issue another serial or duplicate private images', function () {
    $s = replacementScenario();
    $input = replacementInput($s);
    $this->actingAs($s['seller'])->post(route('replacements.store'), $input)->assertSessionHasNoErrors();
    $movements = DB::table('stock_movements')->count();
    $input['image'] = replacementPhoto();
    $this->post(route('replacements.store'), $input)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('replacements', 1);
    expect(DB::table('stock_movements')->count())->toBe($movements);
    expect(Storage::disk('local')->allFiles('replacement-images'))->toHaveCount(1);
    $input['submission_token'] = (string) Str::uuid();
    $input['image'] = replacementPhoto();
    $this->post(route('replacements.store'), $input)->assertNotFound();
    $this->assertDatabaseCount('replacements', 1);
});

test('issued replacement serials can be exchanged again while retaining the original sale and customer history', function () {
    $s = replacementScenario();
    $this->actingAs($s['seller'])->post(route('replacements.store'), replacementInput($s))->assertSessionHasNoErrors();
    $first = Replacement::query()->sole();
    $this->getJson(route('replacements.lookup', ['item_type' => 'fuel', 'serial' => 'NEW-001']))->assertOk()
        ->assertJsonPath('sale.number', $s['sale']->number)->assertJsonPath('activation.customer_name', 'Ravi Kumar')->assertJsonPath('activation.history_only', true);
    $s['old'] = $s['new']->fresh();
    $s['new'] = $s['units'][2]->fresh();
    $this->post(route('replacements.store'), replacementInput($s))->assertSessionHasNoErrors();
    expect(Replacement::query()->latest('id')->first()->previous_replacement_id)->toBe($first->id);
    expect($s['new']->fresh()->holder_party_id)->toBe($s['party']->id);
    expect($s['sale']->fresh()->total_paise)->toBe(25000);
});

test('replacement menu permissions scope all details images and inventory shortcuts', function () {
    $s = replacementScenario();
    $this->get(route('replacements.create'))->assertRedirect(route('login'));
    $this->actingAs($s['buyer'])->get(route('replacements.create'))->assertForbidden();
    $this->actingAs($s['seller'])->post(route('replacements.store'), replacementInput($s))->assertSessionHasNoErrors();
    $entry = Replacement::query()->sole();
    $viewer = User::factory()->for(Role::factory()->create(['permissions' => ['replacement-items' => ['view'], 'replacement' => ['create']]]))->create();
    $this->actingAs($viewer)->getJson(route('replacements.lookup', ['item_type' => 'fuel', 'serial' => 'NEW-001']))->assertNotFound();
    $this->get(route('replacements.show', $entry->id))->assertNotFound();
    $this->get(route('replacements.image', $entry->id))->assertNotFound();
    $group = UserGroup::factory()->create();
    $group->members()->attach([$s['seller']->id, $viewer->id]);
    $entry->update(['user_group_id' => $group->id]);
    $this->get(route('replacements.inventory'))->assertOk()->assertSee('FAULT-001');
    $this->get(route('replacements.show', $entry->id))->assertOk();
    $this->actingAs($s['seller'])->get(route('inventory.current'))->assertOk()->assertSee('View replacement items');
    $this->delete('/workspace/replacement/'.$entry->record_id)->assertStatus(405);
    $this->get(route('workspace.show', ['replacement', $entry->record_id]))->assertRedirect(route('replacements.show', $entry->id));
    $this->get(route('invoices.show', ['module' => 'sales-invoice', 'record' => $s['sale']->id]))->assertOk()->assertSee('Device replacement history')->assertSee('NEW-001');
});

test('replacement inventory filters serials and snapshots and escapes fault descriptions', function () {
    $s = replacementScenario();
    $input = replacementInput($s);
    $input['reason'] = '<script>alert("fault")</script>';
    $this->actingAs($s['seller'])->post(route('replacements.store'), $input)->assertSessionHasNoErrors();
    $entry = Replacement::query()->sole();
    $this->get(route('replacements.inventory', ['search' => 'RTO-FAULT-001', 'item_type' => 'fuel']))->assertOk()->assertSee($entry->number);
    $this->get(route('replacements.inventory', ['search' => 'missing serial']))->assertOk()->assertDontSee($entry->number);
    $this->get(route('replacements.show', $entry->id))->assertOk()->assertSee($input['reason'])->assertDontSee($input['reason'], false);
    $this->getJson(route('replacements.inventory', ['sort' => 'number desc; drop table stock_units']))->assertUnprocessable()->assertJsonValidationErrors('sort');
});

test('administrators can replace another sellers device using their own central stock', function () {
    $s = replacementScenario();
    $input = replacementInput($s);
    $central = StockUnit::factory()->create(['item_id' => $s['item']->id, 'item_type' => 'fuel', 'holder_party_id' => null,
        'serial_number' => 'ADMIN-NEW', 'rto_serial_number' => 'ADMIN-RTO']);
    StockMovement::factory()->create(['stock_unit_id' => $central->id, 'holder_party_id' => null, 'direction' => 1, 'cost_paise' => $central->cost_paise]);
    $input['new_stock_unit_id'] = $central->id;
    $this->actingAs($s['admin'])->post(route('replacements.store'), $input)->assertSessionHasNoErrors();
    $entry = Replacement::query()->sole();
    expect($entry->created_by)->toBe($s['admin']->id);
    expect($s['old']->fresh()->holder_party_id)->toBeNull();
    expect($central->fresh()->holder_party_id)->toBe($s['party']->id);
    expect($s['sale']->fresh()->outstanding())->toBe(25000);
    $this->get(route('replacements.inventory'))->assertOk()->assertSee('ADMIN-NEW');
});

test('another catalog item of the same type can be issued but an invalid image cannot be uploaded', function () {
    $s = replacementScenario();
    $input = replacementInput($s);
    $different = BusinessRecord::factory()->create(['module' => 'items', 'name' => 'Upgraded fuel device', 'created_by' => $s['seller']->id, 'updated_by' => $s['seller']->id]);
    $s['new']->update(['item_id' => $different->id]);
    $input['image'] = UploadedFile::fake()->createWithContent('fake.png', '<script>not an image</script>');
    $this->actingAs($s['seller'])->post(route('replacements.store'), $input)->assertSessionHasErrors('image');
    $this->assertDatabaseCount('replacements', 0);
    $input['image'] = replacementPhoto();
    $this->post(route('replacements.store'), $input)->assertSessionHasNoErrors();
    expect(Replacement::query()->sole()->new_snapshot['name'])->toBe('Upgraded fuel device');
});

test('create only replacement users can post and the new replacement inventory permission stays read only', function () {
    $s = replacementScenario(false);
    $input = replacementInput($s);
    $s['seller']->forceFill(['permission_overrides' => ['replacement' => ['create'], 'replacement-items' => []]])->save();
    $this->actingAs($s['seller'])->get(route('replacements.index'))->assertRedirect(route('replacements.create'));
    $this->post(route('replacements.store'), $input)->assertSessionHasNoErrors()->assertRedirect(route('replacements.create'));
    $this->get(route('replacements.inventory'))->assertForbidden();
    $this->get(route('replacements.show', Replacement::query()->sole()->id))->assertForbidden();
    expect(ModuleCatalog::assignableActions('replacement-items'))->toBe(['view']);
});
